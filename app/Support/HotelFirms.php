<?php

namespace App\Support;

use App\Models\City;
use App\Models\Partner;
use Illuminate\Support\Collection;

/**
 * Otel firmaları: "Otel" etiketli ve otel adresi yazılı partnerler (Yönetim › Partnerler), partner sırasıyla; sitede aynı
 * (tripspoiler: App\Support\TravelLinks). Şehir şehir bağlantı yok: adresteki {city} {country} yerine konur.
 * key: otel listesi anahtarı, şifreli (Crypt); hiçbir sayfada gösterilmez.
 */
class HotelFirms
{
    /** Stay22: şehir adıyla aranır (koordinat verilince tek bir otele düşüyor) */
    public const STAY22_URL = 'https://www.stay22.com/allez/roam?aid=tripspoiler&address={city},%20{country}&campaign={campaign}';

    /** Şehrin otel sayfasındaki kartlar (adresteki ad => görünen ad); sitede aynısı: TravelLinks::SITES */
    public const CARDS = ['booking' => 'Booking.com', 'expedia' => 'Expedia', 'hotelscom' => 'Hotels.com', 'agoda' => 'Agoda', 'airbnb' => 'Airbnb', 'vrbo' => 'Vrbo'];

    /** Kartlar sitede var mı: Stay22 adresinde (…/allez/…) otel sitesi seçilebilir, başka firmada tek ve resimsiz kart çıkar */
    public static function hasCards(): bool
    {
        return self::active()->contains(fn (array $firm) => preg_match('~^https://www\.stay22\.com/allez/[a-z0-9]+\?~i', $firm['url']) === 1);
    }

    /**
     * Tıklanan adres hangi otel sitesini açıyor: Stay22'de yoldaki ad (…/allez/booking?…) ya da adresin içindeki site
     * (booking.com). Adreste site yazmıyorsa (…/allez/roam: siteyi Stay22 seçer) null; tahmin edilmez.
     */
    public static function site(string $url): ?string
    {
        if (preg_match('~^https?://(?:www\.)?stay22\.com/allez/([a-z0-9]+)~i', $url, $path) === 1 && isset(self::CARDS[strtolower($path[1])])) {
            return self::CARDS[strtolower($path[1])];
        }
        // iç içe adres iki kez kodlanmış olabilir (link=https%253A%252F%252Fwww.booking.com…)
        if (preg_match('~(?<![a-z0-9-])(booking|expedia|hotels|agoda|airbnb|vrbo)\.com(?![a-z0-9.-])~i', rawurldecode(rawurldecode($url)), $host) === 1) {
            $code = strtolower($host[1]);

            return self::CARDS[$code === 'hotels' ? 'hotelscom' : $code];
        }

        return null;
    }

    /** @return Collection<string, array{code: string, name: string, url: string, key: ?string}> açık firmalar: kod => firma */
    public static function active(): Collection
    {
        return Partner::active()->selling('hotel')->where('hotel_url', 'like', 'https://%')->orderBy('sort_order')->orderBy('name')->get()
            ->mapWithKeys(fn (Partner $partner) => [$partner->slug => ['code' => $partner->slug, 'name' => $partner->name, 'url' => $partner->hotel_url, 'key' => $partner->hotel_key]]);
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
}
