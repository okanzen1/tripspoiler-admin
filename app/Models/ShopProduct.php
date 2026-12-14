<?php

namespace App\Models;

use App\Models\Concerns\HasLocalizedSlugs;
use App\Models\Concerns\HasSlugRedirects;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Spatie\Translatable\HasTranslations;

/**
 * Mağaza ürünü (sitede /shop/{slug}). Satış yapmayız: fiyat, sepet, partner linki yok; ziyaretçi talep gönderir.
 * Şehre bağlı değildir. Resmi olmayan ürün sitede görünmez.
 */
class ShopProduct extends Model
{
    use HasLocalizedSlugs, HasSlugRedirects, HasTranslations;

    public const SLUG_SOURCE = 'name';

    /** Front'taki adres kalıbı (config/site.php) */
    public const SITE_PATH = 'shop';

    /** Sayfadaki bilgi kutuları: alan → [paneldeki ad, örnek, liste mi (her satır bir madde)] */
    public const DETAILS = [
        'highlights' => ['Öne çıkanlar', 'Her satıra bir madde. Örn: Handmade in Istanbul', true],
        'features' => ['Ürün bilgileri', 'Her satıra bir madde. Örn: Material: 100% silk', true],
        'sizing' => ['Beden / ölçü bilgisi', 'Kısa metin. Örn: Made to measure. Sizes EU 34–46', false],
        'shipping' => ['Kargo ve teslimat', 'Kısa metin. Örn: Ships worldwide. Delivery 2–4 weeks', false],
    ];

    /** Talep formunda bu ürün için sorulabilecek alanlar (ad, e-posta, ülke, mesaj her zaman var) */
    public const REQUEST_FIELDS = [
        'quantity' => ['Adet', 'Kaç tane istiyor'],
        'size' => ['Beden', 'Örn: M, 38, EU 40'],
        'color' => ['Renk', 'İstediği renk'],
        'measurements' => ['Ölçüler', 'Boy, göğüs, bel, kalça (gelinlik, takım elbise gibi ölçüye göre ürünler)'],
    ];

    protected $fillable = [
        'shop_seller_id', 'shop_category_id', 'name', 'slug', 'description', 'highlights', 'features', 'sizing', 'shipping',
        'meta_title', 'meta_description', 'request_fields', 'is_featured', 'active', 'sort_order',
    ];

    public array $translatable = ['name', 'description', 'highlights', 'features', 'sizing', 'shipping', 'meta_title', 'meta_description'];

    public function getLocale(): string
    {
        return 'en';
    }

    protected function casts(): array
    {
        return [
            'request_fields' => 'array',
            'is_featured' => 'boolean',
            'active' => 'boolean',
        ];
    }

    /** Sitede görünenler: yayında, resmi var, satıcısı aktif (sitedeki tanımın aynısı) */
    public function scopeVisible(Builder $query): void
    {
        $query->where('active', true)->whereHas('images')->whereHas('seller', fn ($q) => $q->where('active', true));
    }

    public function scopeActive(Builder $query): void
    {
        $query->where('active', true);
    }

    public function seller(): BelongsTo
    {
        return $this->belongsTo(ShopSeller::class, 'shop_seller_id');
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(ShopCategory::class, 'shop_category_id');
    }

    public function images(): HasMany
    {
        return $this->hasMany(ShopProductImage::class)->orderBy('sort_order')->orderBy('id');
    }

    public function cover(): HasOne
    {
        return $this->hasOne(ShopProductImage::class)->orderBy('sort_order')->orderBy('id');
    }

    public function faqs(): HasMany
    {
        return $this->hasMany(Faq::class)->orderBy('sort_order')->orderBy('id');
    }

    public function reviews(): HasMany
    {
        return $this->hasMany(Review::class)->latest();
    }

    /** Sitedeki İngilizce adresi */
    public function siteUrl(): string
    {
        return rtrim(config('site.url'), '/') . '/en/shop/' . $this->slug;
    }

    /** @return list<string> */
    public function requestFields(): array
    {
        return array_values(array_intersect(array_keys(self::REQUEST_FIELDS), (array) $this->request_fields));
    }

    /** @return list<string> */
    public function otherLocales(): array
    {
        return array_values(array_diff($this->getTranslatedLocales('name'), ['en']));
    }
}
