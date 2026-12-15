<?php

namespace App\Support;

use App\Http\Controllers\SiteSettingsController;
use App\Models\Attraction;
use App\Models\Blog;
use App\Models\CityGuideSection;
use App\Services\ImageUploader;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\URL;

/**
 * Listeden hızlı kapak (blog, şehir rehberi alanı, yer): panelde "Kopyaladığın resmi kaydet" ya da
 * ChatGPT betiğinin (public/tripspoiler-chatgpt.user.js) kendiliğinden gönderdiği resim buradan kaydedilir.
 */
class QuickCover
{
    public const TYPES = ['blog', 'section', 'attraction'];

    public static function find(string $type, int $id): Blog|CityGuideSection|Attraction
    {
        abort_unless(in_array($type, self::TYPES, true), 404);

        return match ($type) {
            'blog' => Blog::findOrFail($id),
            'section' => CityGuideSection::findOrFail($id),
            'attraction' => Attraction::findOrFail($id),
        };
    }

    public static function maxKb(string $type): int
    {
        return $type === 'blog' ? 5120 : SiteSettingsController::MAX_KB;
    }

    public static function save(Blog|CityGuideSection|Attraction $model, UploadedFile $file): void
    {
        ini_set('memory_limit', '512M');
        $uploader = app(ImageUploader::class);
        if ($model instanceof Blog) {
            $model->cover_path = $uploader->cover($file, replace: $model->cover_path);
        } elseif ($model instanceof Attraction) {
            $model->image_path = $uploader->cover($file, replace: $model->image_path);
        } else {
            $model->image_path = $uploader->section($file, $model->image_path);
        }
        $model->save();
    }

    public static function url(Blog|CityGuideSection|Attraction $model): ?string
    {
        return ImageUploader::url($model instanceof Blog ? $model->cover_path : $model->image_path, 'sm');
    }

    /** ChatGPT betiğinin resmi gönderdiği imzalı adres (giriş gerektirmez, 6 saat geçerli) */
    public static function autoUrl(string $type, int $id): string
    {
        return URL::temporarySignedRoute('chatgpt-image.store', now()->addHours(6), ['type' => $type, 'id' => $id]);
    }
}
