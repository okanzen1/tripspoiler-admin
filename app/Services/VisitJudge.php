<?php

namespace App\Services;

use App\Models\Setting;
use App\Models\Visit;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpFoundation\IpUtils;

/**
 * Her ziyarete tek tek bakar: insan mı robot mu. Robotsa visits.bot_reason'a sebebi yazar (kayıt silinmez, sadece sayılmaz).
 *
 * "Google'dan / Facebook'tan geldi" bilgisi KANIT DEĞİLDİR: robotlar bunu uyduruyor. 2026-12-25'te canlıda görülen:
 *  - Facebook'tan gelenlerin neredeyse hepsi Meta ve Amazon sunucuları (0 sn);
 *  - Google'dan gelen 43 kişinin 41'i Linux bilgisayar, tek sayfa; Search Console aynı dönemde çok daha az tıklama gösteriyor.
 * Kanıt, sayfada yapılan şeydir: el hareketi, tıklama, kalma süresi, ikinci sayfa.
 */
class VisitJudge
{
    /** Sebep kodu → panelde görünen açıklama */
    public const REASONS = [
        'meta' => 'Facebook / Instagram bağlantı kontrol robotu',
        'datacenter' => 'Sunucudan geliyor (Amazon, Google Cloud, kiralık sunucu…)',
        'no_sign' => 'Sayfayı açıp hemen kapatmış, hiçbir hareket yok',
        'no_move' => 'Bilgisayarda fare, tekerlek ya da tuş hiç oynamamış',
        'script' => 'Otomatik tarayıcı izi (gerçek tarayıcı gibi kapanmamış ya da Linux tarama aracı)',
        'china' => "Çin'den kaynaksız gelen robot",
    ];

    /** Meta'nın ağları (sitedeki Tracker::META_NETWORKS ile aynı; site 2026-12-24'ten beri yazmıyor, bunlar eski kayıtlar için) */
    private const META_NETWORKS = ['2a03:2880::/32', '31.13.24.0/21', '31.13.64.0/18', '66.220.144.0/20', '69.63.176.0/20', '69.171.224.0/19', '173.252.64.0/18', '57.141.0.0/16'];

    private const META_ASNS = [32934, 54115, 63293];

    /** Sunucu / bulut ağları. Buradan gelen ancak gerçekten hareket ettiyse (ör. VPN kullanan kişi) insan sayılır */
    private const DATACENTER_ASNS = [
        16509, 14618, 8987,            // Amazon
        396982, 15169,                 // Google
        8075,                          // Microsoft
        31898,                         // Oracle
        14061, 63949, 20473,           // DigitalOcean, Linode, Vultr
        16276, 24940, 213230, 51167,   // OVH, Hetzner, Contabo
        12876, 60781, 28753, 30633,    // Scaleway, Leaseweb
        9009, 60068, 212238, 36352,    // M247, Datacamp, ColoCrossing
        45102, 37963, 132203, 45090,   // Alibaba, Tencent
        136907, 55990,                 // Huawei Cloud
    ];

    /** Gerçek kişilerin arkasında durduğu ağlar: Cloudflare (WARP), Akamai / Fastly / Apple (iCloud Özel Geçiş), Zscaler (şirket) */
    private const PEOPLE_PROXY_ASNS = [13335, 20940, 36183, 54113, 714, 22616, 53813, 62044];

    private const DATACENTER_WORDS = '/hosting|hoster|data ?cent(er|re)|\bservers?\b|\bvps\b|\bcolo(cation|crossing)?\b|\bcloud\b|dedicated/i';

    /** Kural değişince artır: bütün kayıtlara yeniden bakılır */
    public const RULES = 2;

    /** Kayıtlar bu süre boyunca yeniden değerlendirilir: süre, hareket ve tıklama sonradan gelir */
    private const RECHECK_HOURS = 24;

    public static function ready(): bool
    {
        return once(fn () => Schema::hasColumn('visits', 'judged_at'));
    }

