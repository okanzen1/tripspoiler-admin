<?php

namespace App\Support;

use App\Models\Activity;
use App\Models\Attraction;
use App\Models\Blog;
use App\Models\CityGuide;
use App\Models\CityGuideSection;
use App\Models\ShopProduct;
use Illuminate\Database\Eloquent\Model;

/**
 * Sitenin "bu kayıt bu dilde GERÇEKTEN çevrilmiş mi" kuralı, panel tarafı (2026-12-25).
 *
 * Kuralın aslı sitede: tripspoiler/app/Support/Translated.php (Translated::isComplete / reason). Site tam olmayan dili
 * noindex yapar ve hreflang'dan çıkarır. Panel eskiden yalnızca "İngilizcenin parmak izi"ne bakıyordu: İngilizceden
 * kopyalanmış ya da yarım kalmış çeviri panelde "güncel" görünüp hiç tekrar sıraya girmiyordu. Burada aynı kural
 * aynen uygulanır; kural değişirse İKİ YERDE de değişmeli (tests/Feature/SiteCompletenessTest.php sitedeki dosyayla
 * aynı sonucu verdiğini denetler).
 *
 * "Tam" = İngilizcede dolu olan her zorunlu alan bu dilde de dolu VE ana metinler İngilizcenin aynısı değil (25 karakterden
 * kısa metin aynı olabilir: özel ad) VE gövdenin uzun paragraflarının çeyreğinden fazlası İngilizce kalmamış VE Latin
 * olmayan dillerde (ar, ru, ja, zh, ko) gövdenin yarıdan fazlası Latin harfi değil.
 */
class SiteCompleteness
{
    /** Tür → zorunlu alanlar, İngilizceyle aynı olamayacak alanlar, gövde (HTML) alanları. Sitedeki RULES'un aynısı. */
    public const RULES = [
        Blog::class => [
            'required' => ['title', 'excerpt', 'content', 'meta_title', 'meta_description'],
            'distinct' => ['title', 'excerpt', 'content', 'meta_title', 'meta_description'],
            'body' => ['content'],
        ],
        Activity::class => [
            'required' => ['name', 'description', 'meta_title', 'meta_description', 'highlights', 'included', 'excluded', 'meeting_point', 'important_info', 'cancellation'],
            'distinct' => ['description', 'meta_title', 'meta_description', 'highlights'],
            'body' => ['description'],
        ],
        Attraction::class => [
            'required' => ['name', 'summary', 'content', 'meta_title', 'meta_description', 'opening_hours', 'closed_days', 'getting_there', 'dress_code', 'good_to_know'],
            'distinct' => ['summary', 'content', 'meta_title', 'meta_description', 'getting_there', 'good_to_know'],
            'body' => ['content'],
        ],
        ShopProduct::class => [
            'required' => ['name', 'description', 'highlights', 'features', 'sizing', 'shipping', 'meta_title', 'meta_description'],
            'distinct' => ['description', 'meta_title', 'meta_description'],
            'body' => ['description'],
        ],
        CityGuide::class => [
            'required' => ['title', 'description', 'fact_best_time', 'fact_days', 'fact_budget', 'fact_airport', 'fact_transport', 'fact_currency', 'fact_language', 'fact_tipping', 'fact_power', 'fact_emergency'],
            'distinct' => ['title', 'description'],
            'body' => ['description'],
        ],
        CityGuideSection::class => [
            'required' => ['title', 'content'],
            'distinct' => ['content'],
            'body' => ['content'],
        ],
    ];

    public const MIN_DISTINCT_LENGTH = 25;

    public const MAX_ENGLISH_PARAGRAPHS = 0.25;

    public const NON_LATIN = ['ar', 'ru', 'ja', 'zh', 'ko'];

    public const MAX_LATIN_SHARE = 0.5;

    public static function applies(Model $model): bool
    {
        return isset(self::RULES[$model::class]) && method_exists($model, 'getTranslation');
    }

    public static function isComplete(Model $model, string $locale): bool
    {
        return self::reason($model, $locale) === null;
    }

