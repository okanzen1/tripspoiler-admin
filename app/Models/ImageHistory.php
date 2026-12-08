<?php

namespace App\Models;

use App\Models\Setting;
use App\Services\ImageUploader;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;

/**
 * Banner resim geçmişi (anasayfa hero'su + sayfa bannerları). Bir alana yüklenen / o alanda kullanılan her resim kaydedilir;
 * değiştirilen ya da kaldırılan resim silinmez, panelde "Önceki resimler" altında durur ve "Bunu kullan" ile geri seçilir.
 *
 * Alan (slot) adları: "hero", "hero_mobile", "banner:{sayfa}:{şehir id | 0}" ve telefon için sonuna ":mobile".
 */
class ImageHistory extends Model
{
    protected $table = 'image_history';

    protected $fillable = ['slot', 'path'];

    public static function bannerSlot(string $pageKey, ?int $cityId, bool $mobile = false): string
    {
        return 'banner:' . $pageKey . ':' . ($cityId ?: 0) . ($mobile ? ':mobile' : '');
    }

    /** Resmi bu alanın geçmişine ekler (zaten varsa en yeniye taşır) */
    public static function remember(string $slot, ?string $path): void
    {
        if (blank($path)) {
            return;
        }
        $item = static::firstOrNew(['slot' => $slot, 'path' => $path]);
        $item->exists ? $item->touch() : $item->save();
    }

    /**
     * Alanın önceki resimleri (şu an kullanılan hariç, dosyası duranlar), en yenisi önce.
     *
     * @return Collection<int, static>
     */
    public static function previous(string $slot, ?string $current): Collection
    {
        $disk = Storage::disk('media');

        return static::where('slot', $slot)
            ->when($current, fn ($q) => $q->where('path', '!=', $current))
            ->latest('updated_at')->latest('id')->limit(30)->get()
            ->filter(fn (self $item) => $disk->exists($item->path))->values();
    }

    public function isMobile(): bool
    {
        return $this->slot === 'hero_mobile' || str_ends_with($this->slot, ':mobile');
    }

    /** Küçük önizleme adresi (masaüstü resimlerinin küçük kopyası varsa o) */
    public function thumbUrl(): string
    {
        $small = preg_replace('/\.webp$/', '-sm.webp', $this->path);

        return ImageUploader::url(!$this->isMobile() && Storage::disk('media')->exists($small) ? $small : $this->path);
    }

    /** Bu resmi alanında yeniden kullanır; o an kullanılan resim de geçmişte kalır (hiçbir dosya silinmez) */
    public function apply(): void
    {
        if ($this->slot === 'hero' || $this->slot === 'hero_mobile') {
            $key = $this->slot === 'hero' ? 'hero_image' : 'hero_image_mobile';
            static::remember($this->slot, Setting::get($key));
            Setting::put($key, $this->path);
            if ($this->slot === 'hero') {
                // telefon kopyası (-xs) eski resimlerde olmayabilir: yoksa üretilir, site srcset'e ekler
                if (!Storage::disk('media')->exists(preg_replace('/\.webp$/', '-xs.webp', $this->path))) {
                    ImageUploader::heroXs($this->path);
                }
                Setting::put('hero_image_xs', $this->path);
            }
        } elseif (preg_match('/^banner:([a-z_-]+):(\d+)(:mobile)?$/', $this->slot, $m)) {
            $banner = PageBanner::firstOrNew(['page_key' => $m[1], 'city_id' => (int) $m[2] ?: null]);
            $field = !empty($m[3]) ? 'image_mobile' : 'image';
            static::remember($this->slot, $banner->{$field});
            $banner->{$field} = $this->path;
            $banner->focus ??= 50;
            $banner->save();
        } else {
            throw new \RuntimeException('Unknown image slot.');
        }

        $this->touch();
    }
}
