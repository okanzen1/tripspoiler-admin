<?php

namespace App\Models;

use App\Services\ImageUploader;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Blogun kapak dışındaki resmi (sitede yazının üstündeki slider) */
class BlogImage extends Model
{
    protected $fillable = ['blog_id', 'path', 'width', 'height', 'sort_order'];

    protected static function booted(): void
    {
        // Kayıt silinince dosyaları da silinir
        static::deleted(fn (self $image) => app(ImageUploader::class)->delete($image->path));
    }

    public function blog(): BelongsTo
    {
        return $this->belongsTo(Blog::class);
    }

    /** @param  'sm'|null  $size */
    public function url(?string $size = null): ?string
    {
        return ImageUploader::url($this->path, $size);
    }
}
