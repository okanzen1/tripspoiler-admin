<?php

namespace App\Services\Social;

use Intervention\Image\Drivers\Gd\Driver;
use Intervention\Image\ImageManager;
use Intervention\Image\Interfaces\ImageInterface;
use RuntimeException;

/**
 * Instagram / TikTok için 1080x1350 (4:5) paylaşım görseli üretir. Kurallar:
 *  - Fotoğraf ASLA esnetilmez (en-boy oranı korunur).
 *  - Kırpma kontrollüdür: yalnızca kaynak 4:5'e çok yakınsa ve kırpılacak pay küçükse (auto: en fazla %12, cover: en fazla %25)
 *    odak noktasına göre kırpılır; aksi halde fotoğrafın tamamı görünür ve boşluk aynı fotoğrafın bulanık,
 *    koyulaştırılmış hali (arka plan) ile dolar; kenarlarda güvenli boşluk kalır.
 *  - Marka: "TripSpoiler" yazısı (sitenin yazı tipi Plus Jakarta Sans). Tavşan logosu KULLANILMAZ.
 *  - Düzen "titled": altta koyu şerit üzerinde başlık + marka; "clean": sadece fotoğraf + köşede marka.
 * Çıktı: sRGB JPEG (kalite 88), metadata'sız.
 */
class SocialImageMaker
{
    public const WIDTH = 1080;

    public const HEIGHT = 1350;

    public const LAYOUTS = ['titled', 'clean'];

    public const FITS = ['auto', 'contain', 'cover'];

    /** Otomatik modda izin verilen en fazla kırpma payı (bir kenarda, oran) */
    private const AUTO_CROP = 0.12;

    private const COVER_CROP = 0.25;

    /** Kaynak bundan fazla büyütülmez (bulanık görünür) */
    private const MAX_UPSCALE = 2.0;

    private const MARGIN = 56;

    private const ACCENT = [230, 72, 63];

    private ImageManager $images;

    private string $font;

    public function __construct()
    {
        $this->images = new ImageManager(new Driver());
        $this->font = resource_path('fonts/PlusJakartaSans.ttf');
    }

