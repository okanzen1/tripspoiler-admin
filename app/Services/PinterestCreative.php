<?php

namespace App\Services;

use App\Models\Activity;
use App\Models\Attraction;
use App\Models\Blog;
use Illuminate\Support\Str;

/**
 * Pinterest pinlerinin "yaratıcı" kısmı: bir kaydın kullanılabilecek resimleri ve başlık/açıklama açıları.
 * Pinterest'in spam kuralı: aynı sayfa için yeni pin ancak yeni bir resim ve yeni bir anlatımla "taze" sayılır.
 * Bütün metin kaydın kendi İngilizce metninden gelir (açıklama, özet, SSS, bölüm başlıkları, öne çıkanlar…);
 * fiyat, saat ya da bilgi uydurulmaz. Başlık kalıpları ("Is X worth it?", "How to get to X") yalnızca soru/çerçeve kurar.
 */
class PinterestCreative
{
    /** Açıklaması bundan kısa açı kullanılmaz (ana açı hariç) */
    private const MIN_TEXT = 30;

    /**
     * Kaydın resimleri, sırayla (kapak / ilk resim önce). Boşsa pin gitmez.
     *
     * @return list<string> depodaki yollar
     */
    public static function images(Blog|Activity|Attraction $item): array
    {
        $paths = match (true) {
            $item instanceof Blog => [$item->cover_path, ...$item->images->pluck('path')->all()],
            $item instanceof Activity => $item->images->pluck('path')->all(),
            default => [$item->image_path],
        };

        return array_values(array_unique(array_filter($paths, fn ($p) => filled($p))));
    }

    /**
     * Kullanılabilir açılar, sırayla. İlki her zaman "main" (kaydın kendi adı ve kısa metni);
     * diğerleri ancak kaydın ilgili metni doluysa ve başlık/açıklama öncekilerden farklıysa listeye girer.
     *
     * @return list<array{angle: string, title: string, description: string}>
     */
    public static function angles(Blog|Activity|Attraction $item): array
    {
        $out = [];
        $titles = [];
        $texts = [];
        $add = function (string $angle, ?string $title, ?string $description, bool $main = false) use (&$out, &$titles, &$texts) {
            $title = self::clean($title);
            $description = self::clean($description);
            if ($title === '' || (!$main && mb_strlen($description) < self::MIN_TEXT)) {
                return;
            }
            $tKey = mb_strtolower($title);
            $dKey = mb_strtolower(Str::limit($description, 120, ''));
            if (in_array($tKey, $titles, true) || ($description !== '' && in_array($dKey, $texts, true))) {
                return; // aynı başlık ya da aynı açıklama: farklı açı sayılmaz
            }
            $titles[] = $tKey;
            $texts[] = $dKey;
            $out[] = ['angle' => $angle, 'title' => Str::limit($title, 97), 'description' => Str::limit($description, 490)];
        };
        $en = fn (string $field) => (string) $item->getTranslation($field, 'en', false);
        $faqs = $item->faqs->filter(fn ($f) => $f->active !== false)->values();
        $faq = fn (int $i) => isset($faqs[$i]) ? [(string) $faqs[$i]->getTranslation('question', 'en', false), (string) $faqs[$i]->getTranslation('answer', 'en', false)] : [null, null];

        if ($item instanceof Blog) {
            $title = $en('title');
            $main = $en('excerpt') ?: $en('meta_description') ?: self::intro($en('content'));
            $add('main', $title, $main, true);
            $sections = self::sections($en('content'));
            $add('seo', $en('meta_title'), collect([$en('meta_description'), $en('excerpt'), self::intro($en('content'))])
                ->first(fn ($d) => self::clean($d) !== '' && self::clean($d) !== self::clean($main)));
            $add('faq1', ...$faq(0));
            $add('section1', isset($sections[0]) ? $sections[0][0] . ' – ' . $title : null, $sections[0][1] ?? null);
            $add('faq2', ...$faq(1));
            $add('section2', isset($sections[1]) ? $sections[1][0] . ' – ' . $title : null, $sections[1][1] ?? null);
            $add('section3', isset($sections[2]) ? $sections[2][0] . ' – ' . $title : null, $sections[2][1] ?? null);
        } elseif ($item instanceof Activity) {
            $name = $en('name');
            $main = $en('meta_description') ?: self::intro($en('description'));
            $add('main', $name, $main, true);
            $add('highlights', $name . ': highlights', self::bullets($en('highlights')));
            $add('faq1', ...$faq(0));
            $add('know', $name . ': good to know before you go', self::bullets($en('important_info')));
            $add('included', "What's included: " . $name, self::bullets($en('included')));
            $add('worth', 'Is ' . $name . ' worth it?', self::intro($en('description')));
            $add('faq2', ...$faq(1));
        } else {
            $name = $en('name');
            $add('main', $name, $en('meta_description') ?: $en('summary') ?: self::intro($en('content')), true);
            $visit = array_filter([
                $en('opening_hours') ? 'Opening hours: ' . rtrim($en('opening_hours'), '. ') . '.' : null,
                $en('closed_days') ? 'Closed: ' . rtrim($en('closed_days'), '. ') . '.' : null,
                self::bullets($en('good_to_know')),
            ]);
            $add('visit', $name . ': opening hours & visiting tips', implode(' ', $visit));
            $add('getting_there', 'How to get to ' . $name, $en('getting_there'));
            $add('faq1', ...$faq(0));
            $add('worth', 'Is ' . $name . ' worth visiting?', $en('summary') ?: self::intro($en('content')));
            $add('faq2', ...$faq(1));
        }

        return $out;
    }

