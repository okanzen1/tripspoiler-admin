<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/**
 * Arka plan işlerinin sıraları (öncelik sırasıyla). Toplu çeviri artık jobs tablosunda değil, kendi sırasında
 * (App\Support\TranslationQueue, php artisan translations:work); BULK / BULK_NEXT yalnızca eski işler için durur. Kuyruk işçisi (routes/console.php) önce HIGH'ı bitirir, sonra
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

    /** Çeviri sırasında bekleyen kayıt sayısı (App\Support\TranslationQueue; kayıt başına tek satır) */
    public static function bulkCount(): int
    {
        return (int) rescue(fn () => TranslationQueue::ready() ? DB::table('translation_queue')->where('status', 'pending')->count() : 0, 0, false);
    }

    /**
     * Çeviri sırasında (ya da şu an çevrilmekte) olan kayıtlar: ["blog:12" => true, …]. "Çevirisi eksik olanlar" listesi
     * bunları eksik saymaz, "sırada" diye ayrı gösterir. Kaynak: çeviri sırası tablosu (dizinli, hızlı) + panelden basılan
     * tek kayıt çevirileri (high / default sırasındaki TranslateLocale işleri; az sayıda). Eskiden bütün iş tablosu
     * "%Translate%" ile taranıyor ve yalnızca ilk 5.000 işe bakılıyordu: sıra uzayınca kayıtlar "eksik" görünüp tekrar
     * tekrar sıraya giriyordu.
     *
     * @return array<string, true>
     */
    public static function translationKeys(): array
    {
        return once(fn () => rescue(function () {
            $keys = TranslationQueue::keys();
            $jobs = \Illuminate\Support\Facades\Cache::remember('queues:panel-translation-keys', 30, function () {
                $found = [];
                foreach (DB::table('jobs')->whereIn('queue', [self::HIGH, self::DEFAULT])->where('payload', 'like', '%TranslateLocale%')->limit(2000)->pluck('payload') as $payload) {
                    $command = (string) (json_decode($payload, true)['data']['command'] ?? '');
                    if (preg_match('/s:4:"type";s:\d+:"([a-z-]+)";s:2:"id";i:(\d+);/', $command, $one)) {
                        $found[$one[1] . ':' . $one[2]] = true;
                    }
                }

                return $found;
            });

            return $keys + $jobs;
        }, [], false));
    }

    /** Zamanlayıcı (cron) son 3 dakikada çalıştı mı: çalışmıyorsa sıradaki işler işlenmez */
    public static function schedulerAlive(): bool
    {
        return \Illuminate\Support\Facades\Cache::get('scheduler:last_run', 0) > time() - 180;
    }
}
