<?php

namespace App\Models;

use App\Support\Privacy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Mağaza talebi (sitede ürün sayfasındaki form). Ad, e-posta, telefon ve formdaki cevaplar şifreli; site yazar
 * (tripspoiler/app/Models/ShopRequest.php), panel okur. Mağazaya misafirin e-postası ve telefonu verilmez:
 * yazışma TripSpoiler'ın aracı adresinden gider. 12 ay sonra silinir.
 */
class ShopRequest extends Model
{
    use MassPrunable;

    public const STATUSES = ['new' => 'Yeni', 'replied' => 'Mağaza cevapladı', 'talking' => 'Yazışıyorlar', 'closed' => 'Kapandı'];

    /** Mağaza bu kadar saat cevap vermezse talep panelde kırmızı görünür (misafire mail gitmez) */
    public const LATE_HOURS = 48;

    /** Formdaki alanların paneldeki adları (sitedeki anahtarlarla aynı) */
    public const DETAIL_LABELS = [
        'country' => 'Ülke',
        'quantity' => 'Adet',
        'size' => 'Beden',
        'color' => 'Renk',
        'measurements' => 'Ölçüler',
        'message' => 'Mesaj',
    ];

    protected $fillable = ['reference', 'shop_product_id', 'shop_seller_id', 'product_name', 'name', 'email', 'phone', 'details', 'locale', 'status', 'consented_at', 'seller_replied_at', 'admin_note', 'seller_notified_at', 'last_message_at'];

    protected function casts(): array
    {
        return [
            'name' => 'encrypted',
            'email' => 'encrypted',
            'phone' => 'encrypted',
            'details' => 'encrypted:array',
            'admin_note' => 'encrypted',
            'consented_at' => 'datetime',
            'seller_replied_at' => 'datetime',
            'seller_notified_at' => 'datetime',
            'last_message_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (self $request) {
            $request->email_hash = Privacy::hash($request->email);
            $request->reference ??= self::newReference();
        });
    }

    /** Tekil talep numarası: MG- + 5 rakam (sitede de aynı biçim) */
    public static function newReference(): string
    {
        do {
            $ref = 'MG-' . random_int(10000, 99999);
        } while (static::where('reference', $ref)->exists());

        return $ref;
    }

    /** "MG-48217", "mg48217", "48217" → "MG-48217" */
    public static function normalizeReference(string $value): string
    {
        return 'MG-' . preg_replace('/\D/', '', $value);
    }

    public function prunable(): Builder
    {
        return static::where('created_at', '<', now()->subMonths(12));
    }

    public function scopeUnanswered(Builder $query): void
    {
        $query->where('status', 'new');
    }

    /** Mağaza 48 saattir cevap vermedi */
    public function scopeLate(Builder $query): void
    {
        $query->where('status', 'new')->where('created_at', '<', now()->subHours(self::LATE_HOURS));
    }

    public function isLate(): bool
    {
        return $this->status === 'new' && $this->created_at?->lt(now()->subHours(self::LATE_HOURS));
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(ShopProduct::class, 'shop_product_id');
    }

    public function seller(): BelongsTo
    {
        return $this->belongsTo(ShopSeller::class, 'shop_seller_id');
    }

    public function messages(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(ShopRequestMessage::class)->orderBy('id');
    }

    /** Misafirin adının ilk kelimesi (mağazaya giden maillerde) */
    public function firstName(): string
    {
        return (string) strtok(trim((string) $this->name), ' ');
    }

    /** Aynı kişinin (aynı e-posta) diğer mağaza talepleri */
    public function others()
    {
        return static::where('email_hash', $this->email_hash)->whereKeyNot($this->id)->latest()->get();
    }
}
