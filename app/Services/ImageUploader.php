<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Intervention\Image\Drivers\Gd\Driver;
use Intervention\Image\ImageManager;
use Intervention\Image\Interfaces\ImageInterface;

/**
 * Yüklenen resimleri boyutlandırıp WebP olarak "media" diskine kaydeder.
 *
 * Yol düzeni: {klasör}/{yıl}/{ay}/{rastgele}.webp — tek klasörde binlerce dosya birikmez.
 * Listelerde kullanılan küçük kopya aynı adın "-sm" ekli halidir ({rastgele}-sm.webp); url($path, 'sm') verir.
 * Kaynak: yüklenen dosya ya da ham resim verisi (ör. eski siteden indirilen).
 */
class ImageUploader
{
    /** Küçük kopyanın en geniş kenarı (liste kartları, önizlemeler) */
    public const SMALL = 640;

    private ImageManager $images;

    /** Dosya adı için anlamlı ad (named()); yoksa rastgele ad */
    private ?string $name = null;

    public function __construct()
    {
        $this->images = new ImageManager(new Driver());
    }

    /**
     * Google Görseller için anlamlı dosya adı: "hagia-sophia-istanbul-k3x9p2ab.webp" (sondaki kısa rastgele ek çakışmayı önler).
     * Kopya döner; app(ImageUploader::class) tek örnek olsa bile ad başka yüklemeye taşınmaz.
     */
    public function named(?string $name): static
    {
        $copy = clone $this;
        $copy->name = $name;

        return $copy;
    }

    /**
     * Kaydın İngilizce adı (site İngilizce yazılır; adres de İngilizce kalsın): ürün/yazı adı, yerde + şehir,
     * rehber bölümünde şehir + konu. Bulunamazsa null (rastgele ad).
     */
    public static function nameFor(?\Illuminate\Database\Eloquent\Model $model): ?string
    {
        if (!$model) {
            return null;
        }
        $en = fn (\Illuminate\Database\Eloquent\Model $m, string $field) => method_exists($m, 'getTranslation') && in_array($field, $m->translatable ?? [], true)
            ? (string) $m->getTranslation($field, 'en')
            : (string) $m->getAttribute($field);

        $city = $model->getAttribute('city_id') && method_exists($model, 'city') ? $model->city?->name : null;

        $name = match (true) {
            $model instanceof \App\Models\CityGuideSection => trim($city . ' ' . ($model->topic ? $en($model->topic, 'name') : $en($model, 'title'))),
            $model instanceof \App\Models\Blog => $en($model, 'title'),
            $model instanceof \App\Models\Attraction => trim($en($model, 'name') . ' ' . $city),
            $model instanceof \App\Models\Activity, $model instanceof \App\Models\ShopProduct => $en($model, 'name'),
            default => '',
        };

        return trim($name) !== '' ? $name : null;
    }

    /** Dosya adı (uzantısız): anlamlı ad + 8 harf, ya da eskisi gibi 20 harf rastgele */
    private function fileName(): string
    {
        $slug = $this->name ? Str::slug($this->name) : '';
        if (strlen($slug) > 60) {
            $slug = rtrim(substr($slug, 0, 60), '-');
            $slug = str_contains($slug, '-') ? substr($slug, 0, strrpos($slug, '-')) : $slug;
        }
        // varyant ekleriyle (-sm, -md, -xs, -orig) karışmasın diye rastgele ek her zaman sonda
        return $slug !== '' ? $slug . '-' . Str::lower(Str::random(8)) : Str::lower(Str::random(20));
    }

