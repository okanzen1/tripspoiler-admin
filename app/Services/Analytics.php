<?php

namespace App\Services;

use App\Models\AffiliateClick;
use App\Models\Partner;
use App\Models\Visit;
use Carbon\CarbonImmutable;
use Carbon\CarbonPeriod;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Seçilen dönem için analitik özetleri. Tüm hesaplar visits + affiliate_clicks
 * tablolarından canlı yapılır.
 */
class Analytics
{
    public const RANGES = [1 => 'Bugün', 7 => 'Son 7 gün', 30 => 'Son 30 gün', 90 => 'Son 90 gün'];

    private ?array $partnerNames = null;

    public readonly CarbonImmutable $start;
    public readonly CarbonImmutable $end;
    private readonly CarbonImmutable $previousStart;
    private readonly CarbonImmutable $previousEnd;

    /** Gün sayısı (son X gün) ya da takvimden seçilen tarih aralığı */
    public readonly int $days;

    public readonly bool $custom;

    /**
     * @param  array{device?: ?string, country?: ?string}  $filters  bütün hesaplara uygulanır (sayfanın üstündeki filtre çubuğu)
     */
    public function __construct(int $days, ?CarbonImmutable $from = null, ?CarbonImmutable $to = null, public readonly array $filters = [])
    {
        $this->custom = $from !== null && $to !== null;
        if ($this->custom) {
            [$from, $to] = $from->greaterThan($to) ? [$to, $from] : [$from, $to];
            $this->end = $to->endOfDay();
            $this->start = $from->startOfDay();
            $days = (int) $this->start->diffInDays($this->end->startOfDay()) + 1;
        } else {
            $this->end = CarbonImmutable::now()->endOfDay();
            $this->start = $this->end->subDays($days - 1)->startOfDay();
        }
        $this->days = $days;
        $this->previousEnd = $this->start->subSecond();
        $this->previousStart = $this->start->subDays($days);
    }

    /**
     * KPI'lar: değer + önceki döneme göre değişim (%).
     *
     * @return array<string, array{value: float|int, previous: float|int, change: ?float}>
     */
    public function kpis(): array
    {
        $current = $this->totals($this->start, $this->end);
        $previous = $this->totals($this->previousStart, $this->previousEnd);

        return collect($current)->map(fn ($value, $key) => [
            'value' => $value,
            'previous' => $previous[$key],
            'change' => $previous[$key] > 0 ? round(($value - $previous[$key]) / $previous[$key] * 100, 1) : null,
        ])->all();
    }

    /**
     * Günlük seriler (boş günler 0).
     *
     * @return array{labels: list<string>, visitors: list<int>, views: list<int>, clicks: list<int>, ctr: list<float>}
     */
    public function daily(): array
    {
        $visits = $this->visits($this->start, $this->end)
            ->selectRaw('DATE(created_at) as day, COUNT(DISTINCT COALESCE(ip_hash, visitor_id)) as visitors, COUNT(*) as views')
            ->groupBy('day')->get()->keyBy('day');

        $clicks = $this->clicks($this->start, $this->end)
            ->selectRaw('DATE(created_at) as day, COUNT(*) as clicks, COUNT(DISTINCT COALESCE(ip_hash, visitor_id)) as clickers')
            ->groupBy('day')->get()->keyBy('day');

        $series = ['labels' => [], 'visitors' => [], 'views' => [], 'clicks' => [], 'ctr' => []];

        foreach (CarbonPeriod::create($this->start, $this->end->startOfDay()) as $date) {
            $key = $date->toDateString();
            $visitors = (int) ($visits[$key]->visitors ?? 0);
            $clickers = (int) ($clicks[$key]->clickers ?? 0);

            $series['labels'][] = $date->locale(app()->getLocale())->translatedFormat('d M');
            $series['visitors'][] = $visitors;
            $series['views'][] = (int) ($visits[$key]->views ?? 0);
            $series['clicks'][] = (int) ($clicks[$key]->clicks ?? 0);
            $series['ctr'][] = $visitors > 0 ? round($clickers / $visitors * 100, 1) : 0;
        }

        return $series;
    }

