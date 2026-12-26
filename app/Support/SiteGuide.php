<?php

namespace App\Support;

use App\Models\SectionText;
use App\Models\Setting;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Site kılavuzu: sitede bilgisayarda sağda duran yuvarlak düğmeler (site: partials/side-dock, App\Support\SideDock).
 * Setting "side_dock" (JSON): {"active": bool, "order": [anahtar…], "off": [anahtar…], "custom": {"c-…": {link, icon, color}}}.
 * Ayar yoksa site bugünkü gibi hepsini gösterir. Eklenen düğmenin adı section_texts'te ("dock_c-…"): bilinen çeviri düzeni.
 */
class SiteGuide
{
    public const SETTING = 'side_dock';

    public const MAX_CUSTOM = 10;

    /** Hazır düğmeler, varsayılan sırayla: anahtar => [ad, açıklama, ikon (FeatureIcons), renk] */
    public const BUILT_IN = [
        'campaigns' => ['Kampanyalar', 'Yalnızca yayında kampanya varken görünür.', 'gift', 'amber'],
        'home' => ['Anasayfa', 'Anasayfayı açar.', 'landmark', 'red'],
        'cities' => ['Şehirler', 'Şehir rehberlerini açar.', 'map-pin', 'indigo'],
        'blog' => ['Blog', 'Blog yazılarını açar.', 'book', 'violet'],
        'plan' => ['Gezini planla', '“Plan your trip” sayfasını açar.', 'sparkles', 'pink'],
        'weather' => ['Hava durumu', 'Hava durumu sayfasını açar.', 'sun', 'amber'],
        'time' => ['Yerel saat', 'Yerel saat sayfasını açar.', 'clock', 'sky'],
        'rates' => ['Döviz kurları', 'Döviz kurları sayfasını açar.', 'wallet', 'emerald'],
        'contact' => ['İletişim', 'İletişim sayfasını açar.', 'message', 'blue'],
        'language' => ['Dil seçimi', 'Tıklayınca dil listesi açılır.', 'globe', 'red'],
        'hotels' => ['Oteller', 'Yalnızca Oteller sitede açıkken görünür.', 'bed', 'blue'],
        'activities' => ['Aktiviteler', 'Büyük kırmızı düğme.', 'compass', 'red'],
    ];

    /** Seçilebilen renkler (site: SideDock::COLORS ile aynı anahtarlar): [ad, ikon rengi, dolu zemin] */
    public const COLORS = [
        'red' => ['Kırmızı', 'text-[#C62E2E]', 'bg-[#C62E2E]'],
        'indigo' => ['Çivit', 'text-indigo-600', 'bg-indigo-600'],
        'blue' => ['Lacivert', 'text-blue-800', 'bg-blue-800'],
        'violet' => ['Mor', 'text-violet-600', 'bg-violet-600'],
        'amber' => ['Turuncu', 'text-amber-500', 'bg-amber-500'],
        'sky' => ['Mavi', 'text-sky-600', 'bg-sky-600'],
        'emerald' => ['Yeşil', 'text-emerald-600', 'bg-emerald-600'],
        'pink' => ['Pembe', 'text-pink-600', 'bg-pink-600'],
    ];

    /** @return array{active: bool, order: list<string>, off: list<string>, custom: array<string, array{link: string, icon: string, color: string}>} */
    public static function config(): array
    {
        return self::parse(Setting::get(self::SETTING));
    }

    private static function parse(?string $value): array
    {
        $data = json_decode((string) $value, true);
        $data = is_array($data) ? $data : [];
        $custom = array_filter(is_array($data['custom'] ?? null) ? $data['custom'] : [], fn ($item, $key) => is_array($item) && self::isCustom((string) $key), ARRAY_FILTER_USE_BOTH);
        $known = [...array_keys(self::BUILT_IN), ...array_keys($custom)];
        $list = fn (string $name) => array_values(array_unique(array_intersect(array_filter(is_array($data[$name] ?? null) ? $data[$name] : [], 'is_string'), $known)));

        return ['active' => ($data['active'] ?? true) !== false, 'order' => self::complete($list('order'), $known), 'off' => $list('off'), 'custom' => $custom];
    }

    /** Sırada olmayanlar varsayılan komşusunun arkasına (sonradan eklenen hazır düğme de yerini bulsun) */
    private static function complete(array $order, array $known): array
    {
        foreach ($known as $i => $key) {
            if (!in_array($key, $order, true)) {
                $previous = $i > 0 ? array_search($known[$i - 1], $order, true) : false;
                array_splice($order, $previous === false ? 0 : $previous + 1, 0, [$key]);
            }
        }

        return $order;
    }

