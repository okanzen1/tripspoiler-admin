<?php

namespace App\Services;

use App\Models\Activity;
use App\Models\AffiliateClick;
use App\Models\Attraction;
use App\Models\Blog;
use App\Models\City;
use App\Models\Visit;
use Carbon\CarbonImmutable;
use Carbon\CarbonPeriod;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * İçerik performansı (Analitik › İçerik performansı): blog, aktivite, yer ve şehir sayfaları tek tek.
 * Sitedeki adres (/{dil}/blog/{slug} …) kayda çevrilir; aynı içeriğin bütün dilleri tek satırda toplanır.
 * Görüntüleme / süre / kaydırma: visits (botlar hariç). Tıklama: aktivitede o ürüne giden partner tıklaması
 * (hangi sayfadan olursa olsun), diğerlerinde o sayfadan partnere giden tıklama.
 */
class ContentStats
{
    /** Tür → sitedeki adres bölümü, panel adı, düzenleme rotası */
    public const TYPES = [
        'blog' => ['segment' => 'blog', 'label' => 'Blog', 'edit' => 'blogs.edit'],
        'activity' => ['segment' => 'activities', 'label' => 'Aktivite', 'edit' => 'activities.edit'],
        'attraction' => ['segment' => 'attractions', 'label' => 'Yer', 'edit' => 'attractions.edit'],
        'city' => ['segment' => 'cities', 'label' => 'Şehir', 'edit' => 'cities.edit'],
    ];

    /** Bu adresler içerik değil (liste / akış sayfaları) */
    private const RESERVED = ['blog' => ['feed', 'travel-news']];

    /** Bir sayfada geçen süre en fazla bu kadar sayılır (sekme açık unutulunca ortalama şişmesin) */
    private const MAX_DURATION = 1800;

    /** @var array<string, array> türlere göre kayıt listesi (istek boyunca) */
    private array $catalogs = [];

    public readonly CarbonImmutable $previousStart;
    public readonly CarbonImmutable $previousEnd;

    public function __construct(
        public readonly CarbonImmutable $start,
        public readonly CarbonImmutable $end,
        public readonly ?string $device = null,
    ) {
        $days = (int) $start->diffInDays($end->startOfDay()) + 1;
        $this->previousEnd = $start->subSecond();
        $this->previousStart = $start->subDays($days);
    }

