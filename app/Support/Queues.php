<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/**
 * Arka plan işlerinin sıraları (öncelik sırasıyla). Kuyruk işçisi (routes/console.php) önce HIGH'ı bitirir, sonra
 * DEFAULT, sonra BULK_NEXT, en son BULK. Böylece panelden tek kayda basılan "Çevir" binlerce toplu çevirinin arkasında
 * beklemez; toplu çeviride de bir kaydın bütün dilleri bitmeden sıradaki kayda geçilmez (devamı BULK_NEXT'e girer).
 */
class Queues
{
    /** Panelden tek kayıt / tek bölüm çevirisi */
    public const HIGH = 'high';

    /** Diğer işler (e-posta, SSS kaydedilince otomatik çeviri, toplu çeviriyi sıraya alma…) */
    public const DEFAULT = 'default';

    /** Toplu çeviride yarım kalan kaydın kalan dilleri: sıradaki kayda geçmeden önce biter */
    public const BULK_NEXT = 'bulk-next';

    /** Toplu çeviri: kayıt kayıt */
    public const BULK = 'bulk';

    public static function worker(): string
    {
        return implode(',', [self::HIGH, self::DEFAULT, self::BULK_NEXT, self::BULK]);
    }

    /** Toplu çeviri sırasında bekleyen kayıt sayısı (queue sütunu indeksli: hızlı) */
    public static function bulkCount(): int
    {
        return (int) rescue(fn () => DB::table('jobs')->whereIn('queue', [self::BULK, self::BULK_NEXT])->count(), 0, false);
    }

    /**
     * Çeviri sırasında (ya da şu an çevrilmekte) olan kayıtlar: ["blog:12" => true, …]. "Çevirisi eksik olanlar" listesi
     * bunları eksik saymaz, "sırada" diye ayrı gösterir (yoksa sıraya alınan kayıt listede kalıp tekrar tekrar sıraya alınıyordu).
     * Kısa süre saklanır; sayfalar her açılışta iş tablosunu taramaz.
     *
     * @return array<string, true>
     */
    public static function translationKeys(): array
    {
        return once(fn () => rescue(fn () => \Illuminate\Support\Facades\Cache::remember('queues:translation-keys', 15, function () {
            $types = array_flip(array_map('class_basename', \App\Services\Translation\ModelTranslator::TYPES)); // Blog => blog
            $keys = [];
            foreach (DB::table('jobs')->where('payload', 'like', '%Translate%')->orderBy('id')->limit(5000)->pluck('payload') as $payload) {
                $command = (string) (json_decode($payload, true)['data']['command'] ?? '');
                // toplu çeviri işi: kaydın kendisi (sınıf + numara)
                if (preg_match_all('/"class";s:\d+:"App\\\\Models\\\\(\w+)";s:2:"id";i:(\d+);/', $command, $found, PREG_SET_ORDER)) {
                    foreach ($found as [, $class, $id]) {
                        if (isset($types[$class])) {
                            $keys[$types[$class] . ':' . $id] = true;
                        }
                    }
                }
                // tek dil işi (panelden "Çevir"): tür + numara
                if (preg_match('/s:4:"type";s:\d+:"([a-z-]+)";s:2:"id";i:(\d+);/', $command, $one)) {
                    $keys[$one[1] . ':' . $one[2]] = true;
                }
            }

            return $keys;
        }), [], false));
    }

    /** Zamanlayıcı (cron) son 3 dakikada çalıştı mı: çalışmıyorsa sıradaki işler işlenmez */
    public static function schedulerAlive(): bool
    {
        return \Illuminate\Support\Facades\Cache::get('scheduler:last_run', 0) > time() - 180;
    }
}
