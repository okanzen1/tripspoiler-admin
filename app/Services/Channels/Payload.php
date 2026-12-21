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
        public array $intro = [],
    ) {}

    /** Dile göre "devamını oku" yazıları (yoksa İngilizce) */
    private const CTA = [
        'en' => ['Read the full guide', 'See details'],
        'ja' => ['続きを読む', '詳細を見る'],
        'zh' => ['阅读全文', '查看详情'],
    ];

    /** Dile göre başa eklenen genel etiketler (o dildeki kitle arasın diye) */
    private const LOCAL_TAGS = [
        'ja' => ['旅行', '海外旅行', '旅行好き'],
        'zh' => ['旅行', '自由行', '旅游攻略'],
    ];

    /**
     * $locale: gönderinin dili (ör. Misskey için "ja"). O dilde başlık çevirisi yoksa İngilizce gider; adres de o dilin
     * sayfasıdır (/ja/blog/… — Japoncada adres İngilizce kalır, yalnızca dil kısmı değişir).
     */
    public static function from(Blog|Activity $item, string $locale = 'en'): self
    {
        $titleField = $item instanceof Blog ? 'title' : 'name';
        if ($locale !== 'en' && blank($item->getTranslation($titleField, $locale, false))) {
            $locale = 'en';
        }
        $t = fn (string $field) => $item->getTranslation($field, $locale, false) ?: $item->getTranslation($field, 'en', false);
        $url = $locale === 'en' ? $item->siteUrl() : preg_replace('#/en/#', '/'.$locale.'/', $item->siteUrl(), 1);
        [$readMore, $details] = self::CTA[$locale] ?? self::CTA['en'];
        $localTags = self::LOCAL_TAGS[$locale] ?? [];

        if ($item instanceof Blog) {
            return new self(
                'blog',
                trim((string) $t('title')),
                self::plain($t('excerpt') ?: $t('meta_description')),
                [],
                $url,
                $item->coverUrl(),
                array_merge($localTags, Tumblr::blogTags($item)),
                $readMore,
                self::paragraphs($t('content'), 900),
            );
        }

        $summary = self::plain($t('meta_description'))
            ?: Str::limit(self::plain($t('description')), 400);
        $bullets = collect(preg_split('/\r\n|\r|\n/', (string) $t('highlights')))
            ->map(fn ($l) => self::plain($l))->filter()->take(4)->values()->all();

        return new self(
            'activity',
            trim((string) $t('name')),
            $summary,
            $bullets,
            $url,
            $item->cover?->url(),
            array_merge($localTags, Tumblr::activityTags($item)),
            $details,
            self::paragraphs($t('description'), 700),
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

    /** Metnin ilk paragrafları (düz metin), toplam en fazla $max karakter; başlıklar ve listeler atlanır */
    private static function paragraphs(mixed $html, int $max): array
    {
        preg_match_all('#<p[^>]*>(.*?)</p>#is', (string) $html, $m);
        $out = [];
        $len = 0;
        foreach ($m[1] as $p) {
            $p = self::plain($p);
            if (mb_strlen($p) < 40) {
                continue;
            }
            if ($len + mb_strlen($p) > $max) {
                if (! $out) {
                    $out[] = Str::limit($p, $max);
                }
                break;
            }
            $out[] = $p;
            $len += mb_strlen($p);
        }

        return $out;
    }

    private static function plain(mixed $text): string
    {
        return trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags((string) $text))));
    }
}
