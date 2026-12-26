<?php

namespace App\Models;

use App\Services\ImageUploader;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class Partner extends Model
{
    /** Ne satıyor (birden fazla olabilir) → panelde görünen ad */
    public const TYPES = AffiliateClick::TYPES;

    /** hotel_key bilerek yok: yalnızca partner formu yazar (şifreli) */
    protected $fillable = ['name', 'slug', 'website', 'dashboard_url', 'logo_path', 'types', 'hotel_url', 'car_url', 'active', 'show_on_site', 'sort_order'];

    protected $attributes = ['types' => '["activity"]'];

    protected $hidden = ['hotel_key'];

    protected function casts(): array
    {
        return ['types' => 'array', 'active' => 'boolean', 'show_on_site' => 'boolean', 'sort_order' => 'integer'];
    }

    public function activities(): HasMany
    {
        return $this->hasMany(Activity::class);
    }

    public function clicks(): HasMany
    {
        return $this->hasMany(AffiliateClick::class, 'partner', 'slug');
    }

    public function scopeActive(Builder $query): void
    {
        $query->where('active', true);
    }

    /** Bu türü satanlar (activity, hotel, car) */
    public function scopeSelling(Builder $query, string $type): void
    {
        $query->whereJsonContains('types', $type);
    }

    public function sells(string $type): bool
    {
        return in_array($type, $this->types ?? [], true);
    }

    public function isStay22(): bool
    {
        return Str::slug($this->name, '') === 'stay22' || preg_match('~(^|\.)stay22\.com$~i', (string) $this->websiteHost()) === 1;
    }

    public function initials(): string
    {
        return mb_strtoupper(mb_substr($this->name, 0, 2));
    }

    public function logoUrl(): ?string
    {
        return ImageUploader::url($this->logo_path);
    }

    public function websiteHost(): ?string
    {
        return $this->website ? preg_replace('/^www\./', '', parse_url($this->website, PHP_URL_HOST) ?? '') : null;
    }
}