    /**
     * En çok tıklama getiren sayfalar (görüntüleme ve tıklama oranıyla).
     */
    public function topPages(int $limit = 8): Collection
    {
        $views = $this->visits($this->start, $this->end)
            ->selectRaw('path, MAX(page_type) as page_type, COUNT(*) as views, COUNT(DISTINCT COALESCE(ip_hash, visitor_id)) as visitors')
            ->groupBy('path')->get()->keyBy('path');

        $clicks = $this->clicks($this->start, $this->end)
            ->selectRaw('path, COUNT(*) as clicks, COUNT(DISTINCT COALESCE(ip_hash, visitor_id)) as clickers')
            ->groupBy('path')->get()->keyBy('path');

        return $views->keys()->merge($clicks->keys())->unique()
            ->map(function (string $path) use ($views, $clicks) {
                $visitors = (int) ($views[$path]->visitors ?? 0);
                $clickers = (int) ($clicks[$path]->clickers ?? 0);

                return (object) [
                    'path' => $path,
                    'type' => $views[$path]->page_type ?? null,
                    'views' => (int) ($views[$path]->views ?? 0),
                    'clicks' => (int) ($clicks[$path]->clicks ?? 0),
                    'ctr' => $visitors > 0 ? round($clickers / $visitors * 100, 1) : null,
                ];
            })
            ->sortByDesc(fn ($row) => [$row->clicks, $row->views])
            ->take($limit)
            ->values();
    }

    /**
     * Tıklamaların partnerlere dağılımı.
     */
    public function partners(): Collection
    {
        return $this->share(
            $this->clicks($this->start, $this->end)->selectRaw('partner as label, COUNT(*) as total')->groupBy('partner'),
            // Partner adı Partnerler tablosundan; kayıtlı değilse koddan türetilir
            fn ($label) => $this->partnerNames()[$label] ?? Str::headline($label),
        );
    }

    /**
     * Tıklamalar türe göre: aktivite, otel, (araç kiralama), diğer.
     *
     * @return array<string, int>
     */
    public function clickTypes(): array
    {
        return AffiliateClick::countByType($this->clicks($this->start, $this->end));
    }

    /**
     * Otel tıklamaları: hangi otel sitesine (Booking.com, Airbnb…) ve hangi şehirden.
     *
     * @return array{sites: Collection, cities: Collection}
     */
    public function hotelClicks(): array
    {
        $rows = fn (array $counts) => collect($counts)->map(fn ($total, $label) => (object) ['label' => $label, 'total' => $total])->values();

        return array_map(fn (array $counts) => $this->bars($rows($counts), fn ($label) => $label, 8), AffiliateClick::hotelCounts($this->clicks($this->start, $this->end)));
    }

    /**
     * Trafik kaynakları: her oturumun giriş sayfasındaki utm_source, yoksa referrer.
     * Sonraki sayfalarda kaynak boş olduğu için sadece giriş sayfaları sayılır.
     */
    public function sources(): Collection
    {
        $landings = $this->visits($this->start, $this->end)->selectRaw('MIN(id)')->groupBy('session_id');

        // Yapay zekâ asistanları adıyla (chatgpt.com → ChatGPT; App\Support\AiAssistants)
        [$label, $bindings] = \App\Support\AiAssistants::sqlLabel('COALESCE(utm_source, referrer_host)');

        return $this->share(
            Visit::query()->whereIn('id', $landings)
                ->selectRaw("{$label} as label, COUNT(*) as total", $bindings)
                ->groupBy('label'),
            fn ($label) => $label ?: __('Doğrudan'),
            limit: 6,
        );
    }

    public function devices(): Collection
    {
        $names = ['desktop' => __('Masaüstü'), 'mobile' => __('Mobil'), 'tablet' => __('Tablet')];

        return $this->share(
            $this->visits($this->start, $this->end)->selectRaw('device as label, COUNT(DISTINCT COALESCE(ip_hash, visitor_id)) as total')->groupBy('device'),
            fn ($label) => $names[$label] ?? __('Bilinmiyor'),
        );
    }