    /**
     * Bütün içerikler (dönemde görüntülenen ya da tıklanan): tür, kayıt, görüntüleme, ziyaretçi, süre, kaydırma, tıklama.
     *
     * @return Collection<int, object>
     */
    public function rows(?CarbonImmutable $from = null, ?CarbonImmutable $to = null): Collection
    {
        [$from, $to] = [$from ?? $this->start, $to ?? $this->end];
        $dur = 'CASE WHEN duration > ' . self::MAX_DURATION . ' THEN ' . self::MAX_DURATION . ' ELSE duration END';

        $visits = $this->visits($from, $to)
            ->selectRaw("path, COUNT(*) as views, COUNT(DISTINCT COALESCE(ip_hash, visitor_id)) as visitors,
                SUM({$dur}) as dur_sum, COUNT(duration) as dur_n, SUM(scroll) as scroll_sum, COUNT(scroll) as scroll_n")
            ->groupBy('path')->get();

        $rows = [];
        $row = function (string $type, string $key) use (&$rows) {
            return $rows["{$type}:{$key}"] ??= (object) ['type' => $type, 'key' => $key, 'views' => 0, 'visitors' => 0,
                'dur_sum' => 0, 'dur_n' => 0, 'scroll_sum' => 0, 'scroll_n' => 0, 'clicks' => 0, 'paths' => []];
        };

        foreach ($visits as $v) {
            if (!$parsed = self::parse($v->path)) {
                continue;
            }
            $r = $row($parsed['type'], $parsed['slug']);
            $r->views += (int) $v->views;
            $r->visitors += (int) $v->visitors;
            $r->dur_sum += (int) $v->dur_sum;
            $r->dur_n += (int) $v->dur_n;
            $r->scroll_sum += (int) $v->scroll_sum;
            $r->scroll_n += (int) $v->scroll_n;
            $r->paths[] = $v->path;
        }

        // Sayfadan partnere giden tıklamalar (blog, yer, şehir)
        $byPath = $this->clicks($from, $to)->selectRaw('path, COUNT(*) as total')->groupBy('path')->get();
        foreach ($byPath as $c) {
            $parsed = self::parse($c->path);
            if ($parsed && $parsed['type'] !== 'activity') {
                $row($parsed['type'], $parsed['slug'])->clicks += (int) $c->total;
            }
        }

        // Resolve: adres → kayıt
        $rows = collect($rows)->map(fn ($r) => $this->attach($r))->filter(fn ($r) => $r->id !== null || $r->views > 0);

        // Aktivite tıklamaları: ürünün kendisine (nerede tıklanmış olursa olsun)
        $byActivity = $this->clicks($from, $to)->whereNotNull('activity_id')
            ->selectRaw('activity_id, COUNT(*) as total')->groupBy('activity_id')->pluck('total', 'activity_id');
        // Aynı kaydın dillere göre adresleri (/en/blog/x, /tr/blog/y) tek satırda toplanır
        $keyed = $rows->groupBy(fn ($r) => $r->type . '#' . ($r->id ?? $r->key))->map(function ($group) {
            $first = $group->first();
            foreach ($group->slice(1) as $r) {
                foreach (['views', 'visitors', 'dur_sum', 'dur_n', 'scroll_sum', 'scroll_n', 'clicks'] as $f) {
                    $first->{$f} += $r->{$f};
                }
                $first->paths = [...$first->paths, ...$r->paths];
            }

            return $first;
        });
        foreach ($byActivity as $id => $total) {
            $k = "activity#{$id}";
            if (!$keyed->has($k)) {
                $meta = $this->catalog('activity')['ids'][$id] ?? null;
                if (!$meta) {
                    continue;
                }
                $keyed[$k] = (object) ['type' => 'activity', 'key' => $meta['slug'], 'views' => 0, 'visitors' => 0, 'dur_sum' => 0,
                    'dur_n' => 0, 'scroll_sum' => 0, 'scroll_n' => 0, 'clicks' => 0, 'paths' => [], 'id' => (int) $id, 'title' => $meta['title'], 'slug' => $meta['slug'], 'city' => $meta['city']];
            }
            $keyed[$k]->clicks = (int) $total;
        }

        return $keyed->values()->map(function ($r) {
            $r->duration = $r->dur_n > 0 ? (int) round($r->dur_sum / $r->dur_n) : null;
            $r->scroll = $r->scroll_n > 0 ? (int) round($r->scroll_sum / $r->scroll_n) : null;
            $r->rate = $r->visitors > 0 ? round(min($r->clicks, $r->visitors) / $r->visitors * 100, 1) : null;
            $r->label = self::TYPES[$r->type]['label'];

            return $r;
        });
    }

    /**
     * Sayfanın üstündeki kartlar: dönem toplamı + önceki döneme göre değişim.
     *
     * @return array<string, array{value: float|int|null, previous: float|int|null, change: ?float}>
     */
    public function kpis(Collection $rows, ?string $type = null): array
    {
        $now = $this->totals($rows);
        $before = $this->totals($this->rows($this->previousStart, $this->previousEnd)->when($type, fn ($c) => $c->where('type', $type)));

        return collect($now)->map(fn ($value, $key) => [
            'value' => $value,
            'previous' => $before[$key],
            'change' => $before[$key] > 0 && $value !== null ? round(($value - $before[$key]) / $before[$key] * 100, 1) : null,
        ])->all();
    }

    /** @return array{views: int, visitors: int, clicks: int, ctr: float, duration: ?int, scroll: ?int} */
    private function totals(Collection $rows): array
    {
        $durN = $rows->sum('dur_n');
        $scrollN = $rows->sum('scroll_n');
        $visitors = (int) $rows->sum('visitors');

        return [
            'views' => (int) $rows->sum('views'),
            'visitors' => $visitors,
            'clicks' => (int) $rows->sum('clicks'),
            'ctr' => $visitors > 0 ? round(min($rows->sum('clicks'), $visitors) / $visitors * 100, 1) : 0.0,
            'duration' => $durN > 0 ? (int) round($rows->sum('dur_sum') / $durN) : null,
            'scroll' => $scrollN > 0 ? (int) round($rows->sum('scroll_sum') / $scrollN) : null,
        ];
    }

    /**
     * Günlük seri (grafik): ya bütün içerik sayfaları (tür filtresiyle) ya da tek içeriğin adresleri.
     *
     * @param  list<string>|null  $paths  tek içerik: o içeriğin adresleri
     * @return array{labels: list<string>, visitors: list<int>, views: list<int>, clicks: list<int>, ctr: list<float>}
     */
    public function daily(?string $type = null, ?array $paths = null, ?int $activityId = null): array
    {
        $scope = function (Builder $q) use ($type, $paths) {
            if ($paths !== null) {
                return $q->whereIn('path', $paths ?: ['-']);
            }
            $segments = $type ? [self::TYPES[$type]['segment']] : array_column(self::TYPES, 'segment');

            return $q->where(fn ($w) => collect($segments)->each(fn ($s) => $w->orWhere('path', 'like', "%/{$s}/%")));
        };

        $visits = $scope($this->visits($this->start, $this->end))
            ->selectRaw('DATE(created_at) as day, COUNT(*) as views, COUNT(DISTINCT COALESCE(ip_hash, visitor_id)) as visitors')
            ->groupBy('day')->get()->keyBy('day');

        $clickQuery = $this->clicks($this->start, $this->end);
        if ($activityId) {
            $clickQuery->where('activity_id', $activityId);
        } elseif ($type === 'activity') {
            $clickQuery->whereNotNull('activity_id');
        } else {
            $scope($clickQuery);
        }
        $clicks = $clickQuery->selectRaw('DATE(created_at) as day, COUNT(*) as clicks, COUNT(DISTINCT COALESCE(ip_hash, visitor_id)) as clickers')
            ->groupBy('day')->get()->keyBy('day');

        $series = ['labels' => [], 'visitors' => [], 'views' => [], 'clicks' => [], 'ctr' => []];
        foreach (CarbonPeriod::create($this->start, $this->end->startOfDay()) as $date) {
            $key = $date->toDateString();
            $visitors = (int) ($visits[$key]->visitors ?? 0);
            $series['labels'][] = $date->locale(app()->getLocale())->translatedFormat('d M');
            $series['visitors'][] = $visitors;
            $series['views'][] = (int) ($visits[$key]->views ?? 0);
            $series['clicks'][] = (int) ($clicks[$key]->clicks ?? 0);
            $series['ctr'][] = $visitors > 0 ? round(min((int) ($clicks[$key]->clickers ?? 0), $visitors) / $visitors * 100, 1) : 0;
        }

        return $series;
    }

    /**
     * Tek içeriğin ayrıntısı: diller, kaynaklar, ülkeler, cihazlar, okuma derinliği, tıklamaların nereye/nereden gittiği.
     */
    public function detail(string $type, int $id): ?array
    {
        $meta = $this->catalog($type)['ids'][$id] ?? null;
        if (!$meta) {
            return null;
        }
        $paths = $this->pathsFor($type, $meta);
        $visits = fn () => $this->visits($this->start, $this->end)->whereIn('path', $paths);
        $who = 'COUNT(DISTINCT COALESCE(ip_hash, visitor_id))';

        $share = function ($rows, callable $label, int $limit = 6) {
            $rows = collect($rows)->sortByDesc('total')->values();
            $sum = max(1, $rows->sum('total'));
            $items = $rows->take($limit)->map(fn ($r) => (object) ['label' => $label($r->label), 'total' => (int) $r->total]);
            if ($rows->count() > $limit) {
                $items->push((object) ['label' => __('Diğer'), 'total' => (int) $rows->slice($limit)->sum('total')]);
            }

            return $items->each(fn ($i) => $i->percent = round($i->total / $sum * 100, 1));
        };

        $languages = $visits()->selectRaw("path as label, {$who} as total")->groupBy('path')->get()
            ->groupBy(fn ($r) => self::parse($r->label)['locale'] ?? 'en')
            ->map(fn ($g, $loc) => (object) ['label' => $loc, 'total' => $g->sum('total')]);
        $languageNames = \App\Models\Language::pluck('name', 'code');

        // Kaynak: ziyaretin kendi kaynağı (girişte dolu); boşsa site içinden ya da doğrudan gelmiştir
        $sources = $visits()->selectRaw("COALESCE(NULLIF(utm_source, ''), NULLIF(referrer_host, '')) as label, COUNT(*) as total")->groupBy('label')->get();
        $countries = $visits()->selectRaw("country as label, {$who} as total")->groupBy('country')->get();
        $devices = $visits()->selectRaw("device as label, {$who} as total")->groupBy('device')->get();
        $deviceNames = ['desktop' => __('Bilgisayar'), 'mobile' => __('Telefon'), 'tablet' => __('Tablet')];

        // Okuma derinliği: sayfanın ne kadarını gördüler (kaydırma ölçülen görüntülemeler)
        $depth = $visits()->whereNotNull('scroll')->selectRaw("CASE WHEN scroll >= 90 THEN 4 WHEN scroll >= 75 THEN 3 WHEN scroll >= 50 THEN 2 WHEN scroll >= 25 THEN 1 ELSE 0 END as label, COUNT(*) as total")
            ->groupBy('label')->get();
        $depthNames = [4 => __('Sonuna kadar (%90+)'), 3 => __('%75 – %90'), 2 => __('%50 – %75'), 1 => __('%25 – %50'), 0 => __('%25\'ten az')];
        $depthRows = collect($depthNames)->map(fn ($n, $k) => (object) ['label' => $k, 'total' => (int) ($depth->firstWhere('label', $k)->total ?? 0)]);
        $depthSum = max(1, $depthRows->sum('total'));

        // Tıklamalar: aktivitede "nereden geldi" (hangi sayfadan), diğerlerinde "nereye gitti" (hangi ürün)
        if ($type === 'activity') {
            $clickRows = $this->clicks($this->start, $this->end)->where('activity_id', $id)
                ->selectRaw('path, COUNT(*) as total')->groupBy('path')->orderByDesc('total')->limit(10)->get()
                ->map(fn ($r) => (object) ['total' => (int) $r->total, ...$this->describePath($r->path)]);
        } else {
            $clickRows = $this->clicks($this->start, $this->end)->whereIn('path', $paths)
                ->selectRaw('activity_id, partner, COUNT(*) as total')->groupBy('activity_id', 'partner')->orderByDesc('total')->limit(10)->get()
                ->map(function ($r) {
                    $a = $r->activity_id ? ($this->catalog('activity')['ids'][$r->activity_id] ?? null) : null;

                    return (object) ['total' => (int) $r->total, 'type' => $a ? 'activity' : null, 'id' => $a ? (int) $r->activity_id : null,
                        'title' => $a['title'] ?? Str::headline((string) $r->partner), 'path' => null];
                });
        }
        $partners = $this->clicks($this->start, $this->end)
            ->when($type === 'activity', fn ($q) => $q->where('activity_id', $id), fn ($q) => $q->whereIn('path', $paths))
            ->selectRaw('partner as label, COUNT(*) as total')->groupBy('partner')->get();

        return [
            'meta' => $meta,
            'paths' => $paths,
            'languages' => $share($languages, fn ($code) => ($languageNames[$code] ?? strtoupper($code)) . ' (' . strtoupper($code) . ')', 8),
            'sources' => $share($sources, fn ($l) => $l ?: __('Site içi / doğrudan')),
            'countries' => $share($countries, fn ($l) => $l ? Analytics::flag($l) . ' ' . (\Locale::getDisplayRegion("-{$l}", app()->getLocale()) ?: $l) : __('Bilinmiyor')),
            'devices' => $share($devices, fn ($l) => $deviceNames[$l] ?? __('Bilinmiyor'), 3),
            'partners' => $share($partners, fn ($l) => Str::headline((string) $l), 5),
            'depth' => $depthRows->map(fn ($r) => (object) ['label' => $depthNames[$r->label], 'total' => $r->total, 'percent' => round($r->total / $depthSum * 100, 1)])->values(),
            'clickRows' => $clickRows,
        ];
    }

    /** Bir sitedeki adresi (/tr/blog/x) panelde gösterilecek hâle getirir: tür, kayıt, başlık */
    public function describePath(string $path): array
    {
        $parsed = self::parse($path);
        if ($parsed) {
            $id = $this->catalog($parsed['type'])['slugs'][$parsed['slug']] ?? null;
            if ($id) {
                return ['type' => $parsed['type'], 'id' => $id, 'title' => $this->catalog($parsed['type'])['ids'][$id]['title'], 'path' => $path];
            }
        }

        return ['type' => null, 'id' => null, 'title' => $path, 'path' => $path];
    }

    /** Arama listesi: başlıkta / adreste / şehirde geçen içerikler; başı uyanlar önce */
    public function search(string $term, int $limit = 12): Collection
    {
        $term = Str::lower(Str::ascii(trim($term)));
        if ($term === '') {
            return collect();
        }

        return collect(self::TYPES)->keys()->flatMap(fn ($type) => collect($this->catalog($type)['ids'])
            ->map(fn ($m, $id) => ['type' => $type, 'id' => (int) $id, 'title' => $m['title'], 'city' => $m['city'],
                'hay' => Str::lower(Str::ascii($m['title'])), 'slug' => $m['slug']])
            ->filter(fn ($m) => str_contains($m['hay'], $term) || str_contains($m['slug'], $term) || str_contains(Str::lower(Str::ascii((string) $m['city'])), $term)))
            ->sortBy([fn ($a, $b) => (int) !str_starts_with($a['hay'], $term) <=> (int) !str_starts_with($b['hay'], $term),
                fn ($a, $b) => (int) !str_contains($a['hay'], $term) <=> (int) !str_contains($b['hay'], $term),
                fn ($a, $b) => mb_strlen($a['title']) <=> mb_strlen($b['title'])])
            ->take($limit)->values();
    }

    /** Süre: 75 → "1 dk 15 sn" */
    public static function duration(?int $seconds): string
    {
        if ($seconds === null) {
            return '—';
        }

        return $seconds >= 60 ? __(':m dk :s sn', ['m' => intdiv($seconds, 60), 's' => $seconds % 60]) : __(':s sn', ['s' => $seconds]);
    }

    /** Tür rozeti renkleri (panel bölüm renkleriyle aynı) */
    public const TONES = ['blog' => 'bg-violet-100 text-violet-700', 'activity' => 'bg-emerald-100 text-emerald-700',
        'attraction' => 'bg-amber-100 text-amber-800', 'city' => 'bg-cyan-100 text-cyan-700'];

    /**
     * Sitedeki adres → tür + slug + dil. İçerik sayfası değilse null.
     *
     * @return array{type: string, slug: string, locale: ?string}|null
     */
    public static function parse(string $path): ?array
    {
        $path = strtok($path, '?#');
        $segments = array_values(array_filter(explode('/', (string) $path), 'strlen'));
        $locale = null;
        if ($segments && preg_match('/^[a-z]{2}(-[a-z]{2})?$/i', $segments[0]) && !in_array($segments[0], array_column(self::TYPES, 'segment'), true)) {
            $locale = strtolower(array_shift($segments));
        }
        $type = array_search($segments[0] ?? '', array_column(self::TYPES, 'segment', null), true);
        if ($type === false || count($segments) < 2) {
            return null;
        }
        $type = array_keys(self::TYPES)[$type];
        $slug = Str::lower(rawurldecode(implode('/', array_slice($segments, 1))));
        if (in_array($slug, self::RESERVED[$type] ?? [], true)) {
            return null;
        }

        return ['type' => $type, 'slug' => $slug, 'locale' => $locale];
    }

    /** Bir içeriğin sitedeki bütün olası adresleri (her dil × İngilizce ya da o dilin adresi) */
    public function pathsFor(string $type, array $meta): array
    {
        $segment = self::TYPES[$type]['segment'];
        $locales = once(fn () => \App\Models\Language::pluck('code')->map(fn ($c) => strtolower($c))->push('en')->unique()->all());
        $paths = ["/{$segment}/{$meta['slug']}"];
        foreach ($locales as $loc) {
            $paths[] = "/{$loc}/{$segment}/{$meta['slug']}";
            if (!empty($meta['slugs'][$loc])) {
                $paths[] = "/{$loc}/{$segment}/{$meta['slugs'][$loc]}";
            }
        }

        return array_values(array_unique($paths));
    }

    /** Satıra kaydı bağlar (slug → id, başlık, şehir) */
    private function attach(object $r): object
    {
        $catalog = $this->catalog($r->type);
        $id = $catalog['slugs'][$r->key] ?? null;
        $meta = $id ? $catalog['ids'][$id] : null;
        $r->id = $id;
        $r->title = $meta['title'] ?? Str::headline(Str::afterLast($r->key, '/'));
        $r->slug = $meta['slug'] ?? $r->key;
        $r->city = $meta['city'] ?? null;

        return $r;
    }

    /**
     * Türün bütün kayıtları: id → {başlık, slug, dillere göre slug, şehir} ve her slug → id. 10 dk saklanır.
     *
     * @return array{ids: array<int, array{title: string, slug: string, slugs: array, city: ?string}>, slugs: array<string, int>}
     */
    public function catalog(string $type): array
    {
        return $this->catalogs[$type] ??= Cache::remember("content-stats:catalog:{$type}", 600, function () use ($type) {
            $cities = City::pluck('name', 'id');
            $records = match ($type) {
                'blog' => Blog::query()->get(['id', 'title', 'slug', 'slugs', 'city_id']),
                'activity' => Activity::query()->get(['id', 'name', 'slug', 'slugs', 'city_id']),
                'attraction' => Attraction::query()->get(['id', 'name', 'slug', 'city_id']),
                'city' => City::query()->get(['id', 'name', 'slug']),
            };

            $ids = [];
            $slugs = [];
            foreach ($records as $m) {
                $title = match ($type) {
                    'blog' => $m->getTranslation('title', 'en', true),
                    'activity', 'attraction' => $m->getTranslation('name', 'en', true),
                    'city' => $m->name,
                };
                $localized = $type === 'blog' || $type === 'activity' ? (array) ($m->slugs ?? []) : [];
                $ids[$m->id] = ['title' => (string) ($title ?: $m->slug), 'slug' => (string) $m->slug, 'slugs' => $localized,
                    'city' => $type === 'city' ? null : ($cities[$m->city_id] ?? null)];
                $slugs[Str::lower((string) $m->slug)] = $m->id;
                foreach ($localized as $s) {
                    $slugs[Str::lower((string) $s)] ??= $m->id;
                }
            }

            return ['ids' => $ids, 'slugs' => $slugs];
        });
    }

    private function visits(CarbonImmutable $from, CarbonImmutable $to): Builder
    {
        return Visit::query()->human()->whereBetween('created_at', [$from, $to])
            ->when($this->device, fn ($q, $d) => $q->where('device', $d));
    }

    private function clicks(CarbonImmutable $from, CarbonImmutable $to): Builder
    {
        return AffiliateClick::query()->human()->whereBetween('created_at', [$from, $to])
            ->when($this->device, fn ($q, $d) => $q->where('device', $d));
    }
}
