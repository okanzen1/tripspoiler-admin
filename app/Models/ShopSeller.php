<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Translatable\HasTranslations;

/**
 * Mağaza satıcısı. Adı sitede görünür ("Sold by …"); gerçek e-postası şifreli tutulur, sitede ve misafire hiç
 * gösterilmez. Talepler bu adrese TripSpoiler'ın aracı adresi üzerinden iletilir. İşlem kaydına da yazılmaz.
 */
class ShopSeller extends Model
{
    use HasTranslations;

    protected $fillable = ['name', 'contact_email', 'about', 'active'];

    protected $hidden = ['contact_email'];

    public array $translatable = ['about'];

    public function getLocale(): string
    {
        return 'en';
    }

    protected function casts(): array
    {
        return [
            'contact_email' => 'encrypted',
            'active' => 'boolean',
        ];
    }

    public function products(): HasMany
    {
        return $this->hasMany(ShopProduct::class);
    }

    public function scopeActive(Builder $query): void
    {
        $query->where('active', true);
    }

    /** Panelde gösterim: ilk harfler ve alan adı (ör. in***@atelier.com); tamamı sadece düzenleme formunda */
    public function maskedEmail(): string
    {
        [$user, $domain] = array_pad(explode('@', (string) $this->contact_email, 2), 2, '');

        return mb_substr($user, 0, 2) . '***@' . $domain;
    }
}