    /**
     * @param  int  $focusY  dikey odak (0 = üst, 50 = orta, 100 = alt), kırpma gerekirse
     * @return array{jpeg: string, notes: list<string>, fit_used: string, crop_percent: float, upscale: float}
     */
    public function make(string $source, string $layout = 'titled', ?string $headline = null, string $fit = 'auto', int $focusY = 50, int $focusX = 50): array
    {
        if (!function_exists('imagettftext')) {
            throw new RuntimeException('The server cannot render text (GD FreeType is missing).');
        }
        if (!in_array($layout, self::LAYOUTS, true) || !in_array($fit, self::FITS, true)) {
            throw new RuntimeException('Unknown layout or fit.');
        }
        $notes = [];
        $headline = self::cleanText((string) $headline);
        if ($layout === 'titled' && $headline === '') {
            throw new RuntimeException('A headline is needed for the "titled" layout.');
        }

        $photo = $this->images->read($source);
        $srcW = $photo->width();
        $srcH = $photo->height();

        $canvas = $this->background($photo);

        // Başlık şeridi (önce ölçülür: fotoğraf alanı ona göre belirlenir)
        $band = $layout === 'titled' ? $this->measureBand($headline) : null;
        $bandHeight = $band['height'] ?? 0;

        // Fotoğraf alanı
        if ($layout === 'titled') {
            $area = ['x' => self::MARGIN, 'y' => self::MARGIN, 'w' => self::WIDTH - 2 * self::MARGIN, 'h' => self::HEIGHT - $bandHeight - self::MARGIN - 28];
        } else {
            $area = ['x' => self::MARGIN, 'y' => self::MARGIN, 'w' => self::WIDTH - 2 * self::MARGIN, 'h' => self::HEIGHT - 2 * self::MARGIN - 40];
        }

        // Alanı tamamen doldurmak için gereken kırpma payı
        $coverScale = max($area['w'] / $srcW, $area['h'] / $srcH);
        $cropPercent = 1 - min(($area['w'] / $coverScale) / $srcW, ($area['h'] / $coverScale) / $srcH);
        $limit = $fit === 'cover' ? self::COVER_CROP : ($fit === 'auto' ? self::AUTO_CROP : -1);
        $useCover = $fit !== 'contain' && $cropPercent <= $limit;
        if ($fit === 'cover' && !$useCover) {
            $notes[] = sprintf('Cover would crop %.0f%% of the photo (limit 25%%); the whole photo is shown instead.', $cropPercent * 100);
        }

        // "clean" + kırpmasız doldurulabiliyorsa fotoğraf kenardan kenara (tam sayfa) olur
        if ($useCover && $layout === 'clean') {
            $area = ['x' => 0, 'y' => 0, 'w' => self::WIDTH, 'h' => self::HEIGHT];
            $coverScale = max($area['w'] / $srcW, $area['h'] / $srcH);
            $cropPercent = 1 - min(($area['w'] / $coverScale) / $srcW, ($area['h'] / $coverScale) / $srcH);
            if ($cropPercent > $limit) {
                $area = ['x' => self::MARGIN, 'y' => self::MARGIN, 'w' => self::WIDTH - 2 * self::MARGIN, 'h' => self::HEIGHT - 2 * self::MARGIN - 40];
                $coverScale = max($area['w'] / $srcW, $area['h'] / $srcH);
                $cropPercent = 1 - min(($area['w'] / $coverScale) / $srcW, ($area['h'] / $coverScale) / $srcH);
            }
        }

        if ($useCover) {
            $scale = $coverScale;
            $this->assertScale($scale, $notes);
            $cropW = (int) round($area['w'] / $scale);
            $cropH = (int) round($area['h'] / $scale);
            $offX = (int) round(($srcW - $cropW) * max(0, min(100, $focusX)) / 100);
            $offY = (int) round(($srcH - $cropH) * max(0, min(100, $focusY)) / 100);
            $fitted = (clone $photo)->crop($cropW, $cropH, $offX, $offY)->resize($area['w'], $area['h']);
            $canvas->place($fitted, 'top-left', $area['x'], $area['y']);
            $usedFit = 'cover';
        } else {
            $scale = min($area['w'] / $srcW, $area['h'] / $srcH);
            $this->assertScale($scale, $notes);
            $w = (int) round($srcW * $scale);
            $h = (int) round($srcH * $scale);
            $fitted = (clone $photo)->resize($w, $h);
            // ince gölge: fotoğrafı arka plandan ayırır
            $this->shadow($canvas, $area['x'] + intdiv($area['w'] - $w, 2), $area['y'] + intdiv($area['h'] - $h, 2), $w, $h);
            $canvas->place($fitted, 'top-left', $area['x'] + intdiv($area['w'] - $w, 2), $area['y'] + intdiv($area['h'] - $h, 2));
            $cropPercent = 0.0;
            $usedFit = 'contain';
        }

        $gd = $canvas->core()->native();
        if ($layout === 'titled') {
            $this->drawBand($gd, $band);
        } else {
            $this->drawCornerBrand($gd);
        }

        $jpeg = (string) $canvas->toJpeg(quality: 88, progressive: true, strip: true);

        return ['jpeg' => $jpeg, 'notes' => $notes, 'fit_used' => $usedFit, 'crop_percent' => round($cropPercent * 100, 1), 'upscale' => round(max(1, $scale), 2)];
    }

    /** Yüklenen görseli saklamak için normalleştirir: oran korunur, en uzun kenar en fazla 2160, JPEG */
    public function normalize(string $source): array
    {
        $image = $this->images->read($source)->scaleDown(2160, 2160);

        return ['jpeg' => (string) $image->toJpeg(quality: 90, progressive: true, strip: true), 'width' => $image->width(), 'height' => $image->height()];
    }