    public function countries(): Collection
    {
        return $this->share(
            $this->visits($this->start, $this->end)->selectRaw('country as label, COUNT(DISTINCT COALESCE(ip_hash, visitor_id)) as total')->groupBy('country'),
            fn ($label) => $label ? (\Locale::getDisplayRegion("-{$label}", app()->getLocale()) ?: $label) : __('Bilinmiyor'),
            limit: 6,
        );
    }

    private function partnerNames(): array
    {
        return $this->partnerNames ??= Partner::pluck('name', 'slug')->all();
    }

    /** Site analitik saatlerini bu saat diliminde yazar (tripspoiler Tracker::TIMEZONE); canlı hesaplar da buna göre */
    public const TIMEZONE = 'Europe/Istanbul';

    /** Canlı listedeki filtreler: zaman aralığı (gün; 0 = bugün) */

    /**
     * Canlı: son 5 dakikada sitede olanlar, şu an açık sayfalar ve IP'ye göre gruplanmış ziyaretçiler.
     *
     * @param  array{q?: ?string, from?: string, to?: string, country?: ?string, device?: ?string}  $filters
     * @return array{active: int, today: int, pages: Collection, visitors: Collection, countries: Collection}
     */
    /** Şu an sitede: son 5 dakikada gelen tekil ziyaretçi (demo hariç; filtreden bağımsız) */
    public static function activeNow(): int
    {
        $since = now(self::TIMEZONE)->subMinutes(5)->format('Y-m-d H:i:s');

        return Visit::query()->human()->where('created_at', '>=', $since)
            ->distinct()->count(DB::raw('COALESCE(ip_hash, visitor_id)'));
    }

    public static function live(array $filters = [], int $limit = 50): array
    {
        $now = now(self::TIMEZONE);
        $since = $now->copy()->subMinutes(5)->format('Y-m-d H:i:s');
        $today = $now->copy()->startOfDay()->format('Y-m-d H:i:s');
        $real = fn () => Visit::query()->human();
        $lastAt = $real()->max('created_at');

        return [
            // Son ziyaret ne zaman: "şu an 0" iken sebebi görünsün (gerçekten kimse yok mu, saat mi kaymış)
            'last_at' => $lastAt ? \Carbon\Carbon::parse($lastAt, self::TIMEZONE) : null,
            'now' => $now,
            'active' => self::activeNow(),
            'today' => $real()->where('created_at', '>=', $today)->distinct()->count(DB::raw('COALESCE(ip_hash, visitor_id)')),
            'pages' => $real()->where('created_at', '>=', $since)
                ->selectRaw('path, COUNT(DISTINCT COALESCE(ip_hash, visitor_id)) as total')->groupBy('path')->orderByDesc('total')->limit(6)->get(),
            'visitors' => self::visitors($filters, $limit),
            'countries' => $real()->where('created_at', '>=', $now->copy()->subDays(90)->format('Y-m-d H:i:s'))->whereNotNull('country')->distinct()->orderBy('country')->pluck('country'),
        ];
    }

