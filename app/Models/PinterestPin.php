<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Bir blogun, aktivitenin ya da yer sayfasının (attraction) Pinterest'e bir gönderimi (App\Services\Pinterest). pin_id boşsa gönderilemedi (error'da sebebi).
 * Bir kayıt birkaç kez pinlenebilir: round kaçıncı pin, angle başlık/açıklama açısı (PinterestCreative), image_path kullanılan resim,
 * title pinin kendi başlığı. Eski satırlarda bunlar boş: 1. pin, ana açı, kaydın ilk resmi.
 */
class PinterestPin extends Model
{
    protected $fillable = ['blog_id', 'activity_id', 'attraction_id', 'round', 'angle', 'image_path', 'title', 'pin_id', 'board_id', 'manual', 'error'];

    protected function casts(): array
    {
        return ['manual' => 'boolean', 'round' => 'integer'];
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

    /** Pinin başlığı (açının başlığı; eski satırlarda blog, aktivite ya da yerin İngilizce adı) */
    public function title(): ?string
    {
        if (filled($this->attributes['title'] ?? null)) {
            return $this->attributes['title'];
        }

        return $this->blog?->getTranslation('title', 'en', false) ?? $this->activity?->getTranslation('name', 'en', false)
            ?? $this->attraction?->getTranslation('name', 'en', false);
    }

    public function thumb(): ?string
    {
        if ($this->image_path) {
            return \App\Services\ImageUploader::url($this->image_path, 'sm');
        }
        if ($this->blog) {
            return $this->blog->coverUrl('sm');
        }

        return $this->activity ? $this->activity->cover?->url('sm') : $this->attraction?->imageUrl('sm');
    }

    /** Panelde gösterilen tür: Blog / Aktivite / Yer; tekrar pinde "Blog · 2. pin" */
    public function kind(): string
    {
        $kind = $this->activity_id ? __('Aktivite') : ($this->attraction_id ? __('Yer') : __('Blog'));

        return $this->round > 1 ? $kind . ' · ' . __(':n. pin', ['n' => $this->round]) : $kind;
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