    public static function cleanText(string $text): string
    {
        $text = html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        // yazı tipinde olmayan emoji / semboller çıkarılır (kutucuk görünmesin)
        $text = preg_replace('/[\x{1F000}-\x{1FAFF}\x{2600}-\x{27BF}\x{FE0F}\x{200D}\x{E000}-\x{F8FF}]/u', '', $text) ?? '';
        $text = trim(preg_replace('/\s+/u', ' ', $text) ?? '');

        return mb_substr($text, 0, 160);
    }

    private function assertScale(float $scale, array &$notes): void
    {
        if ($scale > self::MAX_UPSCALE) {
            throw new RuntimeException(sprintf('The source image is too small for a sharp 1080x1350 post (it would need %.1fx enlargement, max 2x). Use a larger image.', $scale));
        }
        if ($scale > 1.3) {
            $notes[] = sprintf('The photo was enlarged %.1fx; it may look slightly soft.', $scale);
        }
    }

    /** Arka plan: fotoğrafın 4:5 kırpılmış, bulanıklaştırılmış ve koyulaştırılmış hali */
    private function background(ImageInterface $photo): ImageInterface
    {
        $small = (clone $photo)->cover(216, 270)->blur(6)->brightness(-28);

        return $small->resize(self::WIDTH, self::HEIGHT)->blur(4);
    }

    private function shadow(ImageInterface $canvas, int $x, int $y, int $w, int $h): void
    {
        $gd = $canvas->core()->native();
        imagealphablending($gd, true);
        for ($i = 14; $i >= 1; $i--) {
            $alpha = 127 - (int) round(4 * (15 - $i) / 2); // dışta çok şeffaf, içe doğru koyulaşır
            $color = imagecolorallocatealpha($gd, 0, 0, 0, max(90, $alpha));
            imagefilledrectangle($gd, $x - $i, $y - $i + 6, $x + $w + $i, $y + $h + $i + 6, $color);
        }
    }

    /**
     * Başlığı satırlara böler; yazı boyutunu 3 satıra sığacak şekilde küçültür.
     *
     * @return array{lines: list<string>, size: int, height: int, lineHeight: int}
     */
    private function measureBand(string $headline): array
    {
        $maxWidth = self::WIDTH - 2 * 64;
        $size = 44;
        $lines = [];
        foreach ([60, 56, 52, 48, 44] as $size) {
            $lines = $this->wrap($headline, $size, $maxWidth);
            if (count($lines) <= 3) {
                break;
            }
        }
        if (count($lines) > 3) {
            $lines = array_slice($lines, 0, 3);
            // son satır kelime sınırından kısaltılır (kelime ortasından kesilmez)
            $words = explode(' ', $lines[2]);
            do {
                $last = rtrim(implode(' ', $words), ' ,.;:-–') . '…';
                array_pop($words);
            } while ($words !== [] && $this->textWidth($last, $size) > $maxWidth);
            $lines[2] = $last;
        }
        // GD yazı boyutu punto (96 dpi'da 1 pt = 1,333 px); satır aralığı yazı yüksekliğinin ~1,15 katı
        $lineHeight = (int) round($size * 1.333 * 1.15);
        // üst boşluk + marka satırı + boşluk + başlık satırları + alt boşluk
        $height = 60 + 30 + 26 + count($lines) * $lineHeight + 56;

        return ['lines' => $lines, 'size' => $size, 'height' => $height, 'lineHeight' => $lineHeight];
    }

    /** @return list<string> */
    private function wrap(string $text, int $size, int $maxWidth): array
    {
        $lines = [];
        $line = '';
        foreach (explode(' ', $text) as $word) {
            $try = $line === '' ? $word : "{$line} {$word}";
            if ($line !== '' && $this->textWidth($try, $size) > $maxWidth) {
                $lines[] = $line;
                $line = $word;
            } else {
                $line = $try;
            }
        }
        if ($line !== '') {
            $lines[] = $line;
        }

        return $lines;
    }