    /**
     * Ziyaretçiler IP'ye göre (şifreli; parmak izi ip_hash ile, IP yoksa tarayıcı kimliğine göre) gruplanır: son görülme, sayfa ve oturum sayısı,
     * son sayfa, ilk geliş kaynağı, partner tıklamaları.
     */
    public static function visitors(array $filters = [], int $limit = 50): Collection
    {
        // dönem: sayfanın üstündeki filtreyle aynı tarih aralığı (from–to, gün olarak); yoksa bugün
        $today = now(self::TIMEZONE)->toDateString();
        $from = $filters['from'] ?? $today;
        $to = $filters['to'] ?? $today;
        $query = Visit::query()->human()
            ->whereBetween('created_at', ["{$from} 00:00:00", "{$to} 23:59:59"])
            ->when($filters['country'] ?? null, fn ($q, $country) => $q->where('country', $country))
            ->when($filters['device'] ?? null, fn ($q, $device) => $q->where('device', $device))
            ->when(trim((string) ($filters['q'] ?? '')), fn ($q, $term) => $q->where(fn ($w) => $w
                // IP şifreli: tam IP yazılırsa parmak iziyle bulunur
                ->where('ip_hash', \App\Support\Privacy::hash($term))->orWhere('path', 'like', "%{$term}%")->orWhere('city', 'like', "%{$term}%")
                ->orWhere('referrer_host', 'like', "%{$term}%")->orWhere('utm_source', 'like', "%{$term}%")));

        $base = clone $query;
        $groups = $query->selectRaw('COALESCE(ip_hash, visitor_id) as who, MAX(id) as last_id, MIN(id) as first_id, COUNT(*) as views, COUNT(DISTINCT session_id) as sessions, SUM(duration) as duration, COUNT(duration) as measured')
            ->groupBy('who')->orderByDesc('last_id')->limit($limit)->get();
        if ($groups->isEmpty()) {
            return collect();
        }

        // Süre ölçümünden önceki ziyaretler: oturum başına ilk ve son sayfa arası (tahmini; son sayfada geçen süre bilinmez)
        $spans = (clone $base)->whereIn(DB::raw('COALESCE(ip_hash, visitor_id)'), $groups->pluck('who'))
            ->selectRaw('COALESCE(ip_hash, visitor_id) as who, session_id, MIN(created_at) as started, MAX(created_at) as ended')
            ->groupBy('who', 'session_id')->get()
            ->groupBy('who')->map(fn ($sessions) => $sessions->sum(fn ($s) => max(0, strtotime((string) $s->ended) - strtotime((string) $s->started))));

        $rows = Visit::query()->whereIn('id', $groups->pluck('last_id')->merge($groups->pluck('first_id')))->get()->keyBy('id');
        // Partner sütunu: kaç tıklama + hangi partnere, hangi linke gitti (en yeni önce)
        $clicks = AffiliateClick::query()->whereIn(DB::raw('COALESCE(ip_hash, visitor_id)'), $groups->pluck('who'))
            ->selectRaw('COALESCE(ip_hash, visitor_id) as who, partner, target_url, created_at')->latest('id')->get()->groupBy('who');

        return $groups->map(fn ($group) => (object) [
            'who' => $group->who,
            'last' => $rows[$group->last_id],
            'first' => $rows[$group->first_id],
            'views' => (int) $group->views,
            'sessions' => (int) $group->sessions,
            // ölçülen süre (sekme öndeyken); yoksa sayfalar arası zamandan tahmin; o da yoksa bilinmiyor (null)
            'duration' => (int) $group->measured > 0 ? (int) $group->duration : (($spans[$group->who] ?? 0) > 0 ? (int) $spans[$group->who] : null),
            'estimated' => (int) $group->measured === 0 && ($spans[$group->who] ?? 0) > 0,
            'clicks' => isset($clicks[$group->who]) ? $clicks[$group->who]->count() : 0,
            'clickList' => isset($clicks[$group->who]) ? $clicks[$group->who]->values() : collect(),
        ]);
    }

