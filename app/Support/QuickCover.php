<?php

namespace App\Support;

use App\Http\Controllers\SiteSettingsController;
use App\Models\Activity;
use App\Models\Attraction;
use App\Models\Blog;
use App\Models\CityGuideSection;
use App\Services\ImageUploader;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\URL;

/**
 * Listeden hızlı kapak (blog, şehir rehberi alanı, yer) ve aktivite galerisi: panelde "Kopyaladığın resmi kaydet" ya da
 * ChatGPT betiğinin (public/tripspoiler-chatgpt.user.js) kendiliğinden gönderdiği resim buradan kaydedilir.
 */
class QuickCover
{
    public const TYPES = ['blog', 'section', 'attraction', 'activity'];

    /** Aktivite galerisi: ChatGPT'de üretilen resim sayısı (1. resim kapak, kalanlar farklı açılar) */
    public const ACTIVITY_SLOTS = 6;

    public static function find(string $type, int $id): Blog|CityGuideSection|Attraction|Activity
    {
        abort_unless(in_array($type, self::TYPES, true), 404);

        return match ($type) {
            'blog' => Blog::findOrFail($id),
            'section' => CityGuideSection::findOrFail($id),
            'attraction' => Attraction::findOrFail($id),
            'activity' => Activity::findOrFail($id),
        };
    }

    public static function maxKb(string $type): int
    {
        return $type === 'blog' ? 5120 : SiteSettingsController::MAX_KB;
    }

    /**
     * @param  int|null  $slot  aktivite: 1 = kapak (galerinin başına girer), diğerleri galerinin sonuna eklenir
     */
    public static function save(Blog|CityGuideSection|Attraction|Activity $model, UploadedFile $file, ?int $slot = null): void
    {
        ini_set('memory_limit', '512M');
        $uploader = app(ImageUploader::class);
        if ($model instanceof Activity) {
            $data = $uploader->activity($file);
            if ($slot === 1) {
                // kapak: diğerleri bir sıra kayar, yeni resim en başa (sıra numarası eksi olamaz)
                $model->images()->increment('sort_order');
                $model->images()->create([...$data, 'sort_order' => 0]);
            } else {
                $model->images()->create([...$data, 'sort_order' => $model->images()->exists() ? ((int) $model->images()->max('sort_order')) + 1 : 0]);
            }
            self::publishWhenComplete($model);

            return;
        }
        if ($model instanceof Blog) {
            $model->cover_path = $uploader->cover($file, replace: $model->cover_path);
        } elseif ($model instanceof Attraction) {
            $model->image_path = $uploader->cover($file, replace: $model->image_path);
        } else {
            $model->image_path = $uploader->section($file, $model->image_path);
        }
        $model->save();
        if ($model instanceof Blog) {
            self::publishBlogWhenCovered($model);
        }
    }

    /**
     * Taslak aktivite resimleri tamamlanınca (6 resim) ve içeriği eksiksizse kendiliğinden yayına girer
     * (kullanıcı kararı 2026-12-16: "resimleri tamamlanan, her şeyi tamamlanan ürünleri yayına al").
     */
    public static function publishWhenComplete(Activity $activity): void
    {
        $ready = !$activity->active
            && $activity->images()->count() >= self::ACTIVITY_SLOTS
            && $activity->partner_id && filled($activity->affiliate_url)
            && filled(strip_tags((string) $activity->getTranslation('description', 'en', false)))
            && filled($activity->getTranslation('meta_title', 'en', false))
            && $activity->faqs()->exists();
        if ($ready) {
            $activity->update(['active' => true]);
        }
    }

    /** Taslak blog kapağı gelince, yazısı doluysa beklemeden yayına girer (tarihi yoksa bugün) */
    public static function publishBlogWhenCovered(Blog $blog): void
    {
        if (!$blog->active && $blog->cover_path
            && filled($blog->getTranslation('title', 'en', false))
            && filled(strip_tags((string) $blog->getTranslation('content', 'en', false)))) {
            $blog->update(['active' => true, 'published_at' => $blog->published_at ?? now()]);
        }
    }

    /** Aktivitede en son eklenen resim (panel yeni resmin geldiğini adres değişince anlar) */
    public static function url(Blog|CityGuideSection|Attraction|Activity $model): ?string
    {
        if ($model instanceof Activity) {
            return $model->images()->reorder()->latest('id')->first()?->url('sm');
        }

        return ImageUploader::url($model instanceof Blog ? $model->cover_path : $model->image_path, 'sm');
    }

    /** ChatGPT betiğinin resmi gönderdiği imzalı adres (giriş gerektirmez, 6 saat geçerli) */
    public static function autoUrl(string $type, int $id, ?int $slot = null): string
    {
        return URL::temporarySignedRoute('chatgpt-image.store', now()->addHours(6), ['type' => $type, 'id' => $id] + ($slot ? ['slot' => $slot] : []));
    }
}
