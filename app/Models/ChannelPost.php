<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Bir blogun ya da aktivitenin bir paylaşım kanalına (App\Services\Channels) bir gönderimi.
 * remote_id boşsa gönderilemedi (error'da sebebi).
 */
class ChannelPost extends Model
{
    protected $fillable = ['channel', 'blog_id', 'activity_id', 'remote_id', 'url', 'manual', 'error'];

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

    public function title(): ?string
    {
        return $this->blog?->getTranslation('title', 'en', false) ?? $this->activity?->getTranslation('name', 'en', false);
    }

    public function scopeSent(Builder $query): void
    {
        $query->whereNotNull('remote_id');
    }

    public function scopeFailed(Builder $query): void
    {
        $query->whereNull('remote_id');
    }
}