    /** Oku-değiştir-yaz tek işlemde: art arda basılan anahtarlar birbirini ezmesin */
    private static function change(callable $change): array
    {
        return DB::transaction(function () use ($change) {
            $config = self::parse(Setting::whereKey(self::SETTING)->lockForUpdate()->first()?->value);
            $config = $change($config);
            $config['off'] = array_values($config['off']);
            Setting::put(self::SETTING, json_encode([...$config, 'custom' => (object) $config['custom']], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

            return $config;
        });
    }

    public static function toggleAll(): bool
    {
        return self::change(fn (array $c) => [...$c, 'active' => !$c['active']])['active'];
    }

    public static function toggle(string $key): bool
    {
        $config = self::change(fn (array $c) => [...$c, 'off' => in_array($key, $c['off'], true) ? array_diff($c['off'], [$key]) : [...$c['off'], $key]]);

        return !in_array($key, $config['off'], true);
    }

    /** @param  list<string>  $order */
    public static function reorder(array $order): void
    {
        self::change(function (array $c) use ($order) {
            $known = $c['order'];
            $order = array_values(array_unique(array_intersect($order, $known)));

            return [...$c, 'order' => [...$order, ...array_diff($known, $order)]];
        });
    }

    /** Yeni düğme (anahtar verilmezse) ya da var olanın güncellenmesi; anahtarı döner */
    public static function save(?string $key, string $name, string $link, string $icon, string $color, bool $active): string
    {
        $new = $key === null;
        $key ??= 'c-' . Str::lower(Str::random(8));
        $text = self::text($key);
        $text->setTranslation('title', 'en', $name)->save();
        self::change(fn (array $c) => [
            ...$c,
            'order' => $new ? [...$c['order'], $key] : $c['order'],
            'off' => $active ? array_diff($c['off'], [$key]) : array_unique([...$c['off'], $key]),
            'custom' => [...$c['custom'], $key => ['link' => $link, 'icon' => $icon, 'color' => $color]],
        ]);

        return $key;
    }

    public static function delete(string $key): void
    {
        self::change(fn (array $c) => [
            ...$c,
            'order' => array_values(array_diff($c['order'], [$key])),
            'off' => array_diff($c['off'], [$key]),
            'custom' => array_diff_key($c['custom'], [$key => true]),
        ]);
        SectionText::where('key', 'dock_' . $key)->first()?->delete();
    }

    public static function isCustom(string $key): bool
    {
        return preg_match('/^c-[a-z0-9]{4,20}$/', $key) === 1;
    }

    /** Düğmenin adı (çok dilli kayıt) */
    public static function text(string $key): SectionText
    {
        return SectionText::for('dock_' . $key);
    }

    /** Kendi sitemizin tam adresi yapıştırıldıysa site içi adrese çevrilir (dil öneki de atılır): her dilde o dilin sayfası açılsın */
    public static function normalizeLink(string $link): string
    {
        $link = trim($link);
        $parts = parse_url($link) ?: [];
        $host = fn (?string $value) => preg_replace('/^www\./', '', strtolower((string) $value));
        if (isset($parts['host'])) {
            if ($host($parts['host']) !== $host(parse_url((string) config('site.url'), PHP_URL_HOST))) {
                return $link;
            }
            $link = ($parts['path'] ?? '/') . (isset($parts['query']) ? '?' . $parts['query'] : '') . (isset($parts['fragment']) ? '#' . $parts['fragment'] : '');
        }
        $codes = \App\Models\Language::pluck('code')->push('en')->unique()->map(fn ($code) => preg_quote($code, '~'))->implode('|');

        return preg_replace("~^/(?:{$codes})(?=[/?#]|$)/?~", '/', $link);
    }

    /** Site içi yol (/blog) ya da http(s) adresi; "//site.com", "javascript:" ve boşluklu adres geçmez */
    public static function validLink(string $link): bool
    {
        if (preg_match('/[\s\x00-\x1f\x7f\\\\]/', $link) === 1) {
            return false;
        }

        return preg_match('~^/(?!/)~', $link) === 1
            || (preg_match('~^https?://[^/?#]~i', $link) === 1 && filter_var($link, FILTER_VALIDATE_URL) !== false);
    }
}
