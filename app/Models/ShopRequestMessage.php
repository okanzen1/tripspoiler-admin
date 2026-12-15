<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Aracı mailde iletilen bir mesaj: guest = misafirden satıcıya, seller = satıcıdan misafire. Metin şifreli;
 * eklerin yalnızca adı ve boyutu tutulur. Talep silinince silinir.
 */
class ShopRequestMessage extends Model
{
    protected $fillable = ['shop_request_id', 'direction', 'body', 'attachments', 'forwarded'];

    protected function casts(): array
    {
        return [
            'body' => 'encrypted',
            'attachments' => 'encrypted:array',
            'forwarded' => 'boolean',
        ];
    }

    public function request(): BelongsTo
    {
        return $this->belongsTo(ShopRequest::class, 'shop_request_id');
    }
}
