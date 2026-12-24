<?php

namespace App\Services\Translation;

use DOMDocument;
use DOMElement;
use DOMNode;
use DOMText;
use App\Support\TranslationThrottle;
use RuntimeException;
use Stichoza\GoogleTranslate\GoogleTranslate;
use Throwable;

/**
 * Ücretsiz Google Çeviri (anahtar / kota yok). Eski sistemdeki hatalar burada çözülür:
 * - HTML'e dokunulmaz: her paragraf/başlık/madde ayrı çevrilir, içindeki <strong>, <a href> gibi etiketler
 *   yer tutucuyla (#{0}) korunur; link adresleri ve görseller hiç çeviriye gitmez.
 * - Bir kaydın bütün alanları (ve SSS'leri) tek havuzda toplanıp ~4.500 karakterlik isteklerle gider, istekler arasında
 *   beklenir; Google "çok istek" derse devre kesici açılır (App\Support\TranslationThrottle).
 */
class GoogleTranslator
{
    /** Bir istekte en fazla karakter (Google sınırı ~5000) */
    private const CHUNK = 4500;

    /** İstekler arası bekleme (mikrosaniye) */
    private const PAUSE = 300_000;

    /** Çeviride marka adının yerine konan işaret (11 dilde denendi, Google dokunmuyor) */
    private const BRAND_TOKEN = 'TS_BRAND_1';

    /** Sitedeki dil kodu → Google dil kodu */
    private const TARGETS = ['zh' => 'zh-CN'];

    private const BLOCKS = ['p', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'li', 'blockquote', 'div', 'ul', 'ol', 'td', 'th', 'figcaption', 'table', 'caption', 'thead', 'tbody', 'tfoot', 'tr'];

    private ?GoogleTranslate $client = null;

    /** Bozuk yer tutuculu paragrafı tek başına yeniden çevirme hakkı (bir çeviri turunda) */
    private const MAX_RETRIES = 5;

    private int $retries = self::MAX_RETRIES;

    private bool $first = true;

    /** Her istekte çağrılır (arka plandaki çeviri "hâlâ çalışıyorum" desin diye) */
    public ?\Closure $heartbeat = null;

    /** Guzzle istek seçenekleri (testte sahte HTTP cevabı vermek için 'handler') */
    public array $httpOptions = [];

    /**
     * Metinleri İngilizceden çevirir; sıra korunur, boş metin boş kalır.
     *
     * @param  list<string>  $texts
     * @return list<string>
     */
    public function translate(array $texts, string $locale, bool $html = false): array
    {
        return $this->translateMany(array_map(fn ($text) => ['text' => (string) $text, 'html' => $html], array_values($texts)), $locale);
    }

    /**
     * Bir kaydın (ve SSS'lerinin) bütün alanlarını TEK turda çevirir: her alanın parçaları (paragraflar, maddeler,
     * satırlar) bir havuzda toplanır, havuz ~4.500 karakterlik isteklerle gider. Eskiden her alan ayrı istekti
     * (blog + 8 SSS = dil başına ~21 istek); şimdi metnin uzunluğu kadar (çoğu kayıtta dil başına 1–3 istek).
     *
     * @param  list<array{text: string, html: bool}>  $items
     * @return list<string>
     */
    public function translateMany(array $items, string $locale): array
    {
        $pool = [];
        $builders = [];
        $this->retries = self::MAX_RETRIES;
        foreach (array_values($items) as $i => $item) {
            $text = (string) $item['text'];
            $builders[$i] = match (true) {
                trim($text) === '' => fn () => '',
                (bool) $item['html'] => $this->planHtml($text, $locale, $pool),
                default => $this->planPlain($text, $pool),
            };
        }
        $done = $pool === [] ? [] : $this->batch($pool, $locale);

        return array_map(fn ($build) => $build($done), $builders);
    }

    /** Parçayı havuza ekler, sırasını döndürür */
    private function add(array &$pool, string $text): int
    {
        $pool[] = $text;

        return array_key_last($pool);
    }

