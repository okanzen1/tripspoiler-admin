<?php

namespace App\Support;

use App\Models\Setting;
use Illuminate\Database\Eloquent\Model;

/**
 * Sitenin sayfa önbelleği (ön yüz: App\Http\Middleware\PageCache): sitede görünen bir içerik panelde kaydedilince /
 * silinince Setting page_cache_version değişir, sitedeki bütün hazır sayfalar eskimiş sayılır ve yeniden hazırlanır.
 * Panel isteğinde (kullanıcı kaydetti) en sonda bir kez, hemen yazılır.
 * Arka plan işlerinde (toplu çeviri, tatil eşitleme, sosyal paylaşım…) hemen yazılmaz: "bekleyen değişiklik" işaretlenir,
 * site:cache-refresh (10 dk'da bir) toplu yazar ve çok ziyaret edilen sayfaları yeniden hazırlatır. Eskiden arka plan
 * işleri neredeyse her dakika bütün hazır sayfaları eskitiyordu; ziyaretçilerin çoğu hazırlanmamış (1-2 sn) sayfaya denk geliyordu.
 */
class SiteCache
{
    /** Sitede görünen içerik modelleri */
    public const MODELS = [
        \App\Models\Activity::class, \App\Models\ActivityImage::class, \App\Models\Announcement::class, \App\Models\Attraction::class,
        \App\Models\Blog::class, \App\Models\Campaign::class, \App\Models\City::class, \App\Models\CityGuide::class,
        \App\Models\CityGuideSection::class, \App\Models\CityGuideTopic::class, \App\Models\Country::class, \App\Models\Faq::class,
        \App\Models\Feature::class, \App\Models\HeroText::class, \App\Models\Language::class, \App\Models\Page::class,
        \App\Models\PageBanner::class, \App\Models\Partner::class, \App\Models\PartnerLink::class, \App\Models\Redirect::class,
        \App\Models\Review::class, \App\Models\SectionText::class, \App\Models\ShopCategory::class, \App\Models\ShopProduct::class,
        \App\Models\HotelChoice::class, \App\Models\ShopProductImage::class, \App\Models\ShopSeller::class, \App\Models\Step::class, \App\Models\Setting::class,
    ];

    /** Siteyi etkilemeyen, sık yazılan ayarlar (zamanlayıcı, Pinterest, Search Console…) */
    private const QUIET_SETTINGS = ['page_cache_version', 'pinterest_', 'gsc_', 'indexnow_', 'mailbox', 'scheduler', 'instagram_', 'tumblr_', 'ch_', 'media_disk_'];
    // instagram_: saatlik eşitleme çoğu zaman bir şey değiştirmez; site verisi değişince App\Services\Instagram kendisi eskitir (touch)

    private static bool $pending = false;

    private const PENDING_KEY = 'site_cache:pending';

    public static function register(): void
    {
        foreach (self::MODELS as $class) {
            $class::saved(fn (Model $model) => self::changed($model));
            $class::deleted(fn (Model $model) => self::changed($model));
        }
        app()->terminating(fn () => self::flush(force: true));
    }

    private static function changed(Model $model): void
    {
        if ($model instanceof \App\Models\Setting && self::quiet((string) $model->getKey())) {
            return;
        }
        // Otel seçimleri canlı listeden okunur (hazır sayfada yok); yalnızca kartların resmi hazır sayfanın içinde
        if ($model instanceof \App\Models\HotelChoice && !$model->isCard()) {
            return;
        }
        // Taslak blog / aktivite (önce de sonra da yayında değil): sitede hiçbir sayfa değişmez
        if (($model instanceof \App\Models\Blog || $model instanceof \App\Models\Activity)
            && $model->getAttribute('active') === false && !$model->wasChanged('active')) {
            return;
        }
        // Arka plan işi: hemen eskitme, site:cache-refresh toplu yazar (testte hemen yazılır)
        if (app()->runningInConsole() && !app()->runningUnitTests()) {
            rescue(fn () => \Illuminate\Support\Facades\Cache::put(self::PENDING_KEY, true, now()->addDay()), null, false);

            return;
        }
        self::$pending = true;
        if (app()->runningInConsole()) {
            self::flush(force: true);
        }
    }

    private static function flush(bool $force): void
    {
        if (!self::$pending) {
            return;
        }
        self::$pending = false;
        rescue(fn () => Setting::put('page_cache_version', (string) now()->getTimestampMs()), null, false);
    }

    /** Arka plan işlerinden bekleyen değişiklik varsa hazır sayfaları şimdi eskit; eskittiyse true */
    public static function flushPending(): bool
    {
        if (!rescue(fn () => \Illuminate\Support\Facades\Cache::pull(self::PENDING_KEY), false, false)) {
            return false;
        }
        self::touch();

        return true;
    }

    /** Sitedeki hazır sayfaları hemen eskit (sessiz ayarlardan biri siteyi gerçekten değiştirdiğinde) */
    public static function touch(): void
    {
        Setting::put('page_cache_version', (string) now()->getTimestampMs());
    }

    private static function quiet(string $key): bool
    {
        foreach (self::QUIET_SETTINGS as $prefix) {
            if (str_starts_with($key, $prefix)) {
                return true;
            }
        }

        return false;
    }
}
