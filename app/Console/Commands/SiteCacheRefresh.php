<?php

namespace App\Console\Commands;

use App\Models\Language;
use App\Models\Visit;
use App\Support\SiteCache;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;

/**
 * Sitenin hazır sayfaları (ön yüz PageCache):
 *  1) Arka plan işlerinden bekleyen değişiklik varsa hazır sayfaları toplu eskitir (App\Support\SiteCache).
 *  2) Ana sayfaları (her dil) ve son 14 günün en çok ziyaret edilen sayfalarını açar: hazır değilse site o an hazırlar,
 *     böylece ziyaretçi 1-2 sn'lik hazırlanmamış sayfaya değil 0,3 sn'lik hazır sayfaya denk gelir.
 *     Hazır olan sayfa için istek ucuzdur (~0,3 sn). Ziyaret sayımına girmez (sayım sayfadaki betikle yapılır).
 *  3) Arama dizinini her dil için hazırlatır (ilk arama ~1 sn sürmesin).
 * Zamanlayıcı: 10 dk'da bir (routes/console.php).
 */
class SiteCacheRefresh extends Command
{
    protected $signature = 'site:cache-refresh {--top=120 : En çok ziyaret edilen kaç sayfa hazırlansın}';

    protected $description = 'Bekleyen site değişikliklerini yansıtır ve çok ziyaret edilen sayfaları önceden hazırlar';

    /** Sitede hazır tutulan sayfa türleri (ön yüz PageCache::ROUTES ile aynı aileler) */
    private const PAGE_TYPES = ['home', 'city', 'activity', 'blog', 'attraction'];

    public function handle(): int
    {
        $flushed = SiteCache::flushPending();

        $base = rtrim((string) config('site.url'), '/');
        $paths = Language::active()->pluck('code')->map(fn ($code) => '/' . $code)
            ->concat(
                Visit::query()
                    ->where('created_at', '>=', now()->subDays(14))
                    ->whereIn('page_type', self::PAGE_TYPES)
                    ->where('path', 'not like', '%?%')
                    ->selectRaw('path, count(*) as n')->groupBy('path')->orderByDesc('n')
                    ->limit((int) $this->option('top'))->pluck('path')
            )
            ->filter(fn ($path) => is_string($path) && str_starts_with($path, '/') && strlen($path) < 400)
            ->unique()->values();

        // Sayfalar TEK TEK açılır, aralarında kısa bekleme: paylaşımlı sunucu aynı anda birkaç ağır (hazır olmayan)
        // sayfada zorlanıyor (2026-12-24: 3 paralel istek siteyi 500 hatasına düşürdü)
        $client = fn () => Http::withHeaders(['User-Agent' => 'TripSpoilerCacheWarm/1.0']);
        $miss = 0;
        foreach ($paths as $path) {
            $response = rescue(fn () => $client()->timeout(30)->get($base . $path), null, false);
            if ($response && $response->header('X-Page-Cache') === 'miss') {
                $miss++;
                usleep(700_000); // yeni hazırlanan (ağır) sayfadan sonra sunucuya nefes
            }
        }

        // arama dizini her dil için bir kez hazırlanır (ön yüz App\Support\SearchIndex): ilk arayan beklemesin
        foreach (Language::active()->pluck('code') as $code) {
            rescue(fn () => $client()->accept('application/json')->timeout(60)->get($base . '/' . $code . '/search', ['q' => 'paris']), null, false);
            usleep(300_000);
        }

        $this->info(($flushed ? 'Bekleyen değişiklikler yansıtıldı. ' : '') . "{$paths->count()} sayfa kontrol edildi, {$miss} tanesi yeniden hazırlandı.");

        return self::SUCCESS;
    }
}
