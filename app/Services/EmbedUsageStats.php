<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Analitik › Gömülü araçlar: araçlarımızı (tatil listesi, yerel saat, mesafe… /embed/*) sayfasına koyan siteler.
 * Veri sitede toplanır (tripspoiler: App\Support\EmbedUsage → tampon dosya → embeds:aggregate, 10 dakikada bir),
 * tablolar: embed_usage_daily (günlük toplam), embed_sites (site başına ilk/son görülme ve kaynak bağlantısı kontrolü).
 * Kişisel veri yok: IP, tarayıcı, çerez tutulmaz; yalnızca gömüldüğü sayfanın adresi.
 */
class EmbedUsageStats
{
    public const KEEP_DAYS = 400;

    /** Yeni site uyarısı panel ana sayfasında bu kadar gün görünür */
    public const NEW_DAYS = 7;

    /** Araç türlerinin Türkçe adı (bilinmeyen tür adıyla görünür: sitede yeni tür eklenince de sayılır) */
    public const WIDGETS = [
        'holidays' => 'Tatil listesi',
        'time' => 'Yerel saat',
        'distance' => 'Mesafe',
        'guide' => 'Rehber kartı',
        'guides' => 'Şehir rehberleri',
        'city-guides' => 'Şehir rehberleri',
        'things-to-do' => 'Yapılacaklar',
        'todo' => 'Yapılacaklar',
    ];

    public static function ready(): bool
    {
        return once(fn () => Schema::hasTable('embed_usage_daily') && Schema::hasTable('embed_sites'));
    }

    public static function widgetName(string $widget): string
    {
        return __(self::WIDGETS[$widget] ?? ucfirst(str_replace(['-', '_'], ' ', $widget)));
    }

    private static function today(): CarbonImmutable
    {
        return CarbonImmutable::now(Analytics::TIMEZONE)->startOfDay();
    }

    /** Görüntüleme 7 / 30 gün için tarih sınırları */
    private static function bounds(): array
    {
        $today = self::today();

        return [$today->subDays(6)->toDateString(), $today->subDays(29)->toDateString()];
    }

    /** Üstteki kartlar */
    public static function totals(): array
    {
        [$d7, $d30] = self::bounds();
        $row = DB::table('embed_usage_daily')->where('date', '>=', $d30)
            ->selectRaw('SUM(CASE WHEN date >= ? THEN views ELSE 0 END) as v7, SUM(views) as v30, SUM(bot_views) as bots, COUNT(DISTINCT host) as hosts', [$d7])
            ->first();

        return [
            'sites' => DB::table('embed_sites')->count(),
            'active' => (int) ($row->hosts ?? 0),
            'views7' => (int) ($row->v7 ?? 0),
            'views30' => (int) ($row->v30 ?? 0),
            'bots30' => (int) ($row->bots ?? 0),
        ];
    }

    /** Site listesi: sayfa sayısı, araçlar, 7/30 gün görüntüleme, ilk/son görülme, kaynak bağlantısı kontrolü */
    public static function sites(int $limit = 300): Collection
    {
        [$d7, $d30] = self::bounds();
        $usage = DB::table('embed_usage_daily')
            ->selectRaw('host, COUNT(DISTINCT path) as pages, SUM(CASE WHEN date >= ? THEN views ELSE 0 END) as v7, SUM(CASE WHEN date >= ? THEN views ELSE 0 END) as v30, SUM(views) as total, SUM(bot_views) as bots', [$d7, $d30])
            ->groupBy('host')->get()->keyBy('host');
        $widgets = DB::table('embed_usage_daily')->select('host', 'widget')->distinct()->get()->groupBy('host')
            ->map(fn ($rows) => $rows->pluck('widget')->unique()->values());

        return DB::table('embed_sites')->orderByDesc('last_seen_at')->limit($limit)->get()
            ->map(function ($site) use ($usage, $widgets) {
                $u = $usage->get($site->host);
                $site->pages = (int) ($u->pages ?? 0);
                $site->views7 = (int) ($u->v7 ?? 0);
                $site->views30 = (int) ($u->v30 ?? 0);
                $site->total = (int) ($u->total ?? 0);
                $site->bots = (int) ($u->bots ?? 0);
                $site->widgets = $widgets->get($site->host, collect());
                $site->first_seen_at = Carbon::parse($site->first_seen_at);
                $site->last_seen_at = Carbon::parse($site->last_seen_at);
                $site->link_checked_at = $site->link_checked_at ? Carbon::parse($site->link_checked_at) : null;

                return $site;
            })
            ->sortByDesc(fn ($s) => [$s->views30, $s->last_seen_at->getTimestamp()])->values();
    }

    /** Sayfa listesi: (site, sayfa) başına araçlar (anahtarıyla), 7/30 gün görüntüleme, ilk/son görülme */
    public static function pages(?string $host = null, int $limit = 300): Collection
    {
        [$d7, $d30] = self::bounds();

        return DB::table('embed_usage_daily')
            ->when($host, fn ($q) => $q->where('host', $host))
            ->selectRaw('host, path, widget, widget_key, SUM(CASE WHEN date >= ? THEN views ELSE 0 END) as v7, SUM(CASE WHEN date >= ? THEN views ELSE 0 END) as v30, SUM(views) as total, MIN(first_seen_at) as first_at, MAX(last_seen_at) as last_at', [$d7, $d30])
            ->groupBy('host', 'path', 'widget', 'widget_key')
            ->orderByDesc('v30')->orderByDesc('last_at')->limit(3000)->get()
            ->groupBy(fn ($r) => $r->host . $r->path)
            ->map(fn (Collection $rows) => (object) [
                'host' => $rows->first()->host,
                'path' => $rows->first()->path,
                'widgets' => $rows->map(fn ($r) => (object) ['widget' => $r->widget, 'key' => $r->widget_key, 'views30' => (int) $r->v30])->values(),
                'views7' => (int) $rows->sum('v7'),
                'views30' => (int) $rows->sum('v30'),
                'total' => (int) $rows->sum('total'),
                'first_seen_at' => Carbon::parse($rows->min('first_at')),
                'last_seen_at' => Carbon::parse($rows->max('last_at')),
            ])
            ->sortByDesc(fn ($p) => [$p->views30, $p->last_seen_at->getTimestamp()])->take($limit)->values();
    }

    /** Bu tarihten sonra ilk kez görülen siteler (yeni site uyarısı) */
    public static function newSites(\DateTimeInterface $since, ?\DateTimeInterface $until = null): Collection
    {
        if (!self::ready()) {
            return collect();
        }

        return DB::table('embed_sites')->where('first_seen_at', '>=', Carbon::instance($since)->format('Y-m-d H:i:s'))
            ->when($until, fn ($q) => $q->where('first_seen_at', '<=', Carbon::instance($until)->format('Y-m-d H:i:s')))
            ->orderByDesc('first_seen_at')->limit(20)->get(['host', 'first_seen_at']);
    }

    /** Günlük rapor: o gün ilk kez görülen siteler ve görüntüleme */
    public static function day(Carbon $day): array
    {
        if (!self::ready()) {
            return ['ready' => false, 'new' => collect(), 'views' => 0, 'sites' => 0];
        }
        $row = DB::table('embed_usage_daily')->where('date', $day->toDateString())->selectRaw('SUM(views) as views, COUNT(DISTINCT host) as hosts')->first();

        return [
            'ready' => true,
            'new' => self::newSites($day->copy()->startOfDay(), $day->copy()->endOfDay()),
            'views' => (int) ($row->views ?? 0),
            'sites' => (int) ($row->hosts ?? 0),
        ];
    }

    /** Kaynak bağlantısı kontrolünde açılacak sayfa: son 30 günde en çok görüntülenen ("/" dışındakiler önce) */
    public static function checkPath(string $host): string
    {
        [, $d30] = self::bounds();
        $paths = DB::table('embed_usage_daily')->where('host', $host)
            ->selectRaw('path, SUM(CASE WHEN date >= ? THEN views ELSE 0 END) as v30, SUM(views) as total', [$d30])
            ->groupBy('path')->orderByDesc('v30')->orderByDesc('total')->limit(20)->pluck('path');

        return $paths->first(fn ($p) => $p !== '/') ?? $paths->first() ?? '/';
    }
}
