<?php

namespace App\Support;

use App\Models\AffiliateClick;
use App\Models\Setting;
use App\Models\Visit;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

/**
 * Analitikte sayılmayan IP'ler (Yönetim › Analitik ayarları):
 *  - analytics_ignore_ips: panele giren cihazların IP'leri (otomatik, App\Http\Middleware\MarkStaffDevice; son 20)
 *  - analytics_block_ips: elle yazılan istenmeyen IP'ler (sınırsız)
 * Site (tripspoiler/app/Support/Tracker::isIgnoredIp) iki listedeki IP'lerden gelen ziyaretleri yazmaz.
 * Eski kayıtlar purge() ile silinir: IP şifreli tutulduğu için parmak izi (ip_hash) ile eşlenir.
 */
class AnalyticsIps
{
    public const AUTO = 'analytics_ignore_ips';

    public const BLOCKED = 'analytics_block_ips';

    /** @return list<string> */
    public static function auto(): array
    {
        return self::read(self::AUTO);
    }

    /** @return list<string> */
    public static function blocked(): array
    {
        return self::read(self::BLOCKED);
    }

    /** @return list<string> iki listenin birleşimi */
    public static function all(): array
    {
        return array_values(array_unique([...self::auto(), ...self::blocked()]));
    }

    /**
     * Metinden IP listesi: satır, virgül ya da boşlukla ayrılmış; geçersizler ayrıca döner.
     *
     * @return array{0: list<string>, 1: list<string>} [geçerli, geçersiz]
     */
    public static function parse(string $text): array
    {
        $items = array_values(array_unique(array_filter(array_map('trim', preg_split('/[\s,;]+/', $text) ?: []))));
        $valid = array_values(array_filter($items, fn ($ip) => filter_var($ip, FILTER_VALIDATE_IP)));

        return [$valid, array_values(array_diff($items, $valid))];
    }

    /** @param  list<string>  $ips */
    public static function saveBlocked(array $ips): void
    {
        Setting::put(self::BLOCKED, $ips ? implode(',', $ips) : null);
    }

    /**
     * IP başına analitikteki kayıt sayısı (ziyaret + partner tıklaması).
     *
     * @param  list<string>  $ips
     * @return array<string, int>
     */
    public static function counts(array $ips): array
    {
        $hashes = collect($ips)->mapWithKeys(fn ($ip) => [Privacy::hash($ip) => $ip]);
        if ($hashes->isEmpty()) {
            return [];
        }
        $visits = Visit::whereIn('ip_hash', $hashes->keys())->selectRaw('ip_hash, COUNT(*) as total')->groupBy('ip_hash')->pluck('total', 'ip_hash');
        $clicks = AffiliateClick::whereIn('ip_hash', $hashes->keys())->selectRaw('ip_hash, COUNT(*) as total')->groupBy('ip_hash')->pluck('total', 'ip_hash');

        return $hashes->mapWithKeys(fn ($ip, $hash) => [$ip => (int) ($visits[$hash] ?? 0) + (int) ($clicks[$hash] ?? 0)])->all();
    }

    /**
     * Verilen IP'lerin analitikteki bütün kayıtlarını siler.
     *
     * @param  list<string>  $ips
     * @return int silinen kayıt sayısı
     */
    public static function purge(array $ips): int
    {
        $hashes = array_values(array_filter(array_map(fn ($ip) => Privacy::hash($ip), $ips)));
        if (!$hashes) {
            return 0;
        }

        // o ziyaretlerin sayfa içi tıklamaları da (sıcaklık haritası)
        \App\Models\PageClick::whereIn('visit_id', Visit::whereIn('ip_hash', $hashes)->select('id'))->delete();

        return Visit::whereIn('ip_hash', $hashes)->delete() + AffiliateClick::whereIn('ip_hash', $hashes)->delete();
    }

    /** Düşürülen ziyaretçiler bu kadar gün geri alınabilir, sonra silinir */
    public const DROP_KEEP_DAYS = 30;

