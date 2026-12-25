<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Bir otel için bizim seçimimiz: gizli mi, öne alındı mı, kendi resmimiz. hotel_id ortağın (Stay22) otel numarasıdır;
 * otelin adı, resmi, puanı, bağlantısı şartları gereği hiçbir yere yazılmaz, her açılışta canlı sorulur (App\Support\Stays).
 * hotel_id "kart-booking" gibiyse otel değil, şehrin Booking.com / Expedia… kartıdır (HotelFirms::CARDS): yalnızca resmi kullanılır.
 * Şehri boş kart satırı = genel resim: şehrin kendi resmi yoksa o kartta görünür.
 */
class HotelChoice extends Model
{
    protected $fillable = ['city_id', 'hotel_id', 'hidden', 'featured', 'image'];

    protected $attributes = ['hidden' => false, 'featured' => false];

    protected function casts(): array
    {
        return ['hidden' => 'boolean', 'featured' => 'boolean'];
    }

    public const CARD_PREFIX = 'kart-';

    public function isCard(): bool
    {
        return str_starts_with((string) $this->hotel_id, self::CARD_PREFIX);
    }

    protected static function booted(): void
    {
        // menüdeki kırmızı sayı (MissingImages::hotelCards) hemen değişsin
        $forget = fn (self $choice) => $choice->isCard() && \Illuminate\Support\Facades\Cache::forget('menu-count:hotelCards');
        static::saved($forget);
        static::deleted($forget);
    }

    /** @return \Illuminate\Support\Collection<string, self> genel kart resimleri: kart-booking… => kayıt */
    public static function general(): \Illuminate\Support\Collection
    {
        return self::whereNull('city_id')->where('hotel_id', 'like', self::CARD_PREFIX . '%')->get()->keyBy('hotel_id');
    }

    /**
     * Kartların kayıtları hazır olsun: resim düğmeleri (üret, yapıştır) kaydın numarasını ister. Olaysız eklenir, sitenin
     * hazır sayfaları boşuna eskimez.
     */
    public static function openCards(?City $city): void
    {
        $ids = array_map(fn ($code) => self::CARD_PREFIX . $code, array_keys(\App\Support\HotelFirms::CARDS));
        $have = self::where('city_id', $city?->id)->whereIn('hotel_id', $ids)->pluck('hotel_id')->all();
        self::insertOrIgnore(array_map(fn ($id) => ['city_id' => $city?->id, 'hotel_id' => $id, 'created_at' => now(), 'updated_at' => now()], array_values(array_diff($ids, $have))));
    }

    public function city(): BelongsTo
    {
        return $this->belongsTo(City::class);
    }

    public function imageUrl(?string $size = null): ?string
    {
        return \App\Services\ImageUploader::url($this->image, $size);
    }

    /** Resim tarifinin değişmeyen kısmı (kurallar: resources/js/ai-image.js) */
    public const AI_CONTEXT = 'Photo on a hotel list card of a travel website. It shows the city itself as a guest on a trip would see it, never a hotel. '
        . 'Realistic, warm and inviting wide travel photo with the real character of this city: its own streets, architecture, colours and daily life. '
        . 'Do NOT show a hotel, its building, facade, entrance, sign, reception, room, bed or pool, and do not make any building look like a hotel: an invented hotel would mislead visitors';

    /** Genel resimler: belli bir şehir ya da gerçek bir otel gibi görünmez */
    private const GENERAL_CONTEXT = 'Photo on a hotel list card of a travel website, used for many different cities. Realistic, warm and inviting wide photo of a hotel scene. '
        . 'No text, sign, logo or brand, no recognisable city, landmark or real hotel';

    private const GENERAL_SCENES = [
        'booking' => 'a bright hotel room with a neatly made bed and soft daylight from a large window',
        'expedia' => 'a calm hotel pool with sun loungers at golden hour',
        'hotelscom' => 'a stylish, welcoming hotel lobby with armchairs and warm lamps',
        'agoda' => 'a breakfast table on a sunny hotel balcony',
        'airbnb' => 'a cosy holiday apartment living room with a sofa, plants and daylight',
        'vrbo' => 'a holiday house with a garden terrace and an outdoor dining table on a sunny day',
    ];

    public function aiContext(): string
    {
        return $this->city ? self::AI_CONTEXT : self::GENERAL_CONTEXT;
    }

    private const SCENES = [
        'the view over the rooftops from a high, plain balcony',
        'a characterful old street with café tables and warm shop light',
        'a famous landmark of the city seen from a quiet side street',
        'the main square of the city from a slightly raised viewpoint',
        'the waterfront, or the widest open view the city has',
        'a local market street with colourful food and crafts',
        'a view of the city framed by a stone archway or passage',
        'the skyline of the city from a well-known viewpoint',
    ];

    private const TIMES = ['in soft early-morning light', 'on a bright, clear day', 'at golden hour', 'at blue hour with the city lights coming on', 'after a light rain, with reflections on the ground'];

    /**
     * Resmin konusu: otelin şehri (kendi kayıtlarımızdan). Sahne ve saat otelin numarasından seçilir: aynı şehrin resimleri
     * birbirine benzemez, aynı otel hep aynı tarifi alır. Otelin adı yazılmaz (tarif sırada ve kayıtta saklanır).
     */
    public function aiTitle(): string
    {
        if (!$this->city) {
            return 'Hotel: ' . (self::GENERAL_SCENES[substr($this->hotel_id, strlen(self::CARD_PREFIX))] ?? self::GENERAL_SCENES['booking']);
        }
        $seed = crc32($this->hotel_id);
        if ($this->isCard()) {
            // aynı şehrin kartları yan yana durur: sahneleri hep farklı (3 ile 8 aralarında asal), sıra şehirden şehre kayar
            $position = (int) array_search(substr($this->hotel_id, strlen(self::CARD_PREFIX)), array_keys(\App\Support\HotelFirms::CARDS), true);
            $seed = ($this->city->id + $position * 3) % count(self::SCENES) + count(self::SCENES) * ($this->city->id + $position);
        }
        $place = implode(', ', array_filter([$this->city->name, $this->city->country?->name]));

        return $place . ': ' . self::SCENES[$seed % count(self::SCENES)] . ' ' . self::TIMES[intdiv($seed, count(self::SCENES)) % count(self::TIMES)];
    }
}