    /**
     * Logo: oranı korunur, en fazla 400x400; şeffaflık kalır.
     */
    public function logo(UploadedFile|string $file, ?string $replace = null): string
    {
        // SVG logolar olduğu gibi saklanır (vektör; her boyutta net). Betik içerenler reddedilir.
        if ($file instanceof UploadedFile && strtolower($file->getClientOriginalExtension()) === 'svg') {
            $svg = (string) file_get_contents($file->getRealPath());
            if (!str_contains($svg, '<svg') || preg_match('/<script|on\w+\s*=|javascript:|<foreignObject/i', $svg)) {
                throw \Illuminate\Validation\ValidationException::withMessages(['logo' => __('Bu SVG dosyası kullanılamaz.')]);
            }
            $path = 'partners/' . now()->format('Y/m') . '/' . Str::lower(Str::random(20)) . '.svg';
            Storage::disk('media')->put($path, $svg);
            $this->delete($replace);

            return $path;
        }

        return $this->save('partners', $this->images->read($file)->scaleDown(400, 400), 90, $replace)['path'];
    }

    /**
     * Profil resmi: ortadan kare kırpılır, 256x256.
     */
    public function avatar(UploadedFile|string $file, ?string $replace = null): string
    {
        return $this->save('avatars', $this->images->read($file)->cover(256, 256), 85, $replace)['path'];
    }

    /**
     * Aktivite görseli: en fazla 1600x1200 + küçük kopya. Ölçüler sitede yer ayırmak (zıplama olmasın) için döner.
     *
     * @return array{path: string, width: int, height: int}
     */
    public function activity(UploadedFile|string $file): array
    {
        return $this->save('activities', $this->images->read($file)->scaleDown(1600, 1200), 82, small: true);
    }

    /**
     * Mağaza ürünü görseli: aktivite görseli gibi en fazla 1600x1200 + küçük kopya.
     *
     * @return array{path: string, width: int, height: int}
     */
    public function shop(UploadedFile|string $file): array
    {
        return $this->save('shop', $this->images->read($file)->scaleDown(1600, 1200), 82, small: true);
    }

    /**
     * Blog kapak görseli: en fazla 1600x1200 + küçük kopya.
     */
    public function cover(UploadedFile|string $file, ?string $replace = null, ?int $focusY = null, ?int $zoom = null, ?int $focusX = null): string
    {
        $original = $this->images->read($file);
        $path = $this->save('blogs', self::cropWide(clone $original, $focusY, $zoom, $focusX)->scaleDown(1600, 1200), 82, $replace, small: true)['path'];
        if ($focusY !== null) {
            // orijinal saklanır: panelde tekrar açınca ayarlar (Tamamı-Yakın, Sol-Sağ, Üst-Alt) yine çalışsın, kesim ondan yapılsın
            Storage::disk('media')->put(self::variant($path, 'orig'), (string) $original->scaleDown(2400, 2400)->toWebp(85));
        }

        return $path;
    }

    /** Kapağın saklanan orijinali (yoksa null) */
    public static function originalOf(?string $path): ?string
    {
        return $path && Storage::disk('media')->exists($orig = self::variant($path, 'orig')) ? $orig : null;
    }

    /**
     * Kapağı ayarlara göre yeniden yapar: kaynak saklanan orijinal (yoksa kapağın kendisi). Yeni yol döner.
     */
    public function recropCover(string $path, int $focusY, ?int $zoom = null, ?int $focusX = null): string
    {
        $disk = Storage::disk('media');
        $source = self::originalOf($path) ?? $path;
        if (!$disk->exists($source)) {
            return $path;
        }

        return $this->cover($disk->get($source), $path, $focusY, $zoom, $focusX);
    }

    public static function isTall(ImageInterface $image): bool
    {
        return $image->height() > $image->width() * 9 / 16 * 1.02;
    }

    /**
     * 16:9 kapakta resmin kapladığı boyut (px, 1600x900 tuval üzerinde).
     * $zoom: 0 = resmin tamamı görünür (sığdır), 100 = alanı doldurur (taşan kısım kesilir).
     *
     * @return array{0: int, 1: int}
     */
    public static function placedSize(int $w, int $h, int $zoom): array
    {
        $fit = min(1600 / $w, 900 / $h);
        $fill = max(1600 / $w, 900 / $h);
        $scale = $fit + ($fill - $fit) * max(0, min(100, $zoom)) / 100;

        return [(int) round($w * $scale), (int) round($h * $scale)];
    }

