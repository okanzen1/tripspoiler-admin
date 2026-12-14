<?php

namespace App\Models;

use App\Services\ImageUploader;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ShopProductImage extends Model
{
    protected $fillable = ['shop_product_id', 'path', 'width', 'height', 'sort_order'];

    protected static function booted(): void
    {
        // Kayıt silinince dosyaları da silinir
        static::deleted(fn (self $image) => app(ImageUploader::class)->delete($image->path));
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(ShopProduct::class, 'shop_product_id');
    }

    /** @param  'sm'|null  $size */
    public function url(?string $size = null): ?string
    {
        return ImageUploader::url($this->path, $size);
    }
}