    /** Sitedeki Translated::reason ile aynı: tam değilse ilk sebep ("content: half translated"), tamsa null */
    public static function reason(Model $model, string $locale): ?string
    {
        return self::failures($model, $locale, firstOnly: true)[0]['reason'] ?? null;
    }

    /**
     * Bu dilde sitenin kuralına takılan alanlar (yalnızca bunları yeniden çevirmek yeter).
     *
     * @return list<string>
     */
    public static function failingFields(Model $model, string $locale): array
    {
        return array_values(array_unique(array_column(self::failures($model, $locale), 'field')));
    }

    /**
     * @return list<array{field: string, reason: string}>
     */
    private static function failures(Model $model, string $locale, bool $firstOnly = false): array
    {
        if ($locale === 'en' || !self::applies($model)) {
            return [];
        }
        $rules = self::RULES[$model::class];
        $translatable = $model->getTranslatableAttributes();
        $out = [];

        foreach ($rules['required'] as $field) {
            if (!in_array($field, $translatable, true)) {
                continue;
            }
            $en = self::text($model->getTranslation($field, 'en', false));
            if ($en === '') {
                continue;
            }
            $local = self::text($model->getTranslation($field, $locale, false));
            if ($local === '') {
                $out[] = ['field' => $field, 'reason' => "{$field}: missing"];
            } elseif (in_array($field, $rules['distinct'], true) && mb_strlen($en) >= self::MIN_DISTINCT_LENGTH && self::norm($en) === self::norm($local)) {
                $out[] = ['field' => $field, 'reason' => "{$field}: same as English"];
            }
            if ($firstOnly && $out) {
                return $out;
            }
        }

        foreach ($rules['body'] as $field) {
            if (!in_array($field, $translatable, true)) {
                continue;
            }
            $en = self::raw($model->getTranslation($field, 'en', false));
            $local = self::raw($model->getTranslation($field, $locale, false));
            if (trim($en) === '' || trim($local) === '') {
                continue;
            }
            if (self::englishParagraphShare($en, $local) > self::MAX_ENGLISH_PARAGRAPHS) {
                $out[] = ['field' => $field, 'reason' => "{$field}: half translated"];
            } elseif (in_array($locale, self::NON_LATIN, true) && self::latinShare($local) > self::MAX_LATIN_SHARE) {
                $out[] = ['field' => $field, 'reason' => "{$field}: mostly Latin script"];
            }
            if ($firstOnly && $out) {
                return $out;
            }
        }

        return $out;
    }

    private static function raw(mixed $value): string
    {
        return is_array($value) ? implode("\n", array_map(fn ($v) => is_scalar($v) ? (string) $v : '', $value)) : (string) $value;
    }

    private static function text(mixed $value): string
    {
        $text = html_entity_decode(strip_tags(self::raw($value)), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return trim((string) preg_replace('/\s+/u', ' ', str_replace("\u{00A0}", ' ', $text)));
    }

    private static function norm(string $text): string
    {
        return mb_strtolower(self::text($text));
    }

    /** @return list<string> 60 karakterden uzun paragraflar */
    private static function paragraphs(string $html): array
    {
        $parts = preg_split('~</(?:p|li|h[1-6]|div|td|blockquote)>|<br\s*/?>|\R~iu', $html) ?: [];

        return array_values(array_filter(array_map(fn ($part) => self::norm($part), $parts), fn ($part) => mb_strlen($part) >= 60));
    }

    private static function englishParagraphShare(string $en, string $local): float
    {
        $localParagraphs = self::paragraphs($local);
        if ($localParagraphs === []) {
            return 0.0;
        }
        $english = array_flip(self::paragraphs($en));
        $same = count(array_filter($localParagraphs, fn ($paragraph) => isset($english[$paragraph])));

        return $same / count($localParagraphs);
    }

    private static function latinShare(string $html): float
    {
        $text = self::text($html);
        $letters = preg_match_all('/\p{L}/u', $text);
        if ($letters < 200) {
            return 0.0;
        }

        return preg_match_all('/\p{Latin}/u', $text) / $letters;
    }
}
