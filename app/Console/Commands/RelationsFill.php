<?php

namespace App\Console\Commands;

use App\Models\Activity;
use App\Models\Attraction;
use App\Models\Blog;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Var olan ilişki tablolarındaki eksikleri doldurur (hiçbir bağ silinmez, sadece eklenir):
 *  1) aktivite ↔ yer (activity_attraction): aktivitenin İngilizce başlığında yerin adı geçiyorsa (aynı şehir; uzun adlarda aynı ülke)
 *  2) blog → aktivite (activity_blog): yazıya güçlü eşleşen aktif ürünler (en çok 6): yazının kendi ürünü (başlığı ürün adıyla
 *     en az 2 ayırt edici kelimede örtüşür) ve başlıkta adı geçen yerin ürünleri. Zayıf eşleşme eklenmez; bloğu henüz yazılmamış
 *     ürün başka yazıya konmaz.
 * İlk çalışmada hepsi; sonra saatte bir yalnızca son çalışmadan beri eklenen / değişen kayıtlar (panelde elle kaldırılan bağ geri gelmez).
 */
class RelationsFill extends Command
{
    protected $signature = 'relations:fill {--all : Bütün kayıtlara bak (son çalışma zamanını yok say)} {--dry : Değiştirmeden sadece say}';

    protected $description = 'Blog, aktivite ve yer arasındaki eksik bağlantıları doldurur';

    private const LAST_RUN = 'relations-fill:last-run';

    /** eşleştirme kuralları değişince artırılır: bir sonraki çalışma bütün kayıtlara bakar */
    private const RULES = 2;

    /** yer adının sonundan atılabilen ekler ("Ephesus Ancient City" → "ephesus"; "Acropolis Museum" gibi adlara dokunulmaz) */
    private const SUFFIXES = ['ancient city', 'archaeological site', 'ruins', 'national park', 'national marine park', 'nature park'];

    private const STOP = ['the', 'and', 'with', 'from', 'tour', 'tours', 'trip', 'ticket', 'tickets', 'entry', 'guided', 'guide', 'private',
        'small', 'group', 'day', 'half', 'full', 'hour', 'hours', 'skip', 'line', 'optional', 'hotel', 'pickup', 'pick', 'transfer',
        'your', 'for', 'into', 'including', 'included', 'best', 'travel', 'what', 'know', 'how', 'visit', 'visiting', 'tips', 'complete',
        'ultimate', 'local', 'experience', 'access', 'fast', 'track', 'lunch', 'dinner', 'option', 'options', 'tour)', 'walking', 'walk',
        '2025', '2026', '2027', 'top', 'things', 'worth'];

    /** tek başına yer adı sayılmayan genel kelimeler ("Topkapi Palace and Museum" → "museum" parçası aranmaz) */
    private const GENERIC = ['museum', 'museums', 'palace', 'castle', 'beach', 'beaches', 'tower', 'cathedral', 'church', 'basilica',
        'market', 'bazaar', 'harbour', 'harbor', 'bridge', 'gardens', 'garden', 'square', 'island', 'islands', 'mosque', 'temple',
        'fortress', 'fort', 'gallery', 'old town', 'old city', 'city centre', 'city center', 'downtown', 'center', 'centre', 'park',
        'national park', 'aquarium', 'zoo', 'cruise', 'boat', 'river', 'lake', 'valley', 'mountain', 'village', 'monastery', 'abbey',
        'chapel', 'theatre', 'theater', 'opera', 'opera house', 'stadium', 'arena', 'lighthouse', 'waterfall', 'waterfalls', 'caves', 'cave',
        'harem', 'ruins', 'citadel', 'acropolis', 'port', 'marina', 'promenade', 'viewpoint', 'observatory', 'library', 'cemetery'];

    /** blog başına en çok ürün */
    private const BLOG_MAX = 6;

    /** bu puan ve üstü "güçlü eşleşme": başlıkta adı geçen yerin ürünü (3) veya başlığı yazıyla en az 2 kelime örtüşen ürün (4) */
    private const STRONG = 3;