    /** Kapakta bulanık dolgu var mı (resim alanı doldurmuyor): sitede blog üstünde kapağın tamamı gösterilir */
    public static function hasFiller(string $originalPath, int $zoom): bool
    {
        [$w, $h] = @getimagesize(Storage::disk('media')->path($originalPath)) ?: [0, 0];
        if (!$w || !$h) {
            return false;
        }
        [$dw, $dh] = self::placedSize($w, $h, $zoom);

        return $dw < 1590 || $dh < 895;
    }

    /**
     * Resmi 16:9 (1600x900) kapağa yerleştirir; boş kalan yerleri aynı resmin bulanık hali doldurur.
     * $zoom: 0 = tamamı görünür, 100 = alanı doldurur. $focusX / $focusY: resim nerede dursun (0 = sol/üst, 100 = sağ/alt).
     * $focusY null ise resim olduğu gibi kalır (eski davranış). Önizleme aynı hesabı yapar (resources/js/image-upload.js).
     */
    public static function cropWide(ImageInterface $image, ?int $focusY, ?int $zoom = null, ?int $focusX = null): ImageInterface
    {
        if ($focusY === null) {
            return $image;
        }
        $focusY = max(0, min(100, $focusY));
        $focusX = max(0, min(100, $focusX ?? 50));
        [$cw, $ch] = [1600, 900];
        [$dispW, $dispH] = self::placedSize($image->width(), $image->height(), $zoom ?? (self::isTall($image) ? 0 : 100));

        $front = (clone $image)->resize($dispW, $dispH);
        // bulanık arka plan: küçültüp bulanıklaştırıp büyütmek hem hızlı hem yumuşak
        $canvas = (clone $image)->cover(320, 180)->blur(40)->resize($cw, $ch)->blur(15)->brightness(-8);

        return $canvas->place($front, 'top-left', (int) round(($cw - $dispW) * $focusX / 100), (int) round(($ch - $dispH) * $focusY / 100));
    }

    /**
     * Blogun ek resmi (yazının üstündeki slider): en fazla 1600x1600 + küçük kopya.
     *
     * @return array{path: string, width: int, height: int}
     */
    public function blogImage(UploadedFile|string $file): array
    {
        return $this->save('blogs', $this->images->read($file)->scaleDown(1600, 1600), 82, small: true);
    }

    /**
     * Yazı içi görsel (editörden eklenen): en fazla 1200 genişlik.
     *
     * @return array{path: string, width: int, height: int}
     */
    public function content(UploadedFile|string $file): array
    {
        return $this->save('content', $this->images->read($file)->scaleDown(1200, 1600), 82);
    }

    /**
     * Özellik kartı ikonu. SVG olduğu gibi (güvenlik için betik içerenler reddedilir), PNG/WebP en fazla 256 px WebP.
     * Sitede ikonun sadece şekli kullanılır (CSS mask), renk otomatik beyaz olur.
     */
    public function icon(UploadedFile $file, ?string $replace = null): string
    {
        if (in_array($file->getMimeType(), ['image/svg+xml', 'image/svg'], true) || strtolower($file->getClientOriginalExtension()) === 'svg') {
            $svg = (string) file_get_contents($file->getRealPath());
            if (!str_contains($svg, '<svg') || preg_match('/<script|on\w+\s*=|javascript:|<foreignObject/i', $svg)) {
                throw new \InvalidArgumentException(__('Bu SVG dosyası kullanılamaz.'));
            }
            $path = 'icons/' . now()->format('Y/m') . '/' . Str::lower(Str::random(20)) . '.svg';
            Storage::disk('media')->put($path, $svg);
            $this->delete($replace);

            return $path;
        }

        return $this->save('icons', $this->images->read($file)->scaleDown(256, 256), 90, $replace)['path'];
    }

    /**
     * Anasayfa bölüm resmi (ör. Şehirler çağrısı): en fazla 2000x1400 + küçük kopya.
     */
    public function section(UploadedFile|string $file, ?string $replace = null): string
    {
        return $this->save('sections', $this->images->read($file)->scaleDown(2000, 1400), 80, $replace, small: true)['path'];
    }

