<?php

namespace App\Console\Commands;

use App\Models\Language;
use App\Models\Visit;
use App\Support\SiteCache;
use Illuminate\Console\Command;
use Illuminate\Http\Client\Pool;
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

        $miss = 0;
        foreach ($paths->chunk(3) as $chunk) {
            $responses = Http::pool(fn (Pool $pool) => $chunk->map(fn ($path) => $pool
                ->withHeaders(['User-Agent' => 'TripSpoilerCacheWarm/1.0'])
                ->timeout(30)->get($base . $path))->all());
            foreach ($responses as $response) {
                if ($response instanceof \Illuminate\Http\Client\Response && $response->header('X-Page-Cache') === 'miss') {
                    $miss++;
                }
            }
        }

        // arama dizini her dil için bir kez hazırlanır (ön yüz App\Support\SearchIndex): ilk arayan beklemesin
        $codes = Language::active()->pluck('code');
        foreach ($codes->chunk(3) as $chunk) {
            Http::pool(fn (Pool $pool) => $chunk->map(fn ($code) => $pool
                ->withHeaders(['User-Agent' => 'TripSpoilerCacheWarm/1.0', 'Accept' => 'application/json'])
                ->timeout(60)->get($base . '/' . $code . '/search', ['q' => 'paris']))->all());
        }

        $this->info(($flushed ? 'Bekleyen değişiklikler yansıtıldı. ' : '') . "{$paths->count()} sayfa kontrol edildi, {$miss} tanesi yeniden hazırlandı.");

        return self::SUCCESS;
    }
}
