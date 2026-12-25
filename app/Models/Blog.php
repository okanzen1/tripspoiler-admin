<?php

namespace App\Models;

use App\Models\Concerns\HasLocalizedSlugs;
use App\Models\Concerns\HasSlugRedirects;
use App\Services\ImageUploader;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Translatable\HasTranslations;

class Blog extends Model
{
    use HasLocalizedSlugs, HasSlugRedirects, HasTranslations;

    /** Dillere göre adres bu alanın çevirisinden üretilir (HasLocalizedSlugs) */
    public const SLUG_SOURCE = 'title';

    /** Front'taki adres kalıbı (config/site.php) */
    public const SITE_PATH = 'blog';

    /** Tür: rehber (Destination Guides, şehre göre) ya da güncel haber (Travel News) */
    public const KINDS = ['guide' => 'Rehber', 'news' => 'Haber'];

    protected $fillable = [
        'city_id', 'kind', 'title', 'slug', 'excerpt', 'content', 'tags', 'cover_path', 'cover_focus', 'cover_contain', 'cover_crop',
        'meta_title', 'meta_description', 'active', 'published_at',
    ];

    /** Çok dilli alanlar; panel İngilizce (en) düzenler, diğer diller korunur */
    public array $translatable = ['title', 'excerpt', 'content', 'tags', 'meta_title', 'meta_description'];

    public function getLocale(): string
    {
        return 'en';
    }

    protected function casts(): array
    {
        return [
            'active' => 'boolean',
            'cover_contain' => 'boolean',
            'cover_crop' => 'array',
            'published_at' => 'datetime',
        ];
    }

    public function city(): BelongsTo
    {
        return $this->belongsTo(City::class);
    }

    /** Pinterest'e gönderimleri (Yönetim › Pinterest), en yenisi önce */
    public function pinterestPins(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(PinterestPin::class)->latest('id');
    }

    /** Tumblr'a gönderimleri (Yönetim › Tumblr), en yenisi önce */
    public function tumblrPosts(): HasMany
    {
        return $this->hasMany(TumblrPost::class)->latest('id');
    }

    /** Sosyal medya paylaşımları (ChatGPT / Metricool, App\Mcp\Social) */
    public function socialPosts(): HasMany
    {
        return $this->hasMany(SocialPost::class);
    }

    /** Sitedeki İngilizce adresi (Pinterest pininin bağlantısı) */
    public function siteUrl(): string
    {
        return rtrim(config('site.url'), '/') . '/en/blog/' . $this->slug;
    }

    /** Yayınlandığı şehirler (blog_city). Hiç şehri yoksa yazı genel: her şehirde görünür. */
    public function cities(): BelongsToMany
    {
        return $this->belongsToMany(City::class, 'blog_city');
    }

    /** Kapak dışındaki resimler: sitede yazının üstünde kapakla birlikte slider */
    public function images(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(BlogImage::class)->orderBy('sort_order')->orderBy('id');
    }

    /** Bağlı mağaza ürünleri: sitede yazının altında ürün kartları */
    public function shopProducts(): BelongsToMany
    {
        return $this->belongsToMany(ShopProduct::class)->withPivot('sort_order')->orderByPivot('sort_order');
    }

    public function activities(): BelongsToMany
    {
        return $this->belongsToMany(Activity::class)->withPivot('sort_order')->orderByPivot('sort_order');
    }

    public function faqs(): HasMany
    {
        return $this->hasMany(Faq::class)->orderBy('sort_order')->orderBy('id');
    }

    public function scopeActive(Builder $query): void
    {
        $query->where('active', true);
    }

    /**
     * "Yönlendirildi / Arşiv": bilerek yayından kaldırılıp adresi (İngilizce ya da herhangi bir dildeki) başka sayfaya
     * 301 ile yönlendirilmiş taslaklar. "Resmi olanları yayına al", çeviri ve eksik listeleri bunları atlar; elle yayına
     * almak onaylıdır ve yönlendirmeyi kaldırır (BlogController::unretire).
     *
     * @return array<int, string>  yazı numarası → yönlendirmenin hedefi
     */
    public static function retired(): array
    {
        $targets = [];
        foreach (Redirect::where('from_path', 'like', '%/' . self::SITE_PATH . '/%')->get(['from_path', 'to_path']) as $redirect) {
            if (preg_match('#^/[^/]+/' . self::SITE_PATH . '/([^/]+)$#', $redirect->from_path, $m)) {
                $targets[$m[1]] ??= $redirect->to_path;
            }
        }
        if (!$targets) {
            return [];
        }

        $retired = [];
        foreach (static::where('active', false)->get(['id', 'slug', 'slugs']) as $blog) {
            foreach ([$blog->slug, ...array_values((array) $blog->slugs)] as $slug) {
                if (filled($slug) && isset($targets[$slug])) {
                    $retired[$blog->id] = $targets[$slug];
                    break;
                }
            }
        }

        return $retired;
    }

    /** Yönlendirilmiş (arşiv) taslakları dışarıda bırakır */
    public function scopeNotRetired(Builder $query): void
    {
        $query->whereKeyNot(array_keys(self::retired()));
    }

    public function isRetired(): bool
    {
        return !$this->active && isset(self::retired()[$this->id]);
    }

    /** Bu yazının adreslerinden (her dil) başka sayfaya giden yönlendirmelerin kaynak yolları */
    public function redirectSources(): array
    {
        $slugs = array_filter([$this->slug, ...array_values((array) $this->slugs)]);

        return Redirect::query()->where(function ($q) use ($slugs) {
            foreach ($slugs as $slug) {
                $q->orWhere('from_path', 'like', '%/' . self::SITE_PATH . '/' . $slug);
            }
        })->pluck('from_path')->filter(fn ($p) => preg_match('#^/[^/]+/' . self::SITE_PATH . '/([^/]+)$#', $p, $m) && in_array($m[1], $slugs, true))->values()->all();
    }

    /**
     * @param  'sm'|null  $size  liste için küçük kopya
     */
    public function coverUrl(?string $size = null): ?string
    {
        return ImageUploader::url($this->cover_path, $size);
    }

    /**
     * Okuma süresi (dakika), İngilizce metne göre.
     */
    public function readingMinutes(): int
    {
        return max(1, (int) round(str_word_count(strip_tags((string) $this->content)) / 220));
    }

    /**
     * @return list<string>
     */
    public function otherLocales(): array
    {
        return array_values(array_diff($this->getTranslatedLocales('title'), ['en']));
    }
}
