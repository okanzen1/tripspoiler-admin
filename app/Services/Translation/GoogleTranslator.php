<?php

namespace App\Services\Translation;

use DOMDocument;
use DOMElement;
use DOMNode;
use DOMText;
use RuntimeException;
use Stichoza\GoogleTranslate\GoogleTranslate;
use Throwable;

/**
 * Ücretsiz Google Çeviri (anahtar / kota yok). Eski sistemdeki hatalar burada çözülür:
 * - HTML'e dokunulmaz: her paragraf/başlık/madde ayrı çevrilir, içindeki <strong>, <a href> gibi etiketler
 *   yer tutucuyla (#{0}) korunur; link adresleri ve görseller hiç çeviriye gitmez.
 * - Kısa metinler tek istekte toplu gönderilir, istekler arasında beklenir (Google engellemesin).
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

    private bool $first = true;

    /** Her istekte çağrılır (arka plandaki çeviri "hâlâ çalışıyorum" desin diye) */
    public ?\Closure $heartbeat = null;

    /**
     * Metinleri İngilizceden çevirir; sıra korunur, boş metin boş kalır.
     *
     * @param  list<string>  $texts
     * @return list<string>
     */
    public function translate(array $texts, string $locale, bool $html = false): array
    {
        return array_map(fn ($text) => trim((string) $text) === '' ? '' : ($html ? $this->html($text, $locale) : $this->plain($text, $locale)), $texts);
    }

    /**
     * Düz metin. ":city" gibi yer tutucular çevrilmesin diye #{n} ile korunur ("Things to do in :city");
     * Google onları bozarsa İngilizcesi kalır (":şehir" sitede şehir adına dönüşmez).
     */
    private function plain(string $text, string $locale): string
    {
        // Çok satırlı metin (ör. "- " ile başlayan maddeler): satırlar ayrı ayrı çevrilir, satır sonları ve
        // madde işaretleri aynen kalır (yoksa Google hepsini tek paragrafa çevirir)
        if (preg_match('/\R/u', trim($text))) {
            return $this->lines($text, $locale);
        }

        $pattern = '/(?<![\w:]):[a-z][a-z_]*/';
        if (!preg_match_all($pattern, $text, $found)) {
            return $this->batch([$this->clean($text)], $locale)[0];
        }

        $i = 0;
        $masked = preg_replace_callback($pattern, function () use (&$i) {
            return '#{' . $i++ . '}';
        }, $text);
        $translated = preg_replace('/#\s*\{\s*(\d+)\s*\}/u', '#{$1}', $this->batch([$this->clean($masked)], $locale)[0]);

        foreach ($found[0] as $n => $token) {
            if (substr_count($translated, '#{' . $n . '}') !== 1) {
                return $text;
            }
            $translated = str_replace('#{' . $n . '}', $token, $translated);
        }

        return $translated;
    }

    /** Her satır kendi başına çevrilir; boş satırlar ve satır başındaki "- " / "• " işaretleri korunur */
    private function lines(string $text, string $locale): string
    {
        $rows = preg_split('/\R/u', trim($text));
        $parts = array_map(fn ($row) => preg_match('/^(\s*(?:[-•*]\s+)?)(.*)$/u', $row, $m) ? [$m[1], trim($m[2])] : ['', trim($row)], $rows);

        // Yer tutucusu (":city") olmayan satırlar tek istekte, olanlar tek tek (korunarak)
        $simple = array_filter($parts, fn ($p) => $p[1] !== '' && !preg_match('/(?<![\w:]):[a-z][a-z_]*/', $p[1]));
        $done = $simple ? array_combine(array_keys($simple), $this->batch(array_map(fn ($p) => $this->clean($p[1]), $simple), $locale)) : [];

        return implode("\n", array_map(function ($p, $i) use ($done, $locale) {
            if ($p[1] === '') {
                return rtrim($p[0]);
            }

            return $p[0] . ($done[$i] ?? $this->plain($p[1], $locale));
        }, $parts, array_keys($parts)));
    }

    /**
     * HTML: yaprak bloklar (p, h2, li…) ayrı ayrı çevrilir, iskelet aynen kalır.
     */
    private function html(string $html, string $locale): string
    {
        $doc = new DOMDocument();
        libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="UTF-8"><div id="root">' . $html . '</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
        libxml_clear_errors();
        $root = $doc->getElementById('root');

        $segments = [];
        $this->collect($root, $segments, root: true);
        if ($segments === []) {
            return self::localizeLinks($html, $locale);
        }

        $translated = $this->batch(array_map(fn ($segment) => $segment['text'], $segments), $locale);

        $out = '';
        foreach ($root->childNodes as $child) {
            $out .= $doc->saveHTML($child);
        }

        // İşaretlerin yerine çeviri (yer tutucular bozulduysa o parçanın aslı kalır)
        foreach ($segments as $i => $segment) {
            $out = str_replace(self::marker($i), $this->restore($translated[$i], $segment) ?? $this->restore($segment['text'], $segment), $out);
        }

        return self::localizeLinks($out, $locale);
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
        $translated = preg_replace('/#\s*\{\s*(\d+)\s*\}/u', '#{$1}', $translated);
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
     * Metinleri satır satır birleştirip az istekle çevirir; satır sayısı tutmazsa tek tek çevirir.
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
            if ($chunk === []) {
                return;
            }
            $lines = explode("\n", (string) $this->request(implode("\n", $chunk), $locale));
            if (count($lines) !== count($chunk)) {
                $lines = array_map(fn ($text) => (string) $this->request($text, $locale), $chunk);
            }
            array_push($result, ...array_map('trim', $lines));
            $chunk = [];
            $size = 0;
        };

        foreach ($texts as $text) {
            if ($chunk !== [] && $size + mb_strlen($text) + 1 > self::CHUNK) {
                $flush();
            }
            $chunk[] = $text;
            $size += mb_strlen($text) + 1;
        }
        $flush();

        return $result;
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

        $client = $this->client ??= (new GoogleTranslate())->setSource('en')->setOptions(['timeout' => 30]);
        $client->setTarget(self::TARGETS[$locale] ?? $locale);

        // Google çok sık istekte kısa süre engel koyar: sabırla tekrar dene
        foreach ([0, 3, 10, 30] as $wait) {
            sleep($wait);
            $this->heartbeat && ($this->heartbeat)();
            try {
                return str_ireplace(self::BRAND_TOKEN, 'TripSpoiler', (string) $client->translate($text));
            } catch (Throwable $e) {
                $last = $e;
            }
        }

        throw new RuntimeException(__('Google Çeviri şu an yanıt vermiyor (çok sık istek olabilir); birkaç dakika sonra tekrar dene.'), previous: $last);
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
