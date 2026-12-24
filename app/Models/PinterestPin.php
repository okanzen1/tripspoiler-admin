<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Bir blogun, aktivitenin ya da yer sayfasının (attraction) Pinterest'e bir gönderimi (App\Services\Pinterest). pin_id boşsa gönderilemedi (error'da sebebi).
 */
class PinterestPin extends Model
{
    protected $fillable = ['blog_id', 'activity_id', 'attraction_id', 'pin_id', 'board_id', 'manual', 'error'];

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

    public function attraction(): BelongsTo
    {
        return $this->belongsTo(Attraction::class);
    }

    /** Pinin başlığı (blog, aktivite ya da yer; İngilizce) */
    public function title(): ?string
    {
        return $this->blog?->getTranslation('title', 'en', false) ?? $this->activity?->getTranslation('name', 'en', false)
            ?? $this->attraction?->getTranslation('name', 'en', false);
    }

    public function thumb(): ?string
    {
        if ($this->blog) {
            return $this->blog->coverUrl('sm');
        }

        return $this->activity ? $this->activity->cover?->url('sm') : $this->attraction?->imageUrl('sm');
    }

    /** Panelde gösterilen tür: Blog / Aktivite / Yer */
    public function kind(): string
    {
        return $this->activity_id ? __('Aktivite') : ($this->attraction_id ? __('Yer') : __('Blog'));
    }

    public function scopeSent(Builder $query): void
    {
        $query->whereNotNull('pin_id');
    }

    public function scopeFailed(Builder $query): void
    {
        $query->whereNull('pin_id');
    }

    public function url(): ?string
    {
        return $this->pin_id ? 'https://www.pinterest.com/pin/' . $this->pin_id . '/' : null;
    }
}