    /**
     * Tek ziyaretçinin (IP ya da tarayıcı kimliği) bütün geçmişi: oturum oturum sayfalar ve partner tıklamaları.
     *
     * @return array{visits: Collection, clicks: Collection, sessions: Collection}
     */
    public static function visitor(string $who): array
    {
        // Açık IP verilirse (ör. Claude aracı) parmak izine çevrilir; panel bağlantıları zaten parmak izi taşır
        if (filter_var($who, FILTER_VALIDATE_IP)) {
            $who = (string) \App\Support\Privacy::hash($who);
        }
        $match = fn ($q) => $q->where(fn ($w) => $w->where('ip_hash', $who)->orWhere(fn ($v) => $v->whereNull('ip_hash')->where('visitor_id', $who)));
        $visits = $match(Visit::query())->latest('id')->limit(1000)->get();
        $clicks = $match(AffiliateClick::query())->latest('id')->limit(500)->get();
        // her sayfada nereye tıkladı (sıcaklık haritası kayıtları)
        $pageClicks = \App\Models\PageClick::query()->whereIn('visit_id', $visits->pluck('id'))->orderBy('id')
            ->get(['visit_id', 'label', 'href', 'at', 'rage', 'dead'])->groupBy('visit_id');
        $visits->each(fn ($visit) => $visit->setRelation('pageClicks', $pageClicks[$visit->id] ?? collect()));

        // Oturumlar: en yenisi üstte; içinde sayfalar ve tıklamalar zaman sırasıyla
        $sessions = $visits->concat($clicks->map(fn ($c) => tap(clone $c, fn ($x) => $x->is_click = true)))
            ->groupBy('session_id')
            ->map(fn ($items) => $items->sortBy('created_at')->values())
            ->sortByDesc(fn ($items) => $items->last()->created_at)
            ->values();

        return ['visits' => $visits, 'clicks' => $clicks, 'sessions' => $sessions];
    }

    /** Ülke kodu → bayrak emojisi */
    public static function flag(?string $country): string
    {
        return $country && preg_match('/^[A-Z]{2}$/', $country)
            ? mb_chr(0x1F1E6 + ord($country[0]) - 65) . mb_chr(0x1F1E6 + ord($country[1]) - 65)
            : '🌐';
    }

    public function hasDemoData(): bool
    {
        return Visit::where('visitor_id', 'like', 'demo_%')->exists();
    }

    public function hasAnyData(): bool
    {
        return Visit::exists() || AffiliateClick::exists();
    }

    /**
     * @return array{visitors: int, views: int, clicks: int, ctr: float}
     */
    private function totals(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $visits = $this->visits($from, $to)
            ->selectRaw('COUNT(DISTINCT COALESCE(ip_hash, visitor_id)) as visitors, COUNT(*) as views')->first();
        $clicks = $this->clicks($from, $to)
            ->selectRaw('COUNT(*) as clicks, COUNT(DISTINCT COALESCE(ip_hash, visitor_id)) as clickers')->first();

        $visitors = (int) $visits->visitors;

        return [
            'visitors' => $visitors,
            'views' => (int) $visits->views,
            'clicks' => (int) $clicks->clicks,
            'ctr' => $visitors > 0 ? round($clicks->clickers / $visitors * 100, 1) : 0.0,
        ];
    }

    /**
     * Gruplanmış sayımları yüzde payıyla döndürür; limit aşılırsa kalanlar "Diğer"e katlanır.
     */
    private function share(Builder $query, callable $label, int $limit = 5): Collection
    {
        return $this->bars($query->orderByDesc('total')->get(), $label, $limit);
    }

    /** @param  Collection  $rows  label ve total, çoktan aza */
    private function bars(Collection $rows, callable $label, int $limit): Collection
    {
        $sum = max(1, $rows->sum('total'));

        $items = $rows->take($limit)->map(fn ($row) => (object) ['label' => $label($row->label), 'total' => (int) $row->total]);

        if ($rows->count() > $limit) {
            $items->push((object) ['label' => __('Diğer'), 'total' => (int) $rows->slice($limit)->sum('total')]);
        }

        return $items->each(fn ($item) => $item->percent = round($item->total / $sum * 100, 1));
    }

    private function visits(CarbonImmutable $from, CarbonImmutable $to): Builder
    {
        return $this->filtered(Visit::query()->human()->whereBetween('created_at', [$from, $to]));
    }

    private function clicks(CarbonImmutable $from, CarbonImmutable $to): Builder
    {
        return $this->filtered(AffiliateClick::query()->human()->whereBetween('created_at', [$from, $to]));
    }

    /** Cihaz ve ülke filtresi (ziyaret ve tıklama tablolarında aynı sütunlar) */
    private function filtered(Builder $query): Builder
    {
        return $query
            ->when($this->filters['device'] ?? null, fn ($q, $device) => $q->where('device', $device))
            ->when($this->filters['country'] ?? null, fn ($q, $country) => $q->where('country', $country));
    }
}
