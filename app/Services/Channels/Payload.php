<?php

namespace App\Services\Channels;

use App\Models\Activity;
use App\Models\Blog;
use App\Services\Tumblr;
use Illuminate\Support\Str;

/**
 * Bir blogun ya da aktivitenin kanallara gidecek İngilizce özeti: başlık, kısa açıklama, öne çıkanlar,
 * sitedeki adres, resim ve etiketler (Tumblr'la aynı etiket kuralları: ilk 5'i şehir/ülke).
 */
class Payload
{
    /**
     * @param  list<string>  $bullets
     * @param  list<string>  $tags
     */
    public function __construct(
        public string $kind,
        public string $title,
        public string $summary,
        public array $bullets,
        public string $url,
        public ?string $image,
        public array $tags,
        public string $cta,
    ) {}

    public static function from(Blog|Activity $item): self
    {
        if ($item instanceof Blog) {
            return new self(
                'blog',
                trim((string) $item->getTranslation('title', 'en', false)),
                self::plain($item->getTranslation('excerpt', 'en', false) ?: $item->getTranslation('meta_description', 'en', false)),
                [],
                $item->siteUrl(),
                $item->coverUrl(),
                Tumblr::blogTags($item),
                'Read the full guide',
            );
        }

        $summary = self::plain($item->getTranslation('meta_description', 'en', false))
            ?: Str::limit(self::plain($item->getTranslation('description', 'en', false)), 400);
        $bullets = collect(preg_split('/\r\n|\r|\n/', (string) $item->getTranslation('highlights', 'en', false)))
            ->map(fn ($l) => self::plain($l))->filter()->take(4)->values()->all();

        return new self(
            'activity',
            trim((string) $item->getTranslation('name', 'en', false)),
            $summary,
            $bullets,
            $item->siteUrl(),
            $item->cover?->url(),
            Tumblr::activityTags($item),
            'See details',
        );
    }

    /** Boşluksuz hashtag'ler (#ThingsToDoInIstanbul), en fazla $limit tane */
    public function hashtags(int $limit): array
    {
        return collect($this->tags)
            ->map(fn ($t) => preg_replace('/[^\p{L}\p{N}]/u', '', Str::of($t)->title()->toString()))
            ->filter(fn ($t) => $t !== '' && ! ctype_digit($t))
            ->unique(fn ($t) => mb_strtolower($t))->take($limit)->values()->all();
    }

    private static function plain(mixed $text): string
    {
        return trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags((string) $text))));
    }
}
