<?php

namespace App\Mcp\Social;

use App\Models\Blog;
use App\Models\City;
use App\Models\SocialPost;
use App\Services\ImageUploader;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Sosyal medya araçları için yazı (makale) verisi. "Yayında" = sitede görünen: aktif, kapaklı, yayın tarihi gelmiş
 * (ön yüzdeki Blog::scopePublished ile aynı kural).
 */
class Articles
{
    public static function published(): Builder
    {
        return Blog::query()
            ->where('active', true)
            ->whereNotNull('cover_path')->where('cover_path', '!=', '')
            ->where(fn ($q) => $q->whereNull('published_at')->orWhere('published_at', '<=', now()));
    }

    /**
     * Liste özeti.
     *
     * @param  Collection<int, SocialPost>  $posts  bu yazının paylaşımları
     * @return array<string, mixed>
     */
    public static function summary(Blog $blog, Collection $posts): array
    {
        return [
            'id' => $blog->id,
            'title' => self::en($blog, 'title'),
            'slug' => $blog->slug,
            'url' => $blog->siteUrl(),
            'category' => $blog->kind === 'news' ? 'Travel News' : 'Destination Guide',
            'tags' => array_values(array_filter((array) $blog->getTranslation('tags', 'en', false))),
            'destinations' => self::destinations($blog),
            'description' => self::en($blog, 'excerpt') ?: self::en($blog, 'meta_description'),
            'cover_image' => self::coverImage($blog),
            'published_at' => $blog->published_at?->toDateString(),
            'shared' => self::sharedInfo($posts),
        ];
    }

    /**
     * Tüm ayrıntılar.
     *
     * @return array<string, mixed>
     */
    public static function full(Blog $blog, Collection $posts): array
    {
        $html = self::en($blog, 'content');

        return self::summary($blog, $posts) + [
            'meta_title' => self::en($blog, 'meta_title'),
            'meta_description' => self::en($blog, 'meta_description'),
            'reading_minutes' => $blog->readingMinutes(),
            'content_text' => self::plainText($html),
            'content_html' => $html,
            'images' => self::images($blog, $html),
            'faqs' => $blog->faqs->map(fn ($f) => ['question' => $f->getTranslation('question', 'en', false), 'answer' => $f->getTranslation('answer', 'en', false)])->values()->all(),
            'related_activities' => $blog->activities()->where('active', true)->get()
                ->map(fn ($a) => ['name' => $a->getTranslation('name', 'en', false), 'url' => rtrim(config('site.url'), '/') . '/en/activities/' . $a->slug])->values()->all(),
            'share_history' => $posts->map->toSummary()->values()->all(),
        ];
    }

    /** @return list<array{name: string, country: ?string}> */
    public static function destinations(Blog $blog): array
    {
        $cities = $blog->cities->isNotEmpty() ? $blog->cities : collect([$blog->city])->filter();

        return $cities->map(fn (City $c) => ['name' => $c->name, 'country' => $c->country?->name])->values()->all();
    }

    /** @return array{url: string, focus_y: int}|null */
    public static function coverImage(Blog $blog): ?array
    {
        return $blog->cover_path ? ['url' => ImageUploader::url($blog->cover_path), 'focus_y' => (int) ($blog->cover_focus ?? 50)] : null;
    }

    /**
     * Kapak + yazı içindeki görseller (yalnızca https).
     *
     * @return list<array{url: string, role: string, alt?: string}>
     */
    public static function images(Blog $blog, string $html): array
    {
        $images = [];
        if ($cover = self::coverImage($blog)) {
            $images[] = ['url' => $cover['url'], 'role' => 'cover', 'focus_y' => $cover['focus_y']];
        }
        preg_match_all('/<img\b[^>]*>/i', $html, $tags);
        foreach ($tags[0] as $tag) {
            if (preg_match('/\bsrc="([^"]+)"/i', $tag, $src) && str_starts_with($src[1], 'https://')) {
                preg_match('/\balt="([^"]*)"/i', $tag, $alt);
                $images[] = array_filter(['url' => html_entity_decode($src[1]), 'role' => 'content', 'alt' => isset($alt[1]) ? html_entity_decode($alt[1]) : null]);
            }
        }

        return collect($images)->unique('url')->values()->all();
    }

    /**
     * @param  Collection<int, SocialPost>  $posts
     * @return array<string, mixed>
     */
    private static function sharedInfo(Collection $posts): array
    {
        $live = $posts->whereIn('status', ['scheduled', 'published']);

        return [
            'count' => $live->count(),
            'last_shared_at' => $live->max(fn ($p) => $p->shared_at ?? $p->created_at)?->toIso8601String(),
            'platforms' => $live->pluck('platform')->unique()->values()->all(),
        ];
    }

    private static function en(Blog $blog, string $field): string
    {
        return trim((string) $blog->getTranslation($field, 'en', false));
    }

    public static function plainText(string $html): string
    {
        $html = preg_replace('/<(br|\/p|\/h[1-6]|\/li|\/tr)\s*\/?>/i', "$0\n", $html) ?? $html;
        $text = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return trim(preg_replace("/\n{3,}/", "\n\n", preg_replace('/[ \t]+/', ' ', $text) ?? '') ?? '');
    }
}
