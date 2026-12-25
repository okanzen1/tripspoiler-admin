<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Analitik › Robotlar: Googlebot, Bingbot, GPTBot, facebookexternalhit, AhrefsBot… hangi sayfaları ne sıklıkla okuyor.
 * Site yazar (tampon dosya → bots:aggregate, 10 dakikada bir): bot_hits (gün + bot + adres), bot_hits_hourly (saat + bot).
 * Bu sayılar trafiğe EKLENMEZ: ziyaretçi, görüntüleme, tıklama oranı yalnızca insanlardan (visits) gelir.
 */
class BotTrafficStats
{
    /** Tür → [ad, açıklama, renk (çubuk), rozet] */
    public const FAMILIES = [
        'search' => ['Arama motorları', 'Googlebot, Bingbot, Yandex, Applebot…', 'bg-sky-500', 'bg-sky-50 text-sky-800 ring-sky-200'],
        'ai' => ['Yapay zekâ', 'GPTBot, ClaudeBot, PerplexityBot, ChatGPT-User…', 'bg-fuchsia-500', 'bg-fuchsia-50 text-fuchsia-800 ring-fuchsia-200'],
        'social' => ['Sosyal medya', 'Facebook, WhatsApp, Pinterest, Telegram… bağlantı önizlemesi', 'bg-rose-500', 'bg-rose-50 text-rose-800 ring-rose-200'],
        'seo' => ['SEO araçları', 'Ahrefs, Semrush, Majestic, Moz…', 'bg-amber-500', 'bg-amber-50 text-amber-800 ring-amber-200'],
        'other' => ['Diğer', 'Adı bilinmeyen robotlar', 'bg-slate-400', 'bg-slate-100 text-slate-700 ring-slate-200'],
    ];

    public const RANGES = [1 => 'Bugün', 7 => 'Son 7 gün', 30 => 'Son 30 gün'];

    /** Günlük kayıtlar bu kadar gün saklanır (routes/console.php her gece siler) */
    public const KEEP_DAYS = 180;

    /** Saatlik kayıtlar (grafik) */
    public const HOURLY_KEEP_DAYS = 30;

    /** Zaman çizelgesi: son kaç saat */
    public const TIMELINE_HOURS = 48;

    public readonly CarbonImmutable $start;

    public readonly CarbonImmutable $end;

    public function __construct(public readonly int $days = 7)
    {
        $this->end = CarbonImmutable::now(Analytics::TIMEZONE)->endOfDay();
        $this->start = $this->end->subDays($days - 1)->startOfDay();
    }

    /** Tablolar var mı (panelde migrate yapılınca gelir) */
    public static function ready(): bool
    {
        return once(fn () => Schema::hasTable('bot_hits') && Schema::hasTable('bot_hits_hourly'));
    }

    public static function family(string $family): array
    {
        return self::FAMILIES[$family] ?? self::FAMILIES['other'];
    }

    private function hits()
    {
        return DB::table('bot_hits')->whereBetween('date', [$this->start->toDateString(), $this->end->toDateString()]);
    }

    /**
     * Kartlar: bugün / 7 gün / 30 gün, tür başına istek.
     *
     * @return array<int, array<string, int>> [gün sayısı => [tür => istek, 'total' => toplam]]
     */
    public static function familyTotals(): array
    {
        $today = CarbonImmutable::now(Analytics::TIMEZONE);
        $rows = self::ready()
            ? DB::table('bot_hits')->where('date', '>=', $today->subDays(29)->toDateString())
                ->selectRaw('date, family, SUM(hits) as hits')->groupBy('date', 'family')->get()
            : collect();

        $out = [];
        foreach (array_keys(self::RANGES) as $days) {
            $from = $today->subDays($days - 1)->toDateString();
            $sums = array_fill_keys(array_keys(self::FAMILIES), 0);
            foreach ($rows as $row) {
                if ((string) $row->date >= $from) {
                    $sums[array_key_exists($row->family, $sums) ? $row->family : 'other'] += (int) $row->hits;
                }
            }
            $out[$days] = $sums + ['total' => array_sum($sums)];
        }

        return $out;
    }