    /**
     * Anasayfa hero görseli (masaüstü): en fazla 2560x1440 + 1920 ("-md") ve 1280 ("-sm") kopyaları.
     * Site, ziyaretçinin ekranına uygun olanı srcset ile seçer.
     */
    public function hero(UploadedFile|string $file, ?string $replace = null): string
    {
        $image = $this->images->read($file)->scaleDown(2560, 1440);
        $saved = $this->save('hero', $image, 80, $replace, small: false);

        $disk = Storage::disk('media');
        $disk->put(self::variant($saved['path'], 'md'), (string) (clone $image)->scaleDown(1920, 1920)->toWebp(80));
        $disk->put(self::variant($saved['path'], 'sm'), (string) (clone $image)->scaleDown(1280, 1280)->toWebp(78));
        self::heroXs($saved['path'], $image);

        return $saved['path'];
    }

    /**
     * Telefon için en küçük hero kopyası ("-xs", 828px): telefonda sayfanın en büyük öğesi bu görsel; 1280'lik kopya
     * (~100 KB) yerine ~40 KB iner. Hazır olduğu Setting hero_image_xs ile siteye bildirilir (site sadece o zaman kullanır).
     */
    public static function heroXs(string $path, ?\Intervention\Image\Interfaces\ImageInterface $image = null): void
    {
        $disk = Storage::disk('media');
        $image ??= (new ImageManager(new Driver()))->read($disk->get($path));
        $disk->put(self::variant($path, 'xs'), (string) (clone $image)->scaleDown(828, 828)->toWebp(74));
    }

    /**
     * Anasayfa hero görseli (telefon, dikey): en fazla 1080x1920.
     */
    public function heroMobile(UploadedFile|string $file, ?string $replace = null): string
    {
        return $this->save('hero', $this->images->read($file)->scaleDown(1080, 1920), 80, $replace)['path'];
    }

    /**
     * Dosyayı (ve küçük/orta kopyalarını) çöp kutusuna taşır: 30 gün geri alınabilir (App\Support\MediaTrash).
     * Veritabanı işlemi içindeyse işlem başarıyla bitince taşır.
     */
    public function delete(?string $path): void
    {
        if ($path) {
            DB::afterCommit(fn () => \App\Support\MediaTrash::trash(self::files($path)));
        }
    }

    /**
     * @param  'sm'|'md'|'xs'|null  $size  küçük kopya "sm", orta kopya "md" ve telefon kopyası "xs" (sadece hero)
     */
    public static function url(?string $path, ?string $size = null): ?string
    {
        return $path ? Storage::disk('media')->url($size ? self::variant($path, $size) : $path) : null;
    }

    /**
     * Media diskinin kök adresi (sonunda / ile); içerikteki görsellerin bize ait olduğunu anlamak için.
     */
    public static function baseUrl(): string
    {
        return rtrim(Storage::disk('media')->url(''), '/') . '/';
    }

    /**
     * Bir resim yolunun diskteki tüm dosyaları (asıl + küçük ve orta kopya; olmayanlar yok sayılır).
     *
     * @return list<string>
     */
    public static function files(string $path): array
    {
        return [$path, self::variant($path, 'sm'), self::variant($path, 'md'), self::variant($path, 'xs'), self::variant($path, 'orig')];
    }

    private static function variant(string $path, string $size): string
    {
        return preg_replace('/\.webp$/', "-{$size}.webp", $path);
    }

    /**
     * @return array{path: string, width: int, height: int}
     */
    private function save(string $folder, ImageInterface $image, int $quality, ?string $replace = null, bool $small = false): array
    {
        $path = $folder . '/' . now()->format('Y/m') . '/' . $this->fileName() . '.webp';
        $disk = Storage::disk('media');

        $disk->put($path, (string) $image->toWebp($quality));
        if ($small) {
            $disk->put(self::variant($path, 'sm'), (string) (clone $image)->scaleDown(self::SMALL, self::SMALL)->toWebp(78));
        }
        $this->delete($replace);

        return ['path' => $path, 'width' => $image->width(), 'height' => $image->height()];
    }
}
