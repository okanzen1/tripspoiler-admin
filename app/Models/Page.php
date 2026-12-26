<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Spatie\Translatable\HasTranslations;

/**
 * Sitenin sabit sayfası (anasayfa, iletişim…). Şimdilik SEO başlığı ve açıklaması tutulur.
 */
class Page extends Model
{
    use HasTranslations;

    protected $fillable = ['key', 'name', 'path', 'meta_title', 'meta_description', 'sort_order'];

    public array $translatable = ['meta_title', 'meta_description'];

    public function getLocale(): string
    {
        return 'en';
    }

    /** SEO bu sayfada değil, her aktivitenin / blog yazısının kendi formunda (Aktivite detayı, Blog yazısı) */
    public function hasOwnSeo(): bool
    {
        return !in_array($this->key, ['activity', 'post'], true);
    }

    /**
     * Sitede 12 dilde hazır SEO yazısı olan sayfalar: panelde boş kalırsa bunlar görünür (tripspoiler: lang/{dil}/hotels.php,
     * meta_title / city_meta_title …). Buradakiler İngilizcesi, yalnızca göstermek için; sitedeki değişirse burası da değişir.
     */
    public const READY_SEO = [
        'hotels' => [
            'title' => 'Hotels by City: Where to Stay and Which Area to Pick',
            'description' => 'Choose your city to find out which area suits you, open its hotels and apartments on well-known booking sites, and plan tours and sights for the same trip.',
            'city_title' => 'Hotels in :city: Where to Stay and Best Areas',
            'city_description' => "Where to stay in :city: which areas to choose, hotels and apartments on well-known booking sites, and things to do. Book on our partner's website.",
        ],
    ];

    /** @return array{title: string, description: string, city_title: string, city_description: string}|null */
    public function readySeo(): ?array
    {
        return self::READY_SEO[$this->key] ?? null;
    }

    public function isSeoComplete(): bool
    {
        return !$this->hasOwnSeo() || $this->readySeo() || (filled($this->meta_title) && filled($this->meta_description));
    }

    /**
     * Sitedeki adresi ("Sayfayı aç"). Aktivite detayı için ilk yayındaki aktivite.
     */
    public function siteUrl(): string
    {
        $base = rtrim(config('site.url'), '/') . '/en';
        if ($this->key === 'activity') {
            $slug = Activity::where('active', true)->orderBy('sort_order')->orderBy('id')->value('slug');

            return $base . '/activities' . ($slug ? '/' . $slug : '');
        }
        if ($this->key === 'post') {
            $slug = \App\Models\Blog::where('active', true)->where(fn ($q) => $q->whereNull('published_at')->orWhere('published_at', '<=', now()))
                ->orderByDesc('published_at')->value('slug');

            return $base . '/blog' . ($slug ? '/' . $slug : '');
        }

        return $base . ($this->path === '/' ? '' : $this->path);
    }
}