    /** Bot başına: istek, farklı sayfa, son görülme, doğrulanma, 4xx / 5xx, ortalama cevap süresi; en çok isteyen önce */
    public function bots(): Collection
    {
        if (!self::ready()) {
            return collect();
        }

        return $this->hits()
            ->selectRaw('bot, MAX(family) as family, SUM(hits) as hits, COUNT(DISTINCT path) as pages, MAX(last_at) as last_at,
                SUM(verified) as verified, SUM(fake) as fake, SUM(s4xx) as s4xx, SUM(s5xx) as s5xx, SUM(ms_sum) as ms_sum, SUM(cache_hits) as cache_hits')
            ->groupBy('bot')->orderByDesc('hits')->get()
            ->map(function ($r) {
                $hits = (int) $r->hits;
                $checked = (int) $r->verified + (int) $r->fake;

                return (object) [
                    'bot' => $r->bot, 'family' => $r->family, 'hits' => $hits, 'pages' => (int) $r->pages,
                    'last_at' => $r->last_at ? CarbonImmutable::parse($r->last_at) : null,
                    'verified' => (int) $r->verified, 'fake' => (int) $r->fake,
                    // Yalnızca DNS'ten bakılabilen botlarda (Googlebot, Bingbot…): bakılanların yüzde kaçı gerçek
                    'verified_pct' => $checked > 0 ? (int) round((int) $r->verified / $checked * 100) : null,
                    's4xx' => (int) $r->s4xx, 's5xx' => (int) $r->s5xx,
                    'avg_ms' => $hits > 0 ? (int) round((int) $r->ms_sum / $hits) : 0,
                    'cache_pct' => $hits > 0 ? (int) round((int) $r->cache_hits / $hits * 100) : 0,
                ];
            });
    }

    /** En çok okunan sayfalar: istek, hangi botlar, hata, son görülme */
    public function topPages(int $limit = 25): Collection
    {
        if (!self::ready()) {
            return collect();
        }
        $top = $this->hits()->selectRaw('path, SUM(hits) as hits, SUM(s4xx) + SUM(s5xx) as errors, MAX(last_at) as last_at')
            ->groupBy('path')->orderByDesc('hits')->limit($limit)->get();
        if ($top->isEmpty()) {
            return collect();
        }
        $bots = $this->hits()->whereIn('path', $top->pluck('path'))->selectRaw('path, bot, SUM(hits) as hits')
            ->groupBy('path', 'bot')->get()->groupBy('path');

        return $top->map(fn ($r) => (object) [
            'path' => $r->path, 'hits' => (int) $r->hits, 'errors' => (int) $r->errors,
            'last_at' => $r->last_at ? CarbonImmutable::parse($r->last_at) : null,
            'bots' => collect($bots->get($r->path, []))->sortByDesc('hits')->values()
                ->map(fn ($b) => (object) ['bot' => $b->bot, 'hits' => (int) $b->hits]),
        ]);
    }

    /** Son TIMELINE_HOURS saat, saat saat tür başına istek (grafik) */
    public static function timeline(int $hours = self::TIMELINE_HOURS): Collection
    {
        $last = CarbonImmutable::now(Analytics::TIMEZONE)->startOfHour();
        $first = $last->subHours($hours - 1);
        $rows = self::ready()
            ? DB::table('bot_hits_hourly')->where('hour', '>=', $first->format('Y-m-d H:i:s'))
                ->selectRaw('hour, family, SUM(hits) as hits')->groupBy('hour', 'family')->get()
                ->groupBy(fn ($r) => substr((string) $r->hour, 0, 13))
            : collect();

        return collect(range(0, $hours - 1))->map(function ($i) use ($first, $rows) {
            $hour = $first->addHours($i);
            $families = array_fill_keys(array_keys(self::FAMILIES), 0);
            foreach ($rows->get($hour->format('Y-m-d H'), []) as $row) {
                $families[array_key_exists($row->family, $families) ? $row->family : 'other'] += (int) $row->hits;
            }

            return (object) ['hour' => $hour, 'families' => $families, 'total' => array_sum($families)];
        });
    }

    /**
     * Günlük rapor satırı: o gün Googlebot isteği (doğrulanan), en çok okuyan yapay zekâ botu, toplam robot isteği.
     *
     * @return array{total: int, google: int, google_verified: int, google_fake: int, top_ai: ?string, top_ai_hits: int}
     */
    public static function day(\DateTimeInterface $day): array
    {
        $out = ['total' => 0, 'google' => 0, 'google_verified' => 0, 'google_fake' => 0, 'top_ai' => null, 'top_ai_hits' => 0];
        if (!self::ready()) {
            return $out;
        }
        $date = CarbonImmutable::instance($day)->toDateString();
        $bots = DB::table('bot_hits')->where('date', $date)
            ->selectRaw('bot, MAX(family) as family, SUM(hits) as hits, SUM(verified) as verified, SUM(fake) as fake')
            ->groupBy('bot')->get();
        foreach ($bots as $b) {
            $out['total'] += (int) $b->hits;
            if (str_starts_with($b->bot, 'Googlebot')) {
                $out['google'] += (int) $b->hits;
                $out['google_verified'] += (int) $b->verified;
                $out['google_fake'] += (int) $b->fake;
            }
        }
        $ai = $bots->where('family', 'ai')->sortByDesc(fn ($b) => (int) $b->hits)->first();
        if ($ai) {
            $out['top_ai'] = $ai->bot;
            $out['top_ai_hits'] = (int) $ai->hits;
        }

        return $out;
    }
}
