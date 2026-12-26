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
     * Otel partnerinin kendi ana sayfası (ör. partner logosu → https://www.stay22.com): otel tıklaması sayılmaz.
     * Şehri belli olan kayıt hiçbir zaman ana sayfa değildir.
     *
     * @return array{0: string, 1: list<string>} SQL koşulu ve değerleri
     */
    private static function homePage(): array
    {
        return ['(city_id IS NULL AND target_url IS NOT NULL AND (target_url NOT LIKE ? OR target_url LIKE ? OR target_url LIKE ?))',
            ['%://%/_%', '%://%/?%', '%://%/#%']];
    }

    /** Otel tıklamaları (partnerin kendi ana sayfası hariç) */
    public function scopeHotels(Builder $query): Builder
    {
        [$home, $values] = self::homePage();

        return $query->where('type', 'hotel')->whereRaw("NOT {$home}", $values);
    }

    /**
     * Otel tıklamaları siteye (Booking.com, Airbnb…) ve şehre göre, çoktan aza. Site, tıklanan adresten okunur
     * (App\Support\HotelFirms::site); bu yüzden eski kayıtlar da ayrılır.
     *
     * @return array{sites: array<string, int>, cities: array<string, int>} görünen ad => tıklama
     */
    public static function hotelCounts(Builder $query): array
    {
        $rows = $query->hotels()->toBase()->selectRaw('partner, target_url, city_id, COUNT(*) as total')->groupBy('partner', 'target_url', 'city_id')->get();
        $partners = $rows->isEmpty() ? collect() : Partner::pluck('name', 'slug');
        $cities = $rows->isEmpty() ? collect() : City::whereIn('id', $rows->pluck('city_id')->filter()->unique())->pluck('name', 'id');
        $sum = fn (callable $name) => $rows->groupBy($name)->map(fn ($group) => (int) $group->sum('total'))->sortDesc()->all();

        return [
            'sites' => $sum(fn ($row) => \App\Support\HotelFirms::site((string) $row->target_url)
                ?? __(':name (site seçilmemiş)', ['name' => $partners[$row->partner] ?? \Illuminate\Support\Str::headline((string) $row->partner)])),
            'cities' => $sum(fn ($row) => $cities[(int) $row->city_id] ?? __('Şehir belli değil')),
        ];
    }

    /**
     * Türe göre tıklama sayısı. Otel partnerinin kendi ana sayfası "other" sayılır. Aktivite ve otel her zaman, araç kiralama ve "other" (türü bilinmeyen) varsa gelir.
     *
     * @return array<string, int>
     */
    public static function countByType(Builder $query): array
    {
        [$home, $values] = self::homePage();
        $rows = $query->toBase()->selectRaw("CASE WHEN type = 'hotel' AND {$home} THEN 'other' ELSE type END as kind, COUNT(*) as total", $values)->groupBy('kind')->get();
        $counts = array_fill_keys(array_keys(self::TYPES), 0) + ['other' => 0];
        foreach ($rows as $row) {
            $counts[isset(self::TYPES[$row->kind]) ? $row->kind : 'other'] += (int) $row->total;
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
