<?php

namespace App\Support;

use App\Http\Controllers\SiteSettingsController;
use App\Models\Activity;
use App\Models\Attraction;
use App\Models\Blog;
use App\Models\CityGuideSection;
use App\Models\HotelChoice;
use App\Models\PartnerLink;
use App\Services\ImageUploader;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\URL;

/**
 * Listeden hızlı kapak (blog, şehir rehberi alanı, yer, otel) ve aktivite galerisi: panelde "Kopyaladığın resmi kaydet" ya da
 * ChatGPT betiğinin (public/tripspoiler-chatgpt.user.js) kendiliğinden gönderdiği resim buradan kaydedilir.
 */
class QuickCover
{
    public const TYPES = ['blog', 'section', 'attraction', 'activity', 'partner_link', 'hotel'];

    /** Aktivite galerisi: ChatGPT'de üretilen resim sayısı (1. resim kapak, kalanlar farklı açılar) */
    public const ACTIVITY_SLOTS = 6;

    public static function find(string $type, int $id): Blog|CityGuideSection|Attraction|Activity|PartnerLink|HotelChoice
    {
        abort_unless(in_array($type, self::TYPES, true), 404);

        return match ($type) {
            'blog' => Blog::findOrFail($id),
            'section' => CityGuideSection::findOrFail($id),
            'attraction' => Attraction::findOrFail($id),
            'activity' => Activity::findOrFail($id),
            'partner_link' => PartnerLink::findOrFail($id),
            'hotel' => HotelChoice::with('city')->findOrFail($id),
        };
    }

    public static function maxKb(string $type): int
    {
        return $type === 'blog' ? 5120 : SiteSettingsController::MAX_KB;
    }

    /**
     * @param  int|null  $slot  aktivite: 1 = kapak (galerinin başına girer), diğerleri galerinin sonuna eklenir
     */
    public static function save(Blog|CityGuideSection|Attraction|Activity|PartnerLink|HotelChoice $model, UploadedFile $file, ?int $slot = null): void
    {
        ini_set('memory_limit', '512M');
        $uploader = app(ImageUploader::class)->named(ImageUploader::nameFor($model));
        if ($model instanceof Activity) {
            $data = $uploader->activity($file);
            if ($slot === 1) {
                // kapak: diğerleri bir sıra kayar, yeni resim en başa (sıra numarası eksi olamaz)
                $model->images()->increment('sort_order');
                $model->images()->create([...$data, 'sort_order' => 0]);
            } else {
                $model->images()->create([...$data, 'sort_order' => $model->images()->exists() ? ((int) $model->images()->max('sort_order')) + 1 : 0]);
            }

            return;
        }
        if ($model instanceof PartnerLink) {
            // "Aradığını bulamadın mı?" kartının arka planı
            $model->image_path = $uploader->cover($file, replace: $model->image_path);
        } elseif ($model instanceof HotelChoice) {
            // otelin kartında Stay22 fotoğrafının yerine geçen kendi resmimiz
            $model->image = $uploader->cover($file, replace: $model->image);
        } elseif ($model instanceof Blog) {
            $model->cover_path = $uploader->cover($file, replace: $model->cover_path);
            $model->cover_contain = false;
            $model->cover_crop = null;
        } elseif ($model instanceof Attraction) {
            $model->image_path = $uploader->cover($file, replace: $model->image_path);
        } else {
            $model->image_path = $uploader->section($file, $model->image_path);
        }
        $model->save();
    }

    /** Aktivitede en son eklenen resim (panel yeni resmin geldiğini adres değişince anlar) */
    public static function url(Blog|CityGuideSection|Attraction|Activity|PartnerLink|HotelChoice $model): ?string
    {
        if ($model instanceof Activity) {
            return $model->images()->reorder()->latest('id')->first()?->url('sm');
        }

        if ($model instanceof PartnerLink || $model instanceof HotelChoice) {
            return $model->imageUrl('sm');
        }

        return ImageUploader::url($model instanceof Blog ? $model->cover_path : $model->image_path, 'sm');
    }

    /** ChatGPT betiğinin resmi gönderdiği imzalı adres (giriş gerektirmez, 6 saat geçerli) */
    public static function autoUrl(string $type, int $id, ?int $slot = null): string
    {
        return URL::temporarySignedRoute('chatgpt-image.store', now()->addHours(6), ['type' => $type, 'id' => $id] + ($slot ? ['slot' => $slot] : []));
    }
}
