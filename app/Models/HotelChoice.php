<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Bir otel için bizim seçimimiz: gizli mi, öne alındı mı, kendi resmimiz. hotel_id ortağın (Stay22) otel numarasıdır;
 * otelin adı, resmi, puanı, bağlantısı şartları gereği hiçbir yere yazılmaz, her açılışta canlı sorulur (App\Support\Stays).
 * hotel_id "kart-booking" gibiyse otel değil, şehrin Booking.com / Expedia… kartıdır (HotelFirms::CARDS): yalnızca resmi kullanılır.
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

    /** Şehrin dört kartının kaydı (yoksa açılır): resim bu kaydın numarasına gelir */
    public static function ensureCards(City $city): void
    {
        static::insertOrIgnore(array_map(fn (string $code) => ['city_id' => $city->id, 'hotel_id' => self::CARD_PREFIX . $code,
            'hidden' => false, 'featured' => false, 'created_at' => now(), 'updated_at' => now()], array_keys(\App\Support\HotelFirms::CARDS)));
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
        $seed = crc32($this->hotel_id);
        if ($this->isCard()) {
            // aynı şehrin dört kartı yan yana durur: sahneleri hep farklı, sıra şehirden şehre kayar
            $position = (int) array_search(substr($this->hotel_id, strlen(self::CARD_PREFIX)), array_keys(\App\Support\HotelFirms::CARDS), true);
            $seed = ($this->city->id + $position * 2) % count(self::SCENES) + count(self::SCENES) * ($this->city->id + $position);
        }
        $place = implode(', ', array_filter([$this->city->name, $this->city->country?->name]));

        return $place . ': ' . self::SCENES[$seed % count(self::SCENES)] . ' ' . self::TIMES[intdiv($seed, count(self::SCENES)) % count(self::TIMES)];
    }
}