    public function handle(): int
    {
        $dry = (bool) $this->option('dry');
        $since = $this->option('all') || Cache::get('relations-fill:rules') !== self::RULES ? null : Cache::get(self::LAST_RUN);
        $startedAt = now();

        $cityCountry = DB::table('cities')->pluck('country_id', 'id')->all();
        // şehir adı ortak kelime sayılmaz ("Lyon" hem ürün hem yazı başlığında geçer)
        $cityWords = [];
        foreach (\App\Models\City::query()->get(['id', 'name']) as $city) {
            $cityWords[$city->id] = $this->tokens((string) $city->name);
        }
        $cityNames = \App\Models\City::query()->get(['id', 'name'])->mapWithKeys(fn ($c) => [$c->id => $this->norm((string) $c->name)])->all();

        $attractions = Attraction::query()->get(['id', 'city_id', 'name', 'created_at', 'updated_at'])->map(fn ($a) => [
            'id' => $a->id,
            'city' => $a->city_id,
            'country' => $cityCountry[$a->city_id] ?? null,
            'full' => preg_replace('/^the /', '', $this->norm((string) $a->getTranslation('name', 'en', false))),
            // şehrin kendi adı yer adı sayılmaz ("Monaco" yeri "… from Monaco" turlarının hepsine bağlanmasın)
            'variants' => array_values(array_diff($this->variants((string) $a->getTranslation('name', 'en', false)), [$cityNames[$a->city_id] ?? ''])),
            'core' => $this->core(preg_replace('/^the /', '', $this->norm((string) $a->getTranslation('name', 'en', false)))),
            'new' => $since === null || $a->created_at?->timestamp > $since,
        ]);
        $allCityNames = array_flip(array_filter($cityNames));
        // başka şehirden eşleşme için ad ülkede tek olmalı (iki "National Museum" varsa hangisi belli değil)
        $nameCount = $attractions->countBy(fn ($p) => $p['country'] . '|' . $p['full'])->all();

        $activities = Activity::query()->get(['id', 'city_id', 'name', 'active', 'is_popular', 'sort_order', 'created_at', 'updated_at'])->keyBy('id')->map(fn ($a) => [
            'id' => $a->id,
            'city' => $a->city_id,
            'country' => $cityCountry[$a->city_id] ?? null,
            'title' => ' ' . $this->norm((string) $a->getTranslation('name', 'en', false)) . ' ',
            'tokens' => array_values(array_diff($this->tokens((string) $a->getTranslation('name', 'en', false)), $cityWords[$a->city_id] ?? [])),
            'popular' => (bool) $a->is_popular,
            'sort' => (int) $a->sort_order,
            'active' => (bool) $a->active,
            'new' => $since === null || $a->created_at?->timestamp > $since,
        ]);

        // 1) aktivite ↔ yer
        $existing = DB::table('activity_attraction')->get()->map(fn ($r) => $r->activity_id . ':' . $r->attraction_id)->flip();
        $byCity = $activities->groupBy('city');
        $byCountry = $activities->groupBy('country');
        $newPlaceLinks = [];
        foreach ($attractions as $place) {
            $pool = $byCity->get($place['city'], collect());
            foreach ($pool as $act) {
                if (($place['new'] || $act['new']) && $this->mentions($act['title'], $place['variants'])) {
                    $newPlaceLinks[$act['id'] . ':' . $place['id']] = ['activity_id' => $act['id'], 'attraction_id' => $place['id']];
                }
            }
            // başka şehirden günübirlik turlar (ör. "… Day Trip from Bodrum"): uzun tam ad, aynı ülke
            if ($place['country'] && mb_strlen($place['full']) >= 10 && !in_array($place['full'], self::GENERIC, true)
                && ($nameCount[$place['country'] . '|' . $place['full']] ?? 0) === 1 && $place['full'] !== ($cityNames[$place['city']] ?? '')) {
                foreach ($byCountry->get($place['country'], collect()) as $act) {
                    // tam ad ya da eki atılmış ad ("Ephesus in a Day from Istanbul" → Ephesus Ancient City); şehir adı olan kısa ad sayılmaz
                    $core = $place['core'] && mb_strlen($place['core']) >= 6 && !isset($allCityNames[$place['core']]) ? $place['core'] : null;
                    if ($act['city'] !== $place['city'] && ($place['new'] || $act['new'])
                        && (str_contains($act['title'], ' ' . $place['full'] . ' ') || ($core && str_contains($act['title'], ' ' . $core . ' ')))) {
                        $newPlaceLinks[$act['id'] . ':' . $place['id']] = ['activity_id' => $act['id'], 'attraction_id' => $place['id']];
                    }
                }
            }
        }
        $newPlaceLinks = array_values(array_filter($newPlaceLinks, fn ($row) => !$existing->has($row['activity_id'] . ':' . $row['attraction_id'])));
        if (!$dry) {
            foreach (array_chunk($newPlaceLinks, 500) as $chunk) {
                DB::table('activity_attraction')->insertOrIgnore($chunk);
            }
        }
        $this->info('Aktivite ↔ yer: ' . count($newPlaceLinks) . ' yeni bağ');

        // yerlerin ürünleri (yeni eklenenlerle birlikte)
        $placeActivities = DB::table('activity_attraction')->get()->groupBy('attraction_id')->map(fn ($rows) => $rows->pluck('activity_id')->all())->all();
        foreach ($newPlaceLinks as $row) {
            $placeActivities[$row['attraction_id']][] = $row['activity_id'];
        }
        $placesByCity = $attractions->groupBy('city');

        // 2) ve 3) blog ↔ aktivite
        $blogCities = DB::table('blog_city')->get()->groupBy('blog_id')->map(fn ($rows) => $rows->pluck('city_id')->all());
        $linkCount = DB::table('activity_blog')->select('blog_id', DB::raw('count(*) as n'), DB::raw('max(sort_order) as m'))->groupBy('blog_id')->get()->keyBy('blog_id');
        $blogLinked = DB::table('activity_blog')->get(['blog_id', 'activity_id'])->groupBy('blog_id')->map(fn ($rows) => $rows->pluck('activity_id')->all());

        $blogAdds = 0;
        Blog::query()->where(fn ($q) => $q->whereNull('kind')->orWhere('kind', '!=', 'news'))
            ->get(['id', 'city_id', 'title', 'content', 'updated_at'])
            ->each(function (Blog $blog) use ($blogCities, $blogLinked, $byCity, $placesByCity, $placeActivities, $activities, &$linkCount, &$blogAdds, $since, $dry) {
                $cityIds = array_values(array_unique(array_filter(array_merge([$blog->city_id], $blogCities->get($blog->id, [])))));
                if (!$cityIds) {
                    return; // şehri olmayan genel yazı
                }
                $title = (string) $blog->getTranslation('title', 'en', false);
                $titleNorm = ' ' . $this->norm($title) . ' ';
                $text = ' ' . $this->norm($title . ' ' . strip_tags((string) $blog->getTranslation('content', 'en', false))) . ' ';
                $titleTokens = $this->tokens($title);

                $scores = [];
                foreach ($cityIds as $cityId) {
                    foreach ($placesByCity->get($cityId, collect()) as $place) {
                        $points = $this->mentions($titleNorm, $place['variants']) ? 3 : ($this->mentions($text, $place['variants']) ? 1 : 0);
                        if ($points) {
                            foreach ($placeActivities[$place['id']] ?? [] as $actId) {
                                $scores[$actId] = ($scores[$actId] ?? 0) + $points;
                            }
                        }
                    }
                    foreach ($byCity->get($cityId, collect()) as $act) {
                        $overlap = count(array_intersect($act['tokens'], $titleTokens));
                        if ($overlap >= 2) {
                            $scores[$act['id']] = ($scores[$act['id']] ?? 0) + $overlap * 2;
                        }
                    }
                }
                // yalnızca yayındaki (aktif) ürünler; yazının şehirlerinden; zaten bağlı olanlar aday değil
                $already = $blogLinked->get($blog->id, []);
                $scores = array_filter($scores, fn ($s, $id) => $activities->has($id) && $activities[$id]['active']
                    && in_array($activities[$id]['city'], $cityIds, true) && !in_array($id, $already, true), ARRAY_FILTER_USE_BOTH);
                if (!$scores) {
                    return;
                }
                uksort($scores, fn ($a, $b) => [$scores[$b], $activities[$b]['popular'], -$activities[$b]['sort']] <=> [$scores[$a], $activities[$a]['popular'], -$activities[$a]['sort']]);

                // 2) yazıya yalnızca güçlü eşleşen ürünler (yazının kendi ürünü: başlığı ürün adıyla örtüşür; ya da başlıkta adı geçen yerin ürünü).
                //    Zayıf eşleşme eklenmez; bloğu henüz yazılmamış ürün başka yazıya konmaz (kendi yazısı gelince bağlanır).
                //    Eski yazıya sadece yeni eklenen ürün girer (panelde elle kaldırılan bağ geri gelmez). En çok 6 ürün; var olanlar yerinde kalır.
                $fresh = $since === null || $blog->updated_at?->timestamp > $since;
                $pick = array_keys(array_filter($scores, fn ($s, $id) => $s >= self::STRONG && ($fresh || $activities[$id]['new']), ARRAY_FILTER_USE_BOTH));
                $count = (int) ($linkCount[$blog->id]->n ?? 0);
                $pick = array_slice($pick, 0, max(0, self::BLOG_MAX - $count));
                if ($pick) {
                    $start = $count ? (int) $linkCount[$blog->id]->m + 1 : 0;
                    if (!$dry) {
                        DB::table('activity_blog')->insertOrIgnore(array_map(fn ($id, $i) => ['activity_id' => $id, 'blog_id' => $blog->id, 'sort_order' => $start + $i], $pick, array_keys($pick)));
                    }
                    $linkCount[$blog->id] = (object) ['n' => $count + count($pick), 'm' => $start + count($pick) - 1];
                    $blogAdds += count($pick);
                }
            });
        $this->info('Blog → aktivite: ' . $blogAdds . ' yeni bağ');
        // Günlük rapor son satırı gösterir
        $this->line(($dry ? 'Deneme — ' : '') . 'Yeni bağ: ' . count($newPlaceLinks) . ' ürün↔yer, ' . $blogAdds . ' blog↔ürün');

        if (!$dry) {
            Cache::forever(self::LAST_RUN, $startedAt->timestamp);
            Cache::forever('relations-fill:rules', self::RULES);
        }

        return self::SUCCESS;
    }

