<?php

namespace App\Support;

use App\Services\Translation\ModelTranslator;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Çeviri sırası: kayıt başına TEK satır (translation_queue, type + record_id tekil anahtar).
 *
 * NEDEN (2026-12-25): eskiden her "sıraya al" jobs tablosuna yeni bir iş yazıyordu. "Bu kayıt zaten sırada" kilidi 1 saatte
 * düşüyordu, sıra ise günlerce sürüyordu; "sırada mı" bakışı da yalnızca ilk 5.000 işe bakıyordu. Böylece sıradaki kayıt
 * listede yine "eksik" görünüyor, "Tümünü sırayla çevir" / Claude'un çeviri aracı onu tekrar tekrar sıraya ekliyordu
 * (her kaydın SSS'leri de ayrı ayrı): 56.568 iş birikti, sıra hiç bitmedi. Artık aynı kaydı kaç kez sıraya alırsan al satır
 * bir tane kalır; sıra boyu en fazla "çevrilecek kayıt sayısı"dır.
 *
 * Satır = "bu kaydın eksik / eskimiş bütün dillerini çevir" (+ forced_locales: güncel olsa da baştan çevrilecek diller,
 * panelde "yeniden çevir"). SSS bir kayda aitse kaydıyla birlikte çevrilir: satırı kaydın satırıdır.
 * İşleyen: php artisan translations:work (zamanlayıcı her dakika, sınırlı süre). Durum: status() / panelde Diller ve çeviri.
 */
class TranslationQueue
{
    public const HIGH = 0;

    public const DEFAULT = 1;

    public const BULK = 2;

    /** Bu kadar hatadan sonra satır "olmadı" (failed) olur; İngilizce değişince ya da elle tekrar sıraya girer */
    public const MAX_ATTEMPTS = 5;

    /** Hata sonrası bekleme (dakika), deneme sayısına göre */
    public const BACKOFF = [2, 10, 30, 120];

    /** Yarıda kalan (sunucu süreci öldü) satır bu kadar dakika sonra yeniden alınır */
    public const STALE_RESERVATION = 15;

    private static bool $ready = false;

    /** Tablo var mı (migrate öncesi çalışan eski komut / migration patlamasın). Yalnızca "var" sonucu hatırlanır. */
    public static function ready(): bool
    {
        return self::$ready = self::$ready || rescue(fn () => Schema::hasTable('translation_queue'), false, false);
    }

    /**
     * Bir kaydı sıraya alır (yoksa ekler, varsa birleştirir). Hiçbir zaman ikinci satır açmaz.
     *
     * @param  list<string>|null  $forced  güncel olsa da baştan çevrilecek diller ("yeniden çevir")
     * @param  bool  $revive  "olmadı" (failed) satırı tekrar denensin mi: elle basılan düğmede evet, otomatik taramada hayır
     * @return bool kayıt sırada (yeni ya da zaten vardı)
     */
    public static function push(Model $model, int $priority = self::BULK, ?array $forced = null, bool $revive = true): bool
    {
        // SSS kaydıyla birlikte çevrilir (zorla yeniden çevirme hariç: o yalnızca o soruyu ilgilendirir)
        if (!$forced && ($parent = ModelTranslator::parentKey($model))) {
            [$type, $id] = explode(':', $parent, 2);

            return self::pushKey($type, (int) $id, $priority, null, $revive);
        }
        $type = ModelTranslator::typeOf($model);

        return $type !== null && self::pushKey($type, (int) $model->getKey(), $priority, $forced, $revive);
    }

    /**
     * @param  list<string>|null  $forced
     */
    public static function pushKey(string $type, int $id, int $priority = self::BULK, ?array $forced = null, bool $revive = true): bool
    {
        if (!isset(ModelTranslator::TYPES[$type]) || $id <= 0) {
            return false;
        }
        $forced = $forced ? array_values(array_unique($forced)) : null;
        $now = now();

        // Yeni satır: tekil anahtar sayesinde aynı anda iki istek gelse de tek satır olur
        $inserted = DB::table('translation_queue')->insertOrIgnore([
            'type' => $type, 'record_id' => $id, 'priority' => $priority, 'forced_locales' => $forced ? json_encode($forced) : null,
            'status' => 'pending', 'attempts' => 0, 'available_at' => $now, 'created_at' => $now, 'updated_at' => $now,
        ]);
        if ($inserted) {
            self::forgetKeys();

            return true;
        }

        // Var olan satırla birleştir
        return DB::transaction(function () use ($type, $id, $priority, $forced, $revive, $now) {
            $row = DB::table('translation_queue')->where('type', $type)->where('record_id', $id)->lockForUpdate()->first();
            if (!$row) {
                return false;
            }
            $update = [];
            if ($row->status === 'failed') {
                if (!$revive) {
                    return false; // otomatik tarama "olmadı" satırını döndürmez: sonsuz deneme olmasın
                }
                $update += ['status' => 'pending', 'attempts' => 0, 'last_error' => null, 'available_at' => $now];
            }
            if ($priority < $row->priority) {
                $update += ['priority' => $priority, 'available_at' => $now, 'attempts' => 0];
            }
            if ($forced) {
                $old = json_decode((string) $row->forced_locales, true) ?: [];
                $merged = array_values(array_unique([...$old, ...$forced]));
                if ($merged !== $old) {
                    $update['forced_locales'] = json_encode($merged);
                }
            }
            if ($update) {
                DB::table('translation_queue')->where('id', $row->id)->update($update + ['updated_at' => $now]);
                self::forgetKeys();
            }

            return true;
        });
    }

    /**
     * Birçok kaydı ("tür:numara") sıraya alır: SSS'ler kaydına katlanır, var olanlar birleşir.
     *
     * @param  list<string>  $keys
     * @return int sırada olan (yeni + zaten olan) kayıt sayısı
     */
    public static function pushKeys(array $keys, int $priority = self::BULK, bool $revive = true): int
    {
        $byType = [];
        foreach (array_unique($keys) as $key) {
            [$type, $id] = array_pad(explode(':', (string) $key, 2), 2, null);
            if (isset(ModelTranslator::TYPES[$type]) && ctype_digit((string) $id)) {
                $byType[$type][] = (int) $id;
            }
        }

        $targets = [];
        foreach ($byType as $type => $ids) {
            foreach (array_chunk($ids, 500) as $chunk) {
                if ($type === 'faq') {
                    // SSS'nin sahibi: kaydıyla birlikte çevrilir
                    foreach (ModelTranslator::TYPES['faq']::query()->whereIn('id', $chunk)->get() as $faq) {
                        $targets[ModelTranslator::parentKey($faq) ?? 'faq:' . $faq->id] = true;
                    }
                } else {
                    foreach (ModelTranslator::TYPES[$type]::query()->whereIn('id', $chunk)->pluck('id') as $id) {
                        $targets[$type . ':' . $id] = true;
                    }
                }
            }
        }

        // toplu sıra yönlendirilmiş (arşiv) blog yazılarını (SSS'leriyle) almaz; elle istenen çeviri alır
        if ($priority === self::BULK && $targets) {
            foreach (\App\Models\Blog::retired() as $id => $to) {
                unset($targets['blog:' . $id]);
            }
        }

        $now = now();
        $rows = [];
        foreach (array_keys($targets) as $key) {
            [$type, $id] = explode(':', $key, 2);
            $rows[] = ['type' => $type, 'record_id' => (int) $id, 'priority' => $priority, 'forced_locales' => null, 'status' => 'pending',
                'attempts' => 0, 'available_at' => $now, 'created_at' => $now, 'updated_at' => $now];
        }
        foreach (array_chunk($rows, 500) as $chunk) {
            DB::table('translation_queue')->insertOrIgnore($chunk);
            $base = DB::table('translation_queue')->where(function ($q) use ($chunk) {
                foreach ($chunk as $row) {
                    $q->orWhere(fn ($w) => $w->where('type', $row['type'])->where('record_id', $row['record_id']));
                }
            });
            // daha öncelikli istek öne alır; elle basıldıysa "olmadı" satırları yeniden dener
            (clone $base)->where('priority', '>', $priority)->update(['priority' => $priority, 'available_at' => $now, 'updated_at' => $now]);
            if ($revive) {
                (clone $base)->where('status', 'failed')->update(['status' => 'pending', 'attempts' => 0, 'last_error' => null, 'available_at' => $now, 'updated_at' => $now]);
            }
        }
        self::forgetKeys();

        return count($rows);
    }

    /**
     * Sıradaki satırı alır ve "işleniyor" işaretler (öncelik, sonra sıraya giriş). Aynı satırı iki işçi alamaz.
     */
    public static function reserve(): ?object
    {
        $now = now();
        for ($try = 0; $try < 5; $try++) {
            $row = DB::table('translation_queue')
                ->where('status', 'pending')
                ->where('available_at', '<=', $now)
                ->where(fn ($q) => $q->whereNull('reserved_at')->orWhere('reserved_at', '<', $now->copy()->subMinutes(self::STALE_RESERVATION)))
                ->orderBy('priority')->orderBy('available_at')->orderBy('id')
                ->first();
            if (!$row) {
                return null;
            }
            $taken = DB::table('translation_queue')->where('id', $row->id)
                ->where(fn ($q) => $row->reserved_at === null ? $q->whereNull('reserved_at') : $q->where('reserved_at', $row->reserved_at))
                ->update(['reserved_at' => $now, 'attempts' => $row->attempts + 1, 'updated_at' => $now]);
            if ($taken) {
                $row->reserved_at = $now;
                $row->attempts++;

                return $row;
            }
        }

        return null;
    }

    /** İş bitti: satır silinir */
    public static function complete(object $row): void
    {
        DB::table('translation_queue')->where('id', $row->id)->delete();
        self::forgetKeys();
    }

    /** Süre doldu / Google bekletiyor: satır sıraya geri döner (deneme sayılmaz) */
    public static function release(object $row, ?array $forced = null, int $delaySeconds = 0, bool $progress = false): void
    {
        DB::table('translation_queue')->where('id', $row->id)->update([
            'reserved_at' => null,
            // ilerleme olduysa (en az bir dil bitti) sayaç sıfırlanır; yalnızca bekleme ise bu deneme sayılmaz
            'attempts' => $progress ? 0 : max(0, $row->attempts - 1),
            'forced_locales' => $forced ? json_encode(array_values($forced)) : null,
            'available_at' => now()->addSeconds($delaySeconds),
            'updated_at' => now(),
        ]);
    }

    /** Hata: biraz sonra tekrar; çok olduysa "olmadı" */
    public static function fail(object $row, string $error, ?array $forced = null): bool
    {
        $gaveUp = $row->attempts >= self::MAX_ATTEMPTS;
        DB::table('translation_queue')->where('id', $row->id)->update([
            'reserved_at' => null,
            'status' => $gaveUp ? 'failed' : 'pending',
            'last_error' => mb_substr($error, 0, 1000),
            'forced_locales' => $forced ? json_encode(array_values($forced)) : null,
            'available_at' => now()->addMinutes(self::BACKOFF[min($row->attempts, count(self::BACKOFF)) - 1] ?? 120),
            'updated_at' => now(),
        ]);
        self::stat('errors');
        self::forgetKeys();

        return $gaveUp;
    }

    /**
     * Çevrildi ama sitenin kuralı hâlâ "tam değil" diyor (ör. Google bir paragrafı İngilizce bıraktı): sonsuz döngü olmasın
     * diye satır "olmadı" olur, İngilizcenin parmak izi saklanır. İngilizce değişirse otomatik tarama yine sıraya alır.
     */
    public static function giveUp(object $row, string $reason, string $hash): void
    {
        DB::table('translation_queue')->where('id', $row->id)->update([
            'reserved_at' => null, 'status' => 'failed', 'last_error' => mb_substr($reason, 0, 1000), 'source_hash' => $hash,
            'forced_locales' => null, 'updated_at' => now(),
        ]);
        self::forgetKeys();
    }

    /** Otomatik tarama: "olmadı" satırı İngilizce değiştiyse yeniden denenir */
    public static function reviveChanged(callable $hashOf, ?array $only = null): int
    {
        $revived = 0;
        foreach (DB::table('translation_queue')->where('status', 'failed')->limit(2000)->get() as $row) {
            // hata ile biten (Google değil kayıt sorunu) satır da 1 gün sonra bir kez daha denenir
            $old = $row->source_hash === null && Carbon::parse($row->updated_at)->lt(now()->subDay());
            // artımlı tarama ($only: son taramadan sonra değişen kayıtlar "tür:numara" => true): değişmeyen kaydın
            // İngilizcesi de değişmemiştir, parmak izi hesaplanmaz (eskiden her 10 dk'da 2.000 kayıt tek tek açılıyordu)
            if (!$old && ($row->source_hash === null || ($only !== null && !isset($only[$row->type . ':' . $row->record_id])))) {
                continue;
            }
            $class = ModelTranslator::TYPES[$row->type] ?? null;
            $model = $class ? $class::find($row->record_id) : null;
            if (!$model) {
                DB::table('translation_queue')->where('id', $row->id)->delete();

                continue;
            }
            if ($old || ($row->source_hash !== null && $row->source_hash !== $hashOf($model))) {
                DB::table('translation_queue')->where('id', $row->id)->update(['status' => 'pending', 'attempts' => 0, 'last_error' => null, 'source_hash' => null, 'available_at' => now(), 'updated_at' => now()]);
                $revived++;
            }
        }

        return $revived;
    }

    /*
    |--------------------------------------------------------------------------
    | Sayılar: panel durumu, günlük rapor, uyarı
    |--------------------------------------------------------------------------
    */

    /** Saatlik sayaç (translation_stats): records | locales | errors | throttled */
    public static function stat(string $column, int $by = 1): void
    {
        rescue(function () use ($column, $by) {
            if (!self::ready()) {
                return;
            }
            $hour = now()->startOfHour()->toDateTimeString();
            DB::table('translation_stats')->insertOrIgnore(['hour' => $hour]);
            DB::table('translation_stats')->where('hour', $hour)->increment($column, $by);
            if ($column === 'records') {
                Cache::forever('translation:last_done', now()->getTimestamp());
            }
        }, null, false);
    }

    /** Son çeviri ne zaman bitti (unix saniye, yoksa null) */
    public static function lastDone(): ?int
    {
        return rescue(fn () => Cache::get('translation:last_done'), null, false);
    }

    /**
     * Panel / rapor için özet.
     *
     * @return array{ready: bool, pending: int, high: int, running: int, waiting: int, failed: int, perHour: list<array{hour: string, records: int, locales: int, errors: int, throttled: int}>, last24: int, rate: float, eta_hours: ?float, last_done: ?int, stalled: bool, throttle: array, failures: \Illuminate\Support\Collection, by_type: array<string, int>}
     */
    public static function status(): array
    {
        if (!self::ready()) {
            return ['ready' => false, 'pending' => 0, 'high' => 0, 'running' => 0, 'waiting' => 0, 'failed' => 0, 'perHour' => [], 'last24' => 0, 'locales24' => 0,
                'rate' => 0.0, 'eta_hours' => null, 'last_done' => null, 'stalled' => false, 'throttle' => TranslationThrottle::state(), 'failures' => collect(), 'by_type' => []];
        }
        $now = now();
        $pendingQ = DB::table('translation_queue')->where('status', 'pending');
        $pending = (clone $pendingQ)->count();
        $stats = DB::table('translation_stats')->where('hour', '>=', $now->copy()->subHours(23)->startOfHour())->get()->keyBy(fn ($r) => Carbon::parse($r->hour)->format('Y-m-d H'));
        $perHour = [];
        for ($h = 23; $h >= 0; $h--) {
            $hour = $now->copy()->subHours($h)->startOfHour();
            $row = $stats->get($hour->format('Y-m-d H'));
            $perHour[] = ['hour' => $hour->format('H:00'), 'records' => (int) ($row->records ?? 0), 'locales' => (int) ($row->locales ?? 0),
                'errors' => (int) ($row->errors ?? 0), 'throttled' => (int) ($row->throttled ?? 0)];
        }
        $last24 = array_sum(array_column($perHour, 'records'));
        // hız: son 6 saatin ortalaması (yeni başladıysa son 24 saat)
        $last6 = array_sum(array_column(array_slice($perHour, -6), 'records'));
        $rate = $last6 > 0 ? $last6 / 6 : $last24 / 24;
        $lastDone = self::lastDone();
        $oldest = (clone $pendingQ)->min('created_at');

        return [
            'ready' => true,
            'pending' => $pending,
            'high' => (clone $pendingQ)->where('priority', '<', self::BULK)->count(),
            'running' => (clone $pendingQ)->whereNotNull('reserved_at')->where('reserved_at', '>=', $now->copy()->subMinutes(self::STALE_RESERVATION))->count(),
            'waiting' => (clone $pendingQ)->where('available_at', '>', $now)->count(),
            'failed' => DB::table('translation_queue')->where('status', 'failed')->count(),
            'perHour' => $perHour,
            'last24' => $last24,
            'locales24' => array_sum(array_column($perHour, 'locales')),
            'rate' => round($rate, 1),
            'eta_hours' => $pending && $rate > 0 ? round($pending / $rate, 1) : null,
            'last_done' => $lastDone,
            // sırada kayıt var ama 2 saattir hiçbir şey çevrilmedi (sıra en az 2 saattir dolu)
            'stalled' => $pending > 0 && ($lastDone ?? 0) < now()->getTimestamp() - 7200 && $oldest && Carbon::parse($oldest)->lt($now->copy()->subHours(2)),
            'throttle' => TranslationThrottle::state(),
            'failures' => DB::table('translation_queue')->whereNotNull('last_error')->latest('updated_at')->limit(20)->get(),
            'by_type' => (clone $pendingQ)->selectRaw('type, count(*) as n')->groupBy('type')->pluck('n', 'type')->map(fn ($n) => (int) $n)->all(),
        ];
    }

    /**
     * Sıradaki kayıtlar: ["blog:12" => true, …] (TranslationTodo bunları "eksik" değil "sırada" gösterir)
     *
     * @return array<string, true>
     */
    public static function keys(): array
    {
        if (!self::ready()) {
            return [];
        }

        return rescue(fn () => Cache::remember('translation-queue:keys', 30, fn () => DB::table('translation_queue')->where('status', 'pending')
            ->get(['type', 'record_id'])->mapWithKeys(fn ($r) => [$r->type . ':' . $r->record_id => true])->all()), [], false);
    }

    public static function forgetKeys(): void
    {
        rescue(fn () => Cache::forget('translation-queue:keys'), null, false);
    }
}