    /**
     * Düz metin. ":city" gibi yer tutucular çevrilmesin diye #{n} ile korunur ("Things to do in :city");
     * Google onları bozarsa İngilizcesi kalır (":şehir" sitede şehir adına dönüşmez).
     * Çok satırlı metin (ör. "- " ile başlayan maddeler): satırlar ayrı parça, satır sonları ve madde işaretleri aynen kalır.
     */
    private function planPlain(string $text, array &$pool): \Closure
    {
        if (!preg_match('/\R/u', trim($text))) {
            return $this->planLine($text, $pool);
        }

        $rows = preg_split('/\R/u', trim($text));
        $parts = array_map(fn ($row) => preg_match('/^(\s*(?:[-•*]\s+)?)(.*)$/u', $row, $m) ? [$m[1], trim($m[2])] : ['', trim($row)], $rows);
        $plans = [];
        foreach ($parts as $p) { // döngü: ok fonksiyonu havuzu kopyalar, parçalar kaybolurdu
            $plans[] = $p[1] === '' ? null : $this->planLine($p[1], $pool);
        }

        return fn (array $done) => implode("\n", array_map(
            fn ($p, $plan) => $plan === null ? rtrim($p[0]) : $p[0] . $plan($done),
            $parts,
            $plans,
        ));
    }

    /** Tek satır: yer tutucular (":city") maskelenir; bozulursa satırın İngilizcesi kalır */
    private function planLine(string $text, array &$pool): \Closure
    {
        $pattern = '/(?<![\w:]):[a-z][a-z_]*/';
        if (!preg_match_all($pattern, $text, $found)) {
            $at = $this->add($pool, $this->clean($text));

            return fn (array $done) => $done[$at] ?? $text;
        }

        $i = 0;
        $masked = preg_replace_callback($pattern, function () use (&$i) {
            return '#{' . $i++ . '}';
        }, $text);
        $at = $this->add($pool, $this->clean($masked));

        return function (array $done) use ($at, $found, $text) {
            $translated = self::normalizePlaceholders($done[$at] ?? '');
            foreach ($found[0] as $n => $token) {
                if (substr_count($translated, '#{' . $n . '}') !== 1) {
                    return $text;
                }
                $translated = str_replace('#{' . $n . '}', $token, $translated);
            }

            return $translated;
        };
    }

    /** Google yer tutucuyu bazen boşluklu ya da tam genişlikli yazar ("# { 0 }", "＃｛0｝"): düzeltilir */
    private static function normalizePlaceholders(string $text): string
    {
        return (string) preg_replace('/[#＃]\s*[\{｛]\s*(\d+)\s*[\}｝]/u', '#{$1}', $text);
    }

    /**
     * HTML: yaprak bloklar (p, h2, li…) ayrı parça, iskelet aynen kalır.
     */
    private function planHtml(string $html, string $locale, array &$pool): \Closure
    {
        $doc = new DOMDocument();
        libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="UTF-8"><div id="root">' . $html . '</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
        libxml_clear_errors();
        $root = $doc->getElementById('root');

        $segments = [];
        $this->collect($root, $segments, root: true);
        if ($segments === []) {
            return fn () => self::localizeLinks($html, $locale);
        }

        $out = '';
        foreach ($root->childNodes as $child) {
            $out .= $doc->saveHTML($child);
        }
        $at = [];
        foreach ($segments as $segment) {
            $at[] = $this->add($pool, $segment['text']);
        }

        return function (array $done) use ($segments, $at, $out, $locale) {
            foreach ($segments as $i => $segment) {
                $out = str_replace(self::marker($i), $this->restoreOrRetry($done[$at[$i]] ?? '', $segment, $locale), $out);
            }

            return self::localizeLinks($out, $locale);
        };
    }