    /** küçük harf, aksansız, sadece harf/rakam ve tek boşluk */
    private function norm(string $text): string
    {
        $text = mb_strtolower(html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        $text = \Illuminate\Support\Str::ascii($text);

        return trim(preg_replace('/[^a-z0-9]+/', ' ', $text));
    }

    /** yer adının aranacak biçimleri: tam ad, parantezsiz / parantez içi, " and " ile ayrılan parçalar (5 harften kısa olanlar atılır) */
    private function variants(string $name): array
    {
        $parts = [$name];
        if (preg_match('/^(.*?)\((.*?)\)/', $name, $m)) {
            $parts[] = $m[1];
            $parts[] = $m[2];
        }
        foreach ($parts as $part) {
            foreach (preg_split('/\s+(?:and|&|–|-)\s+|,\s*/u', $part) as $piece) {
                $parts[] = $piece;
            }
        }
        $full = preg_replace('/^the /', '', $this->norm($name));

        // tam ad her zaman aranır; parçalardan genel kelimeler ("museum", "old town") atılır
        return collect($parts)->map(fn ($p) => preg_replace('/^the /', '', $this->norm($p)))
            ->flatMap(function ($p) {
                foreach (self::SUFFIXES as $suffix) {
                    if (str_ends_with($p, ' ' . $suffix)) {
                        return [$p, trim(mb_substr($p, 0, -mb_strlen($suffix)))];
                    }
                }

                return [$p];
            })
            ->filter(fn ($p) => mb_strlen($p) >= 5 && ($p === $full || !in_array($p, self::GENERIC, true)))->unique()->values()->all();
    }

    /** adın sonundaki genel eki atar ("ephesus ancient city" → "ephesus"); ek yoksa null */
    private function core(string $full): ?string
    {
        foreach (self::SUFFIXES as $suffix) {
            if (str_ends_with($full, ' ' . $suffix)) {
                return trim(mb_substr($full, 0, -mb_strlen($suffix)));
            }
        }

        return null;
    }

    private function mentions(string $paddedText, array $variants): bool
    {
        foreach ($variants as $variant) {
            if (str_contains($paddedText, ' ' . $variant . ' ')) {
                return true;
            }
        }

        return false;
    }

    /** başlığın ayırt edici kelimeleri */
    private function tokens(string $text): array
    {
        return array_values(array_unique(array_filter(explode(' ', $this->norm($text)), fn ($w) => mb_strlen($w) >= 4 && !in_array($w, self::STOP, true))));
    }
}
