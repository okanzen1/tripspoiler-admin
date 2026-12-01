<?php

namespace App\Support;

use App\Models\Activity;
use App\Models\Blog;
use App\Models\City;
use App\Models\Country;
use App\Services\Analytics;
use Illuminate\Support\Facades\Cache;

/**
 * Üst çubuktaki sayılar: yayındaki içerik (ülke, şehir, aktivite, blog) ve bugünün ziyaretçi / affiliate tıklaması.
 * Sayfa açılırken (components/admin/header-*.blade.php) ve sayfa açıkken düzenli aralıkla
 * (resources/js/header-stats.js → GET /ust-cubuk-sayilar, 15 sn'de bir) aynı yerden okunur.
 */
class HeaderStats
{
    /**
     * Sitede görünenler ön yüzün kuralıyla: resmi olmayan ürün, kapağı olmayan blog görünmez.
     *
     * @return array<string, array{0: int, 1: int}> [yayında, toplam]
     */
    public static function live(): array
    {
        return Cache::remember('admin-header-stats', now()->addMinute(), fn () => [
            'countries' => [Country::active()->count(), Country::count()],
            'cities' => [City::visible()->count(), City::count()],
            'activities' => [Activity::visible()->count(), Activity::count()],
            'blogs' => [Blog::active()->whereNotNull('cover_path')->where('cover_path', '!=', '')->count(), Blog::count()],
        ]);
    }

    /**
     * Şu an sitede (son 5 dk) + bugünün ziyaretçi ve tıklaması: Analitik sayfasındakiyle aynı hesap.
     *
     * @return array{active: int, visitors: int, clicks: int}
     */
    public static function today(): array
    {
        return Cache::remember('admin-header-today', now()->addSeconds(10), function () {
            $kpis = (new Analytics(1))->kpis();

            return ['active' => Analytics::activeNow(), 'visitors' => (int) $kpis['visitors']['value'], 'clicks' => (int) $kpis['clicks']['value']];
        });
    }

    /** JS için düz liste: anahtar → sayı */
    public static function all(): array
    {
        return array_map(fn ($pair) => $pair[0], self::live()) + self::today();
    }
}
