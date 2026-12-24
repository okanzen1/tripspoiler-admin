<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;

/**
 * Toplu çeviri ("Tümünü sırayla çevir", Diller sayfasındaki toplu çeviri): kayıtları sıraya alır, kaç kaydın bittiğini
 * sayar ve sıra boşalınca başlatan kişilere "Toplu çeviri bitti" bildirimi gönderir.
 */
class BulkTranslation
{
    private const USERS = 'bulk-translation:users';

    private const DONE = 'bulk-translation:done';

    private const FAILED = 'bulk-translation:failed';

    /**
     * Kayıtları toplu çeviri sırasına alır (App\Support\TranslationQueue: kayıt başına tek satır; kaç kez basılırsa basılsın
     * kayıt sırada bir kez durur). SSS'ler kaydıyla birlikte çevrilir. Hangi dillerin eksik olduğu çevirirken hesaplanır.
     * Not: tek dil seçilse de kaydın eksik bütün dilleri çevrilir (hepsi zaten çevrilecek; satır bir tane kalsın diye).
     *
     * @param  list<string>  $keys  "tür:id" (ör. "blog:12")
     * @param  string|null  $locale  (eski parametre; sıra kaydın eksik bütün dillerini çevirir)
     * @return int sırada olan kayıt sayısı
     */
    public static function queue(array $keys, ?string $locale, ?int $userId): int
    {
        $count = TranslationQueue::pushKeys($keys, TranslationQueue::BULK, revive: true);
        if ($count && $userId) {
            Cache::forever(self::USERS, array_values(array_unique([...Cache::get(self::USERS, []), $userId])));
        }

        return $count;
    }

    /** Çevirisi eksik bütün kayıtlar (panelin hazır listesinden), istenirse tek dil için. SSS'ler kaydının anahtarıyla. */
    public static function pendingKeys(?string $locale = null): array
    {
        return TranslationTodo::items()
            ->filter(fn ($item) => $locale === null || in_array($locale, $item['missing'] ?? [$locale], true))
            ->map(fn ($item) => $item['parent'] ?? $item['type'] . ':' . $item['id'])
            ->unique()->values()->all();
    }

    public static function recordDone(): void
    {
        Cache::increment(self::DONE);
        self::finishIfEmpty();
    }

    public static function recordFailed(): void
    {
        Cache::increment(self::FAILED);
        self::finishIfEmpty();
    }

    /** Toplu sırada iş kalmadıysa: başlatanlara bildirim, sayaçlar sıfırlanır */
    public static function finishIfEmpty(): void
    {
        if (Queues::bulkCount() > 0) {
            return;
        }
        $users = Cache::pull(self::USERS, []);
        $done = (int) Cache::pull(self::DONE, 0);
        $failed = (int) Cache::pull(self::FAILED, 0);
        if (!$users) {
            return; // başlatan bilinmiyor (ör. eski sıradan kalan iş): sadece sayaçlar sıfırlandı
        }
        $body = $failed
            ? __(':done kayıt çevrildi, :failed kayıt çevrilemedi (Yönetim › Arka plan işleri).', ['done' => $done, 'failed' => $failed])
            : __(':done kayıt bütün dillere çevrildi.', ['done' => $done]);
        $kind = $failed ? 'translation_failed' : 'translation';
        collect($users)->each(fn ($id) => Notify::user((int) $id, $kind, __('Toplu çeviri bitti'), $body, route('translations.index')));
    }
}
