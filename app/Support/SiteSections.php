<?php

namespace App\Support;

use App\Models\Setting;

/**
 * Anasayfa bölümlerinin aç/kapa durumu (Setting "sections_disabled" = "reviews,social"). Kapalı bölüm sitenin
 * hiçbir sayfasında görünmez. Site de aynı anahtarı okur (tripspoiler/app/Support/SiteSections.php).
 */
class SiteSections
{
    public const KEYS = ['steps', 'blog', 'features', 'announcements', 'intro', 'social', 'reviews', 'city_entry', 'partners', 'home_popular', 'home_hotels', 'home_faq', 'rates', 'weather', 'time', 'xmas'];

    /** Sadece anasayfayı etkileyenler (diğer sayfalardaki SSS / popüler aktiviteler yerinde kalır) */
    public const HOME_ONLY = ['home_popular', 'home_hotels', 'home_faq'];

    /**
     * Bölüm kartlarının kaydedilmiş sırası. Sıra kaydedildikten sonra gelen "Şehir şehir oteller" listede yoksa
     * popüler aktivitelerin hemen arkasında durur (site: HomeSections aynı yere koyar).
     */
    public static function cardOrder(): string
    {
        $order = array_values(array_filter(explode(',', (string) Setting::get('site_settings_order'))));
        $popular = array_search('popular', $order, true);
        if ($popular !== false && !in_array('hotels', $order, true)) {
            array_splice($order, $popular + 1, 0, ['hotels']);
        }

        return implode(',', $order);
    }

    /** @return list<string> */
    public static function disabled(): array
    {
        return array_values(array_intersect(self::KEYS, explode(',', (string) Setting::get('sections_disabled'))));
    }

    public static function enabled(string $key): bool
    {
        return !in_array($key, self::disabled(), true);
    }

    public static function toggle(string $key): bool
    {
        $disabled = self::disabled();
        $enabled = in_array($key, $disabled, true);
        $disabled = $enabled ? array_diff($disabled, [$key]) : [...$disabled, $key];
        Setting::put('sections_disabled', $disabled ? implode(',', array_unique($disabled)) : null);

        return $enabled;
    }
}
