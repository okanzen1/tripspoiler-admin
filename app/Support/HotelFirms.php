<?php

namespace App\Support;

use App\Models\City;
use App\Models\Setting;
use Illuminate\Support\Collection;

/**
 * Otel firmaları (Yönetim › Otel firmaları): travel_hotel_firms ayarında JSON liste, sitede aynı sırayla okunur
 * (tripspoiler: App\Support\TravelLinks). Şehir şehir bağlantı yok: url kalıbındaki {city} {country} yerine konur.
 * key: firmanın otel listesi anahtarı, şifreli (Crypt); hiçbir sayfada gösterilmez.
 */
class HotelFirms
{
    public const SETTING = 'travel_hotel_firms';

    /** Stay22: şehir adıyla aranır (koordinat verilince tek bir otele düşüyor) */
    public const STAY22_URL = 'https://www.stay22.com/allez/roam?aid=tripspoiler&address={city},%20{country}&campaign={campaign}';

    /** @return Collection<string, array{code: string, name: string, url: string, key: ?string, active: bool}> kod => firma */
    public static function all(): Collection
    {
        return collect(json_decode((string) Setting::get(self::SETTING), true) ?: [])->keyBy('code');
    }

    public static function find(string $code): array
    {
        return self::all()->get($code) ?? abort(404);
    }

    public static function save(array $firm): void
    {
        self::store(self::all()->put($firm['code'], $firm));
    }

    public static function delete(string $code): void
    {
        self::store(self::all()->forget($code));
    }

    /** Sitedeki TravelLinks::url ile aynı (İngilizce sayfa) */
    public static function link(array $firm, City $city): string
    {
        return strtr($firm['url'], array_map(fn ($value) => rawurlencode((string) $value), [
            '{city}' => $city->name,
            '{country}' => $city->country?->name,
            '{campaign}' => str_replace('-', '_', $city->slug) . '_en',
            '{lang}' => 'en',
        ]));
    }

    /** Şehrin sitedeki oteller sayfası (İngilizce) */
    public static function siteUrl(City $city): string
    {
        return rtrim((string) config('site.url'), '/') . '/en/hotels/city/' . $city->slug;
    }

    /**
     * İşlem kaydı için okunur değişiklikler: ad, adres, aç/kapa ve anahtar. Anahtarın kendisi (şifreli hali de) yazılmaz,
     * yalnızca eklendiği, değiştiği ya da silindiği.
     *
     * @return array<string, array{0: ?string, 1: ?string}> "alan (firma)" => [eski, yeni]
     */
    public static function changes(?string $before, ?string $after): array
    {
        $read = fn (?string $json) => collect(json_decode((string) $json, true) ?: [])->keyBy('code');
        [$old, $new] = [$read($before), $read($after)];
        $changes = [];
        foreach ($old->keys()->merge($new->keys())->unique() as $code) {
            [$a, $b] = [$old->get($code), $new->get($code)];
            $label = $b['name'] ?? $a['name'] ?? $code;
            $state = fn (?array $firm) => $firm === null ? null : (($firm['active'] ?? false) ? __('açık') : __('kapalı'));
            $pairs = [
                'hotel_firm_name' => [$a['name'] ?? null, $b['name'] ?? null],
                'hotel_firm_url' => [$a['url'] ?? null, $b['url'] ?? null],
                'hotel_firm_active' => [$state($a), $state($b)],
            ];
            [$had, $has] = [$a['key'] ?? null, $b['key'] ?? null];
            if ($had !== $has) {
                $pairs['hotel_firm_key'] = [null, match (true) {
                    blank($had) => __('anahtar eklendi'),
                    blank($has) => __('anahtar silindi'),
                    default => __('anahtar değişti'),
                }];
            }
            foreach ($pairs as $field => [$from, $to]) {
                if ($from !== $to) {
                    $changes["{$field} ({$label})"] = [$from, $to];
                }
            }
        }

        return $changes;
    }

    private static function store(Collection $firms): void
    {
        Setting::put(self::SETTING, $firms->values()->toJson(JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }
}
