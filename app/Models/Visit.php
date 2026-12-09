<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;

/**
 * Site yazar (tripspoiler/app/Support/Tracker.php). IP şifreli; gruplama ve arama ip_hash ile (App\Support\Privacy).
 * 6 aydan eski kayıtlar her gece silinir (model:prune, routes/console.php).
 */
class Visit extends Model
{
    use MassPrunable;

    public const UPDATED_AT = null;

    /** Kayıtlar bu kadar ay saklanır (gizlilik sayfasında da yazar) */
    public const KEEP_MONTHS = 6;

    protected $guarded = ['id'];

    protected $casts = ['ip' => 'encrypted', 'created_at' => 'datetime'];

    /**
     * Gerçek ziyaretçiler: demo kayıtlar ve bot sayılan ziyaretçiler hariç (kayıtlar silinmez, sadece gösterilmez).
     * Bot: Çin'den gelip hiçbir ziyaretinde kaynağı (arama motoru, site, utm) olmayan ziyaretçi.
     * Bunlar hep "Doğrudan", Chrome/Windows, tek sayfa (/ko/weather, /ko/reviews…); gerçek Çinliler cn.bing.com'dan gelir.
     */
    public function scopeHuman(Builder $query): Builder
    {
        $who = 'COALESCE(ip_hash, visitor_id)';
        $china = fn () => \Illuminate\Support\Facades\DB::table('visits')->where('country', 'CN')->selectRaw($who);
        // Çinli ama en az bir ziyaretinde kaynağı var (ör. cn.bing.com) → gerçek kişi, gösterilir
        $sourced = $china()->whereRaw("COALESCE(NULLIF(utm_source, ''), NULLIF(referrer_host, '')) IS NOT NULL");

        return $query->where('visitor_id', 'not like', 'demo_%')
            ->where(fn ($w) => $w->whereNotIn(\Illuminate\Support\Facades\DB::raw($who), $china())
                ->orWhereIn(\Illuminate\Support\Facades\DB::raw($who), $sourced));
    }

    public function prunable(): Builder
    {
        return static::where('created_at', '<', now()->subMonths(self::KEEP_MONTHS));
    }
}