    /**
     * Çeviriyi HTML'e geri çevirir. Yer tutucular (satır içi etiketler) bozulduysa parça bir kez TEK BAŞINA çevrilir;
     * yine bozuksa etiketsiz çeviri kullanılır (kalın yazı / link kaybolur ama paragraf İngilizce kalmaz: site yarım
     * çeviriyi noindex yapıyor). Çeviri hiç gelmediyse İngilizcesi kalır.
     */
    private function restoreOrRetry(string $translated, array $segment, string $locale): string
    {
        if (trim($translated) !== '' && ($html = $this->restore($translated, $segment)) !== null) {
            return $html;
        }
        if ($segment['tags'] !== [] && trim($translated) !== '') {
            // bir turda en fazla birkaç tekrar: Google bir dilde etiketleri hep bozuyorsa istek sayısı patlamasın
            $again = $this->retries-- > 0 ? $this->request($segment['text'], $locale) : $translated;
            if (($html = $this->restore($again, $segment)) !== null) {
                return $html;
            }
            $plain = trim((string) preg_replace('/#\{\d+\}/', '', self::normalizePlaceholders($again)));
            if ($plain !== '') {
                return htmlspecialchars($plain, ENT_NOQUOTES);
            }
        }

        return $this->restore($segment['text'], $segment) ?? htmlspecialchars($segment['text'], ENT_NOQUOTES);
    }

    /**
     * İngilizce metindeki site içi bağlantılar (/en/... ya da https://tripspoiler.com/en/...) çeviride o dilin
     * adresine döner: Türkçe sayfadaki bağlantı /tr/... açar. Slug İngilizce kalsa da site o dilin sayfasına yönlendirir.
     */
    public static function localizeLinks(string $html, string $locale): string
    {
        if ($locale === 'en') {
            return $html;
        }

        return preg_replace(
            '~(\bhref\s*=\s*["\'])((?:https?://(?:www\.)?tripspoiler\.com)?/)en(?=/|["\'#?])~i',
            '${1}${2}' . $locale,
            $html
        ) ?? $html;
    }

    private static function marker(int $i): string
    {
        return "TSSEG{$i}TSSEG";
    }

    /**
     * Çevrilecek parçaları toplar: içinde başka blok olmayan bloklar (içi boşaltılır) ve blok dışındaki çıplak metinler.
     */
    private function collect(DOMNode $node, array &$segments, bool $root = false): void
    {
        foreach (iterator_to_array($node->childNodes) as $child) {
            if ($child instanceof DOMElement && in_array(strtolower($child->tagName), self::BLOCKS, true)) {
                if ($this->hasBlocks($child)) {
                    $this->collect($child, $segments);
                } elseif (trim($child->textContent) !== '') {
                    $inner = '';
                    foreach ($child->childNodes as $grandchild) {
                        $inner .= $child->ownerDocument->saveHTML($grandchild);
                    }
                    $child->textContent = self::marker(count($segments));
                    $segments[] = $this->placeholders($inner);
                }
            } elseif ($root && $child instanceof DOMText && trim($child->textContent) !== '') {
                $text = $child->textContent;
                $child->textContent = self::marker(count($segments));
                $segments[] = $this->placeholders(htmlspecialchars($text, ENT_NOQUOTES));
            }
        }
    }