    /**
     * Bakılmamış ve son 24 saatteki ziyaretleri değerlendirir.
     *
     * @return int bakılan ziyaretçi sayısı
     */
    public static function run(int $limit = 1000): int
    {
        if (!self::ready()) {
            return 0;
        }
        $now = CarbonImmutable::now();
        if ((int) Setting::get('visit_judge_rules') !== self::RULES) {
            DB::table('visits')->whereNotNull('judged_at')->update(['judged_at' => null]);
            Setting::put('visit_judge_rules', (string) self::RULES);
        }
        $whos = DB::table('visits')->where('visitor_id', 'not like', 'demo_%')
            ->where(fn ($q) => $q->whereNull('judged_at')->orWhere('created_at', '>=', $now->subHours(self::RECHECK_HOURS)))
            ->selectRaw('COALESCE(ip_hash, visitor_id) as who, MAX(id) as last_id')
            ->groupBy('who')->orderByDesc('last_id')->limit($limit)->pluck('who');
        // el hareketi bu tarihten beri ölçülüyor; öncesinde "bilgi yok" ile "hareket yok" ayrılamaz
        $measuredSince = DB::table('visits')->whereNotNull('interacted')->min('created_at');

        foreach ($whos->chunk(200) as $chunk) {
            self::judge($chunk->values(), $measuredSince ? CarbonImmutable::parse($measuredSince) : null, $now);
        }

        return $whos->count();
    }

    private static function judge(Collection $whos, ?CarbonImmutable $measuredSince, CarbonImmutable $now): void
    {
        $who = DB::raw('COALESCE(ip_hash, visitor_id)');
        $people = Visit::query()->whereIn($who, $whos)->get()->groupBy(fn ($v) => $v->ip_hash ?? $v->visitor_id);
        $partnerClickers = DB::table('affiliate_clicks')->whereIn($who, $whos)->selectRaw('DISTINCT COALESCE(ip_hash, visitor_id) as who')->pluck('who')->flip();
        $clicked = DB::table('page_clicks')->whereIn('visit_id', $people->flatten(1)->pluck('id'))->distinct()->pluck('visit_id')->flip();

        $verdicts = [];
        foreach ($people as $key => $visits) {
            $proven = self::proven($visits, isset($partnerClickers[$key]), $clicked, $measuredSince);
            $sourced = $visits->contains(fn ($v) => ($v->utm_source ?: $v->referrer_host) !== null && ($v->utm_source ?: $v->referrer_host) !== '');
            foreach ($visits as $visit) {
                $verdicts[self::reason($visit, $proven, $sourced, $measuredSince, $now) ?? ''][] = $visit->id;
            }
        }
        foreach ($verdicts as $reason => $ids) {
            foreach (array_chunk($ids, 500) as $part) {
                DB::table('visits')->whereIn('id', $part)->update(['bot_reason' => $reason === '' ? null : $reason, 'judged_at' => $now]);
            }
        }
    }

    /** Kesin insan izi: sayfada bir yere tıkladı, 20 sn+ (Linux'ta 60 sn+; oradaki tarama robotları 27-40 sn bekleyebiliyor) kalıp hareket etti, 6 sn'den uzun okuyup 2 farklı sayfa gezdi ya da partnere gitti */
    private static function proven(Collection $visits, bool $partnerClick, Collection $clicked, ?CarbonImmutable $measuredSince): bool
    {
        $moved = $visits->contains(fn ($v) => (bool) $v->interacted);
        // her sayfada tam 5-6 sn durup sıradakine geçen robotun gezdiği sayfalar kanıt değildir
        $read = $visits->contains(fn ($v) => $v->interacted && $v->duration > 6);

        return $visits->contains(fn ($v) => isset($clicked[$v->id]) || ($v->interacted && $v->duration >= ($v->device === 'desktop' && $v->os === 'Linux' ? 60 : 20)))
            || ($read && $visits->pluck('path')->unique()->count() >= 2)
            || ($partnerClick && ($moved || $visits->contains(fn ($v) => !self::measured($v, $measuredSince))));
    }

