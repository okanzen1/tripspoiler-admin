<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Translatable\HasTranslations;

/**
 * Mağaza kategorisi (Wedding, Clothing…): sitede Mağaza sayfasındaki düğmeler. Ad çok dilli.
 */
class ShopCategory extends Model
{
    use HasTranslations;

    protected $fillable = ['name', 'slug', 'active', 'sort_order'];

    public array $translatable = ['name'];

    public function getLocale(): string
    {
        return 'en';
    }

    protected function casts(): array
    {
        return ['active' => 'boolean'];
    }

    public function products(): HasMany
    {
        return $this->hasMany(ShopProduct::class);
    }

    public function scopeActive(Builder $query): void
    {
        $query->where('active', true);
    }
}
