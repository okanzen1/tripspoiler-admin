<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

/**
 * Sosyal medya görseli (media diski, "social/" klasörü; herkese açık, kalıcı JPG). Bkz. App\Services\SocialImageMaker.
 */
class SocialImage extends Model
{
    protected $fillable = ['blog_id', 'user_id', 'kind', 'layout', 'path', 'width', 'height', 'bytes', 'source_url'];

    public function blog(): BelongsTo
    {
        return $this->belongsTo(Blog::class);
    }

    public function url(): string
    {
        return Storage::disk('media')->url($this->path);
    }

    /** @return array<string, mixed> */
    public function toSummary(): array
    {
        return [
            'image_id' => $this->id,
            'url' => $this->url(),
            'width' => $this->width,
            'height' => $this->height,
            'bytes' => $this->bytes,
            'format' => 'jpg',
            'kind' => $this->kind,
            'layout' => $this->layout,
            'article_id' => $this->blog_id,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