    /**
     * Ziyaretçi tablosundaki "trafikten düşür": o kişinin (parmak izi ya da tarayıcı kimliği) ziyaretleri, partner tıklamaları ve
     * sayfa içi tıklamaları dropped_visitors tablosuna taşınır (analitikte sayılmaz); IP biliniyorsa istenmeyen listesine eklenir.
     * 30 gün içinde restoreVisitor() ile geri konur.
     *
     * @return int|null düşürülen kaydın numarası (geri al için); kayıt yoksa null
     */
    public static function dropVisitor(string $who, ?string $ip = null): ?int
    {
        $match = fn ($q) => $q->where(fn ($w) => $w->where('ip_hash', $who)->orWhere(fn ($v) => $v->whereNull('ip_hash')->where('visitor_id', $who)));

        return DB::transaction(function () use ($match, $who, $ip) {
            $visits = $match(DB::table('visits'))->get();
            $clicks = $match(DB::table('affiliate_clicks'))->get();
            if ($visits->isEmpty() && $clicks->isEmpty()) {
                return null;
            }
            $pageClicks = DB::table('page_clicks')->whereIn('visit_id', $visits->pluck('id'))->get();
            $last = $visits->sortByDesc('id')->first();
            $validIp = $ip && filter_var($ip, FILTER_VALIDATE_IP) ? $ip : null;

            $id = DB::table('dropped_visitors')->insertGetId([
                'who' => $who,
                'ip' => $validIp ? Crypt::encryptString($validIp) : null,
                'country' => $last->country ?? null,
                'city' => $last->city ?? null,
                'views' => $visits->count(),
                'clicks' => $clicks->count(),
                'payload' => json_encode(['visits' => $visits, 'affiliate_clicks' => $clicks, 'page_clicks' => $pageClicks], JSON_UNESCAPED_UNICODE),
                'created_at' => now(),
            ]);

            DB::table('page_clicks')->whereIn('id', $pageClicks->pluck('id'))->delete();
            DB::table('visits')->whereIn('id', $visits->pluck('id'))->delete();
            DB::table('affiliate_clicks')->whereIn('id', $clicks->pluck('id'))->delete();
            if ($validIp) {
                self::saveBlocked(array_values(array_unique([...self::blocked(), $validIp])));
            }

            return $id;
        });
    }

    /** Düşürülen ziyaretçiyi geri koyar: kayıtlar eski numaralarıyla döner, IP istenmeyen listesinden çıkar */
    public static function restoreVisitor(int $id): bool
    {
        $row = DB::table('dropped_visitors')->find($id);
        if (!$row) {
            return false;
        }
        DB::transaction(function () use ($row) {
            $payload = json_decode($row->payload, true) ?: [];
            foreach (['visits', 'affiliate_clicks', 'page_clicks'] as $table) {
                foreach (array_chunk($payload[$table] ?? [], 200) as $chunk) {
                    DB::table($table)->insertOrIgnore($chunk);
                }
            }
            if ($row->ip && ($ip = rescue(fn () => Crypt::decryptString($row->ip), null, false))) {
                self::saveBlocked(array_values(array_diff(self::blocked(), [$ip])));
            }
            DB::table('dropped_visitors')->where('id', $row->id)->delete();
        });

        return true;
    }

    /** @return \Illuminate\Support\Collection<int, object> son 30 günde düşürülenler (en yeni önce; payload hariç) */
    public static function dropped(): \Illuminate\Support\Collection
    {
        return DB::table('dropped_visitors')->latest('id')->get(['id', 'who', 'ip', 'country', 'city', 'views', 'clicks', 'created_at'])
            ->each(fn ($row) => $row->ip = $row->ip ? rescue(fn () => Crypt::decryptString($row->ip), null, false) : null);
    }

    /** Gece temizliği: 30 günden eski düşürülenler kalıcı silinir */
    public static function pruneDropped(): int
    {
        return DB::table('dropped_visitors')->where('created_at', '<', now()->subDays(self::DROP_KEEP_DAYS))->delete();
    }

    /** @return list<string> */
    private static function read(string $key): array
    {
        return array_values(array_filter(array_map('trim', explode(',', (string) Setting::get($key)))));
    }
}
