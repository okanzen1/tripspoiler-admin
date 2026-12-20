<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Bir blogun ya da aktivitenin Tumblr'a bir gönderimi (App\Services\Tumblr). post_id boşsa gönderilemedi (error'da sebebi).
 */
class TumblrPost extends Model
{
    protected $fillable = ['blog_id', 'activity_id', 'post_id', 'manual', 'error'];

    protected function casts(): array
    {
        return ['manual' => 'boolean'];
    }

    public function blog(): BelongsTo
    {
        return $this->belongsTo(Blog::class);
    }

    public function activity(): BelongsTo
    {
        return $this->belongsTo(Activity::class);
    }

    /** Gönderinin başlığı (blog ya da aktivite, İngilizce) */
    public function title(): ?string
    {
        return $this->blog?->getTranslation('title', 'en', false) ?? $this->activity?->getTranslation('name', 'en', false);
    }

    public function scopeSent(Builder $query): void
    {
        $query->whereNotNull('post_id');
    }

    public function scopeFailed(Builder $query): void
    {
        $query->whereNull('post_id');
    }

    public function url(): ?string
    {
        $blog = Setting::get('tumblr_blog');

        return $this->post_id && $blog ? 'https://www.tumblr.com/'.$blog.'/'.$this->post_id : null;
    }
}
