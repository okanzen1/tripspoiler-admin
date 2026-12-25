<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * Sunucu yükü koruması: Hostinger hesabının işlemci sınırı dolunca (2026-12-25: %92–100) LiteSpeed sitedeki HERKESE
 * "Bot Verification" sayfası gösteriyor. Ağır arka plan işleri (çeviri sırası, sayfa hazırlama, eşleştirme…) sunucu
 * yoğunken o tur çalışmaz, bir sonraki tura kalır. Hiçbir özellik kapanmaz, yalnızca ertelenir.
 *
 * Ölçü: sys_getloadavg() 1 dakikalık yük ortalaması (yoksa koruma devre dışı). Sınır config site.load_limit
 * (SERVER_LOAD_LIMIT, varsayılan 45 — paylaşımlı sunucunun genel yükü bizden bağımsız hep 17–35 civarı; 0 = kapalı). Yük hiç düşmese de bir iş en fazla site.load_max_skip_minutes
 * (varsayılan 30) dakika üst üste atlanır, sonra bir kez çalışır (sonsuza dek beklemesin).
 * Atlanan tur Yönetim › Raporlar › Günlük rapor'da "atlandı" olarak ve sebebiyle görünür (cron_runs).
 */
class ServerLoad
{
    /** Testler için sahte yük (null = gerçek ölçüm) */
    public static ?float $fake = null;

    public static function load(): ?float
    {
        if (self::$fake !== null) {
            return self::$fake;
        }
        if (!function_exists('sys_getloadavg')) {
            return null;
        }
        $load = @sys_getloadavg();

        return is_array($load) && isset($load[0]) ? (float) $load[0] : null;
    }

    public static function limit(): float
    {
        return (float) config('site.load_limit', 45);
    }

    /** Sunucu şu an yoğun mu (görev adı verilmeden: yalnızca ölçüm, kayıt yok) */
    public static function high(): bool
    {
        $load = self::load();

        return $load !== null && self::limit() > 0 && $load > self::limit();
    }

    /**
     * Zamanlayıcı için: bu görev bu tur atlansın mı. Atlanırsa sebebi günlük rapora yazılır; üst üste çok uzun
     * atlanan görev bir kez çalıştırılır.
     */
    public static function busy(string $task): bool
    {
        $key = 'server-load:skipping:' . $task;
        if (!self::high()) {
            rescue(fn () => Cache::forget($key), null, false);

            return false;
        }
        $since = (int) rescue(fn () => Cache::get($key, 0), 0, false);
        $max = max(1, (int) config('site.load_max_skip_minutes', 30)) * 60;
        if ($since && now()->getTimestamp() - $since >= $max) {
            rescue(fn () => Cache::forget($key), null, false);

            return false; // çok uzun bekledi: yük yüksek de olsa bu tur çalışsın
        }
        if (!$since) {
            rescue(fn () => Cache::put($key, now()->getTimestamp(), now()->addDay()), null, false);
        }
        self::note($task);

        return true;
    }

    /** Atlanan turun sebebi: günlük raporda görevin son çıktısı olarak görünür (sayaç zamanlayıcının "skipped" olayından) */
    private static function note(string $task): void
    {
        try {
            $text = Str::limit(sprintf('Sunucu yoğundu (yük %.1f > %s), bu tur atlandı · %s', self::load(), rtrim(rtrim(number_format(self::limit(), 1, '.', ''), '0'), '.'), now()->format('H:i')), 490);
            Cache::put('server-load:last-skip', ['task' => $task, 'load' => self::load(), 'at' => now()->getTimestamp()], now()->addDay());
            $now = now();
            DB::table('cron_runs')->upsert(
                [['date' => $now->toDateString(), 'task' => $task, 'runs' => 0, 'skipped' => 0, 'failed' => 0, 'first_at' => $now, 'last_at' => $now, 'last_output' => $text]],
                ['date', 'task'],
                ['last_output' => $text],
            );
        } catch (Throwable) {
            // rapor yazılamadı: atlama yine geçerli
        }
    }
}