    private function hasBlocks(DOMElement $element): bool
    {
        foreach ($element->getElementsByTagName('*') as $descendant) {
            if (in_array(strtolower($descendant->tagName), self::BLOCKS, true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Satır içi etiketleri #{n} yer tutucusuna çevirir: "Great <strong>tour</strong>" → "Great #{0}tour#{1}"
     *
     * @return array{text: string, tags: list<string>}
     */
    private function placeholders(string $inner): array
    {
        $tags = [];
        $text = '';
        foreach (preg_split('/(<[^>]+>)/', $inner, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY) as $part) {
            if (str_starts_with($part, '<')) {
                $text .= '#{' . count($tags) . '}';
                $tags[] = $part;
            } else {
                $text .= html_entity_decode($part, ENT_QUOTES | ENT_HTML5, 'UTF-8');
            }
        }

        return ['text' => $this->clean($text), 'tags' => $tags];
    }

    /**
     * Çeviriyi HTML'e geri çevirir; yer tutucular eksik/bozuksa null (çağıran yedek kullanır).
     */
    private function restore(string $translated, array $segment): ?string
    {
        $translated = self::normalizePlaceholders($translated);
        preg_match_all('/#\{(\d+)\}/', $translated, $found);
        $expected = array_keys($segment['tags']);
        $foundIds = array_map('intval', $found[1]);
        sort($foundIds);
        if ($foundIds !== $expected) {
            return null;
        }

        $html = '';
        foreach (preg_split('/(#\{\d+\})/', $translated, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY) as $part) {
            $html .= preg_match('/^#\{(\d+)\}$/', $part, $m) ? $segment['tags'][(int) $m[1]] : htmlspecialchars($part, ENT_NOQUOTES);
        }

        return $html;
    }

    /**
     * Metinleri satır satır birleştirip az istekle çevirir. Dönen satır sayısı tutmazsa (Google iki satırı birleştirdi)
     * parça ikiye bölünüp ayrı ayrı denenir; eskiden bütün satırlar tek tek gidiyordu (30 satır = 30 istek).
     *
     * @param  list<string>  $texts  (satır sonu içermez)
     * @return list<string>
     */
    private function batch(array $texts, string $locale): array
    {
        $result = [];
        $chunk = [];
        $size = 0;

        $flush = function () use (&$chunk, &$size, &$result, $locale) {
            if ($chunk !== []) {
                array_push($result, ...$this->lines($chunk, $locale));
            }
            $chunk = [];
            $size = 0;
        };

        foreach ($texts as $text) {
            $text = str_replace(["\r", "\n"], ' ', (string) $text);
            if ($chunk !== [] && $size + mb_strlen($text) + 1 > self::CHUNK) {
                $flush();
            }
            $chunk[] = $text;
            $size += mb_strlen($text) + 1;
        }
        $flush();

        return $result;
    }

    /**
     * @param  list<string>  $lines
     * @return list<string>
     */
    private function lines(array $lines, string $locale): array
    {
        $out = explode("\n", (string) $this->request(implode("\n", $lines), $locale));
        if (count($out) === count($lines)) {
            return array_map('trim', $out);
        }
        if (count($lines) === 1) {
            return [trim(implode(' ', $out))];
        }
        $half = intdiv(count($lines), 2);

        return [...$this->lines(array_slice($lines, 0, $half), $locale), ...$this->lines(array_slice($lines, $half), $locale)];
    }

    protected function request(string $text, string $locale): string
    {
        if (mb_strlen($text) > self::CHUNK) {
            // Tek parçası çok uzun metin: cümle sonlarından bölünür
            return implode(' ', array_map(fn ($part) => $this->request($part, $locale), $this->split($text)));
        }

        if (!$this->first) {
            usleep(self::PAUSE);
        }
        $this->first = false;

        // Marka adı çevrilmesin ("TripSpoiler" → "Gezi Spoyleri", "旅行剧透"…): Google'ın dokunmadığı bir işaretle korunur
        $text = preg_replace('/trip\s?spoiler/i', self::BRAND_TOKEN, $text);

        $client = $this->client ??= (new GoogleTranslate())->setSource('en')->setOptions(['timeout' => 30] + $this->httpOptions);
        $client->setTarget(self::TARGETS[$locale] ?? $locale);

        // Google "çok istek" derse (429/503, 5xx) tekrar tekrar denenmez: devre kesici açılır, toplu çeviri birkaç dakika
        // durur (App\Support\TranslationThrottle). Ağ kopması gibi tek seferlik hatada 3 sn sonra bir kez daha denenir.
        $last = null;
        foreach ([0, 3] as $wait) {
            $wait && sleep($wait);
            $this->heartbeat && ($this->heartbeat)();
            try {
                $translated = (string) $client->translate($text);

                return str_ireplace(self::BRAND_TOKEN, 'TripSpoiler', $translated);
            } catch (Throwable $e) {
                if (TranslationThrottle::isThrottle($e)) {
                    throw TranslationThrottle::trip($e);
                }
                $last = $e;
            }
        }

        throw new RuntimeException(__('Google Çeviri şu an yanıt vermiyor; birkaç dakika sonra tekrar dene.') . ' (' . $last?->getMessage() . ')', previous: $last);
    }

    /**
     * @return list<string>
     */
    private function split(string $text): array
    {
        $parts = [];
        $current = '';
        foreach (preg_split('/(?<=[.!?])\s+/u', $text) as $sentence) {
            if ($current !== '' && mb_strlen($current) + mb_strlen($sentence) + 1 > self::CHUNK) {
                $parts[] = $current;
                $current = '';
            }
            $current = trim($current . ' ' . $sentence);
        }

        return [...$parts, $current];
    }

    private function clean(string $text): string
    {
        return trim(preg_replace('/\s+/u', ' ', $text));
    }
}