    /** Panelde açının kısa Türkçe adı */
    public static function label(?string $angle): string
    {
        return match (preg_replace('/\d+$/', '', (string) $angle)) {
            '', 'main' => __('ana'),
            'seo' => __('SEO başlığı'),
            'faq' => __('SSS'),
            'section' => __('bölüm'),
            'highlights' => __('öne çıkanlar'),
            'know' => __('bilinmesi gerekenler'),
            'included' => __('dahil olanlar'),
            'worth' => __('değer mi'),
            'visit' => __('saatler ve ipuçları'),
            'getting_there' => __('nasıl gidilir'),
            default => (string) $angle,
        };
    }

    /** HTML / çok satırlı metni tek satır düz metne çevirir */
    private static function clean(?string $text): string
    {
        return trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags((string) $text), ENT_QUOTES | ENT_HTML5)));
    }

    /** İçeriğin ilk ~480 karakteri */
    private static function intro(?string $html): string
    {
        return Str::limit(self::clean(preg_replace('/<h[1-6][^>]*>.*?<\/h[1-6]>/is', ' ', (string) $html)), 480);
    }

    /** "Her satıra bir madde" alanı: "• a • b • c" */
    private static function bullets(?string $text): string
    {
        $lines = array_values(array_filter(array_map(fn ($l) => trim(ltrim(trim($l), '-*•· ')), preg_split('/\R/u', strip_tags((string) $text)))));

        return $lines ? '• ' . implode(' • ', $lines) : '';
    }

    /**
     * İçerikteki H2 bölümleri: [başlık, bölümün ilk metni].
     *
     * @return list<array{0: string, 1: string}>
     */
    private static function sections(?string $html): array
    {
        preg_match_all('/<h2[^>]*>(.*?)<\/h2>(.*?)(?=<h2|\z)/is', (string) $html, $m, PREG_SET_ORDER);
        $out = [];
        foreach ($m as [, $heading, $body]) {
            $heading = self::clean($heading);
            $text = self::intro($body);
            if ($heading !== '' && mb_strlen($text) >= self::MIN_TEXT) {
                $out[] = [$heading, $text];
            }
        }

        return $out;
    }
}