    private static function reason(Visit $visit, bool $proven, bool $sourced, ?CarbonImmutable $measuredSince, CarbonImmutable $now): ?string
    {
        if (self::isMeta($visit)) {
            return 'meta';
        }
        // Çin'den kaynaksız gelen robotlar fareyi oynatıp 2-4 sayfa da açıyor: hiçbir iz onları insan yapmaz (gerçek kişi cn.bing.com'dan gelir)
        if ($visit->country === 'CN' && !$sourced) {
            return 'china';
        }
        if ($proven) {
            return null;
        }
        if (self::isDatacenter($visit->asn, $visit->network)) {
            return 'datacenter';
        }

        $desktop = $visit->device === 'desktop';
        $age = abs($now->diffInSeconds($visit->created_at));

        if (!self::measured($visit, $measuredSince)) {
            // Eski kayıt: hareket bilgisi yok. Kaynaksız bilgisayar ziyareti ancak 3 sn+ kaldıysa sayılır (önceki kural)
            return $desktop && !$sourced && ($visit->duration ?? 0) < 3 ? 'no_sign' : null;
        }
        if ($visit->duration === null) {
            return $age < 120 ? null : 'no_sign'; // site 5 sn sonra ya da çıkışta süreyi yazar; 2 dk'da gelmediyse kimse okumamış
        }
        if ($age < 1800) {
            return null; // hâlâ okuyor olabilir: hareket ve asıl süre sayfadan çıkarken gelir
        }
        if (!$visit->interacted) {
            return $desktop ? 'no_move' : ($visit->duration < 3 ? 'no_sign' : null);
        }
        // Sayfa 5. saniyede bir bildirim yollar; gerçek tarayıcı kapanırken bir daha yollar. Kaynaksız gelip
        // tam 5-6'da kalan, kapanmadan yok edilmiştir.
        // Linux bilgisayarda kesin iz bırakmayan da tarama aracıdır (gerçek Linux kullanıcısı çok az; gezerse zaten "proven")
        if ($desktop && ((!$sourced && in_array((int) $visit->duration, [5, 6], true)) || $visit->os === 'Linux')) {
            return 'script';
        }

        return null;
    }

    /** Bu ziyaret sırasında el hareketi ölçülüyor muydu */
    private static function measured(Visit $visit, ?CarbonImmutable $since): bool
    {
        return $since !== null && $since->lte($visit->created_at);
    }

    private static function isMeta(Visit $visit): bool
    {
        if (in_array((int) $visit->asn, self::META_ASNS, true)) {
            return true;
        }
        $ip = rescue(fn () => $visit->ip, null, false);

        return is_string($ip) && $ip !== '' && IpUtils::checkIp($ip, self::META_NETWORKS);
    }

    public static function isDatacenter(int|string|null $asn, ?string $network): bool
    {
        $asn = (int) $asn;
        if (in_array($asn, self::PEOPLE_PROXY_ASNS, true)) {
            return false;
        }

        return in_array($asn, self::DATACENTER_ASNS, true) || ($network !== null && preg_match(self::DATACENTER_WORDS, $network) === 1);
    }

    /**
     * Dönemde elenen ziyaretçiler, sebebe göre (çoktan aza).
     *
     * @return array{visitors: int, reasons: list<array{label: string, total: int}>}
     */
    public static function excluded(CarbonImmutable $from, CarbonImmutable $to, array $filters = []): array
    {
        if (!self::ready()) {
            return ['visitors' => 0, 'reasons' => []];
        }
        $base = fn () => DB::table('visits')->whereNotNull('bot_reason')->whereBetween('created_at', [$from, $to])
            ->when($filters['device'] ?? null, fn ($q, $device) => $q->where('device', $device))
            ->when($filters['country'] ?? null, fn ($q, $country) => $q->where('country', $country));

        return [
            'visitors' => $base()->distinct()->count(DB::raw('COALESCE(ip_hash, visitor_id)')),
            'reasons' => $base()->selectRaw('bot_reason, COUNT(DISTINCT COALESCE(ip_hash, visitor_id)) as total')->groupBy('bot_reason')->orderByDesc('total')->get()
                ->map(fn ($r) => ['label' => __(self::REASONS[$r->bot_reason] ?? $r->bot_reason), 'total' => (int) $r->total])->all(),
        ];
    }
}
