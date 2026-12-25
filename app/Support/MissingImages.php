<?php

namespace App\Support;

use App\Models\Blog;
use App\Models\CityGuideSection;
use Illuminate\Support\Collection;

/**
 * Resmi eksik içerik: kapak resmi olmayan blog yazıları ve yazılmış ama kapak resmi olmayan şehir rehberi alanları.
 * Menüdeki kırmızı sayılar ve listelerdeki "Resim eksik" etiketleri buradan gelir.
 */
class MissingImages
{
    /**
     * Menüdeki sayılar her panel sayfasında gösterilir: her açılışta baştan saymak (binlerce kayıt) sayfaları
     * saniyelerce yavaşlatıyordu. Sayılar 60 sn saklanır; menü zaten dakikada bir kendiliğinden tazelenir.
     */
    private static function cached(string $key, \Closure $count): mixed
    {
        return \Illuminate\Support\Facades\Cache::remember('menu-count:' . $key, 60, $count);
    }

    public static function blogs(): int
    {
        return self::cached('blogs', fn () => Blog::whereNull('cover_path')->notRetired()->count());
    }

    /** Resmi olmayan mağaza ürünleri (sitede görünmezler) */
    public static function shopProducts(): int
    {
        return self::cached('shopProducts', fn () => \Illuminate\Support\Facades\Schema::hasTable('shop_products') ? \App\Models\ShopProduct::doesntHave('images')->count() : 0);
    }

    /** Resmi olmayan aktiviteler (sitede görünmezler) */
    public static function activities(): int
    {
        return self::cached('activities', fn () => \App\Models\Activity::doesntHave('images')->count());
    }

    /** Resmi olmayan "Aradığını bulamadın mı?" kartları (Aktiviteler › Partner bağlantıları) */
    public static function partnerLinks(): int
    {
        return self::cached('partnerLinks', fn () => \Illuminate\Support\Facades\Schema::hasTable('partner_links') ? \App\Models\PartnerLink::whereNull('image_path')->count() : 0);
    }

    /** Resmi olmayan otel kartları (Oteller: her şehirde Booking.com, Expedia, Hotels.com, Agoda) */
    public static function hotelCards(): int
    {
        return self::cached('hotelCards', fn () => array_sum(self::hotelCardsByCity()));
    }

    /**
     * @param  list<int>|null  $cityIds  verilmezse sitedeki bütün şehirler
     * @return array<int, int> şehir => eksik kart resmi (eksiği olmayan şehir yok)
     */
    public static function hotelCardsByCity(?array $cityIds = null): array
    {
        if (!\Illuminate\Support\Facades\Schema::hasTable('hotel_choices') || !HotelFirms::hasCards()) {
            return [];
        }
        $done = \App\Models\HotelChoice::whereIn('hotel_id', array_map(fn ($code) => \App\Models\HotelChoice::CARD_PREFIX . $code, array_keys(HotelFirms::CARDS)))
            ->whereNotNull('image')->selectRaw('city_id, COUNT(*) as total')->groupBy('city_id')->pluck('total', 'city_id');

        return collect($cityIds ?? \App\Models\City::visible()->pluck('id')->all())
            ->mapWithKeys(fn ($id) => [$id => count(HotelFirms::CARDS) - (int) ($done[$id] ?? 0)])->filter()->all();
    }

    /** Resmi olmayan yer sayfaları (Yerler) */
    public static function attractions(): int
    {
        return self::cached('attractions', fn () => \App\Models\Attraction::whereNull('image_path')->count());
    }

    /**
     * Sayfa hero'sunda kendi resmi olmayan şehirler (Aktiviteler / Şehirler sayfası), sayfa anahtarına göre.
     *
     * @return array<string, int>  ör. ['cities' => 1]
     */
    public static function cityBanners(): array
    {
        return self::cached('cityBanners', fn () => self::countCityBanners());
    }

    private static function countCityBanners(): array
    {
        $cache = [];
        foreach (array_keys(\App\Http\Controllers\PageHeroController::SPECS) as $key) {
            $rows = \App\Http\Controllers\PageHeroTextController::rowCities($key, idsOnly: true);
            if ($rows->isEmpty()) {
                continue;
            }
            $withImage = \App\Models\PageBanner::where('page_key', $key)->whereNotNull('city_id')->whereNotNull('image')->pluck('city_id')->all();
            // Oteller: genel resmi yokken Aktiviteler'in şehir resimleri görünür, onlar eksik sayılmaz
            $fallback = \App\Http\Controllers\PageHeroController::FALLBACK[$key] ?? null;
            if ($fallback && !\App\Models\PageBanner::where('page_key', $key)->whereNull('city_id')->whereNotNull('image')->exists()) {
                $withImage = [...$withImage, ...\App\Models\PageBanner::where('page_key', $fallback)->whereNotNull('city_id')->whereNotNull('image')->pluck('city_id')->all()];
            }
            if ($n = $rows->diff($withImage)->count()) {
                $cache[$key] = $n;
            }
        }

        return $cache;
    }

    /**
     * Yazılmış (başlık + metin dolu) ama kapak resmi olmayan alanlar.
     *
     * @return Collection<int, CityGuideSection>
     */
    /** Menüdeki sayı: kapak resmi eksik (yazılmış) rehber alanı adedi */
    public static function guideSectionCount(): int
    {
        return self::cached('guideSections', fn () => self::guideSections()->count());
    }

    public static function guideSections(): Collection
    {
        return CityGuideSection::whereNull('image_path')->get()->filter->isWritten()->values();
    }
}