    private function textWidth(string $text, int $size, int $spacing = 0): int
    {
        $box = imagettfbbox($size, 0, $this->font, $text);

        return (int) (abs($box[2] - $box[0]) + $spacing * max(0, mb_strlen($text) - 1) + round($size * 0.03));
    }

    /** @param array{lines: list<string>, size: int, height: int, lineHeight: int} $band */
    private function drawBand(\GdImage $gd, array $band): void
    {
        imagealphablending($gd, true);
        $top = self::HEIGHT - $band['height'];
        // yumuşak geçiş (120 px) + koyu şerit
        for ($i = 0; $i < 120; $i++) {
            $alpha = 127 - (int) round(127 * 0.9 * ($i / 120));
            $color = imagecolorallocatealpha($gd, 8, 14, 28, $alpha);
            imageline($gd, 0, $top - 120 + $i, self::WIDTH, $top - 120 + $i, $color);
        }
        imagefilledrectangle($gd, 0, $top, self::WIDTH, self::HEIGHT, imagecolorallocatealpha($gd, 8, 14, 28, 13));

        // marka satırı: kırmızı kısa çizgi + "TRIPSPOILER"
        $y = $top + 60;
        imagefilledrectangle($gd, 64, $y - 4, 64 + 44, $y + 2, imagecolorallocate($gd, ...self::ACCENT));
        $this->spaced($gd, 'TRIPSPOILER', 22, 64 + 60, $y + 8, imagecolorallocate($gd, 255, 255, 255), 5, bold: true);

        // başlık
        $white = imagecolorallocate($gd, 255, 255, 255);
        $baseline = $y + 26 + (int) round($band['size'] * 1.333);
        foreach ($band['lines'] as $line) {
            $this->bold($gd, $band['size'], 64, $baseline, $white, $line);
            $baseline += $band['lineHeight'];
        }
    }

    private function drawCornerBrand(\GdImage $gd): void
    {
        imagealphablending($gd, true);
        // altta hafif koyu geçiş: yazı her fotoğrafta okunur
        for ($i = 0; $i < 170; $i++) {
            $alpha = 127 - (int) round(127 * 0.6 * ($i / 170));
            imageline($gd, 0, self::HEIGHT - 170 + $i, self::WIDTH, self::HEIGHT - 170 + $i, imagecolorallocatealpha($gd, 0, 0, 0, $alpha));
        }
        $text = 'TRIPSPOILER';
        $size = 26;
        $width = $this->textWidth($text, $size, 6);
        $x = self::WIDTH - 64 - $width;
        $y = self::HEIGHT - 58;
        imagefilledrectangle($gd, $x - 60, $y - 13, $x - 18, $y - 7, imagecolorallocate($gd, ...self::ACCENT));
        $this->spaced($gd, $text, $size, $x, $y, imagecolorallocate($gd, 255, 255, 255), 6, bold: true);
    }

    /** Kalın yazı: tek ağırlıklı (değişken) yazı tipinde metin birkaç piksel kaydırılarak basılır */
    private function bold(\GdImage $gd, int $size, int $x, int $y, int $color, string $text): void
    {
        $steps = max(1, (int) round($size * 0.045));
        for ($dx = 0; $dx <= $steps; $dx++) {
            imagettftext($gd, $size, 0, $x + $dx, $y, $color, $this->font, $text);
        }
    }

    private function spaced(\GdImage $gd, string $text, int $size, int $x, int $y, int $color, int $spacing, bool $bold = false): void
    {
        foreach (mb_str_split($text) as $char) {
            $bold ? $this->bold($gd, $size, $x, $y, $color, $char) : imagettftext($gd, $size, 0, $x, $y, $color, $this->font, $char);
            $box = imagettfbbox($size, 0, $this->font, $char);
            $x += abs($box[2] - $box[0]) + $spacing;
        }
    }
}
