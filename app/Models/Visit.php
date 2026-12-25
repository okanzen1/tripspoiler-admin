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
     * Gerçek ziyaretçiler. Asıl karar App\Services\VisitJudge'da (bot_reason); henüz bakılmamış kayıtta aşağıdaki eski kural geçer.
     *
     * Eski kural: demo kayıtlar ve bot sayılan ziyaretçiler hariç (kayıtlar silinmez, sadece gösterilmez).
     * Bot: (1) Çin'den gelip hiçbir ziyaretinde kaynağı (arama motoru, site, utm) olmayan ziyaretçi; (2) aşağıdaki insan izlerinden hiçbiri olmayan.
     * Bunlar hep "Doğrudan", Chrome/Windows, tek sayfa (/ko/weather, /ko/reviews…); gerçek Çinliler cn.bing.com'dan gelir.
     */
    public function scopeHuman(Builder $query): Builder
    {
        $who = 'COALESCE(ip_hash, visitor_id)';
        $column = \Illuminate\Support\Facades\DB::raw($who);
        $hasSource = "COALESCE(NULLIF(utm_source, ''), NULLIF(referrer_host, '')) IS NOT NULL";
        $china = fn () => \Illuminate\Support\Facades\DB::table('visits')->where('country', 'CN')->selectRaw($who);
        // Çinli ama en az bir ziyaretinde kaynağı var (ör. cn.bing.com) → gerçek kişi, gösterilir
        $chinaSourced = $china()->whereRaw($hasSource);

        // İnsan izi olan ziyaretçiler: kaynağı var, telefon/tablet, sayfada 3 sn+ kalıp fareyi/klavyeyi kullandı ya da son 2 dk içinde girdi ve süre
        // henüz gelmedi, ya da partnere tıkladı. Site, sayfa 5 sn önde kalınca süreyi hemen yazar (track.js);
        // 2 dk geçip süresi hâlâ yoksa ("bilinmiyor") sayfayı kimse okumamış demektir → bot.
        // İzi olmayan = bilgisayardan "Doğrudan" girip 0-2 sn'de çıkan, hiçbir şeye tıklamayan (ör. sunuculardan gelen Chrome/Linux)
        $humanSign = \Illuminate\Support\Facades\DB::table('visits')->selectRaw($who)
            ->where(fn ($w) => $w->whereRaw($hasSource)->orWhereNull('device')->orWhere('device', '!=', 'desktop')
                ->orWhere(fn ($n) => $n->whereNull('duration')->where('created_at', '>=', now()->subMinutes(2)))
                // 3 sn+ kalmak tek başına yetmez (botlar da bekliyor): yeni kayıtlarda fare/dokunma/tuş hareketi de gerekir.
                // interacted NULL = bu bilgi gelmeden önceki eski kayıt → eski kural (3 sn+)
                // Sütun henüz yoksa (canlıda migrate çalışmadan) eski kural geçerli, panel çökmesin
                ->orWhere(fn ($d) => $d->where('duration', '>=', 3)->when(self::hasInteracted(), fn ($q) => $q->where(fn ($i) => $i->whereNull('interacted')->orWhere('interacted', true)))));
        $clickers = \Illuminate\Support\Facades\DB::table('affiliate_clicks')->selectRaw($who);

        $old = fn ($q) => $q->where(fn ($w) => $w->whereNotIn($column, $china())->orWhereIn($column, $chinaSourced))
            ->where(fn ($w) => $w->whereIn($column, $humanSign)->orWhereIn($column, $clickers));
        $query->where('visitor_id', 'not like', 'demo_%');

        // Sütunlar henüz yoksa (migrate çalışmadan) yalnızca eski kural
        return \App\Services\VisitJudge::ready()
            ? $query->whereNull('bot_reason')->where(fn ($w) => $w->whereNotNull('judged_at')->orWhere($old))
            : $query->where($old);
    }

    /** visits.interacted sütunu var mı (migrate çalıştı mı) */
    private static function hasInteracted(): bool
    {
        return once(fn () => \Illuminate\Support\Facades\Schema::hasColumn('visits', 'interacted'));
    }

    public function prunable(): Builder
    {
        return static::where('created_at', '<', now()->subMonths(self::KEEP_MONTHS));
    }
}
