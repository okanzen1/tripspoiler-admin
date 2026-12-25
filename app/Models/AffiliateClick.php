<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;

/**
 * Site yazar (tripspoiler/app/Support/Tracker.php). IP şifreli; gruplama ve arama ip_hash ile (App\Support\Privacy).
 * 6 aydan eski kayıtlar her gece silinir (model:prune, routes/console.php).
 */
class AffiliateClick extends Model
{
    use MassPrunable;

    public const UPDATED_AT = null;

    /** Kayıtlar bu kadar ay saklanır (gizlilik sayfasında da yazar) */
    public const KEEP_MONTHS = 6;

    /** Tıklama türü (type sütunu, site yazar) → panelde görünen ad; türü yazılmamış eski kayıt "Diğer" */
    public const TYPES = ['activity' => 'Aktivite', 'hotel' => 'Otel', 'car' => 'Araç kiralama'];

    protected $guarded = ['id'];

    protected $casts = ['ip' => 'encrypted', 'created_at' => 'datetime'];

    /** Robot sayılan ziyaretçilerin tıklamaları hariç (App\Services\VisitJudge): bütün ziyaretleri robot olan kişi */
    public function scopeHuman(Builder $query): Builder
    {
        if (!\App\Services\VisitJudge::ready()) {
            return $query;
        }
        $who = 'COALESCE(ip_hash, visitor_id)';
        $column = \Illuminate\Support\Facades\DB::raw($who);
        $visits = fn () => \Illuminate\Support\Facades\DB::table('visits')->selectRaw($who);

        return $query->where(fn ($w) => $w->whereNotIn($column, $visits()->whereNotNull('bot_reason'))
            ->orWhereIn($column, $visits()->whereNull('bot_reason')));
    }

    /**
     * Türe göre tıklama sayısı. Aktivite ve otel her zaman, araç kiralama ve "other" (türü bilinmeyen) varsa gelir.
     *
     * @return array<string, int>
     */
    public static function countByType(Builder $query): array
    {
        $rows = $query->toBase()->selectRaw('type, COUNT(*) as total')->groupBy('type')->get();
        $counts = array_fill_keys(array_keys(self::TYPES), 0) + ['other' => 0];
        foreach ($rows as $row) {
            $counts[isset(self::TYPES[$row->type]) ? $row->type : 'other'] += (int) $row->total;
        }

        return array_filter($counts, fn ($total, $type) => $total > 0 || in_array($type, ['activity', 'hotel'], true), ARRAY_FILTER_USE_BOTH);
    }

    /** "12 Aktivite · 3 Otel" */
    public static function typeSummary(array $counts): string
    {
        return collect($counts)->map(fn ($total, $type) => number_format($total, 0, ',', '.') . ' ' . __(self::TYPES[$type] ?? 'Diğer'))->implode(' · ');
    }

    public function prunable(): Builder
    {
        return static::where('created_at', '<', now()->subMonths(self::KEEP_MONTHS));
    }
}
