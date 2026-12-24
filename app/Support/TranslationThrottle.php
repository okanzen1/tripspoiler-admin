<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;
use Stichoza\GoogleTranslate\Exceptions\RateLimitException;
use Stichoza\GoogleTranslate\Exceptions\TranslationRequestException;
use Throwable;

/**
 * Google'ın "çok istek" engeline karşı devre kesici. Ücretsiz Google Çeviri sık istekte 429/503 verir; eskiden her istek
 * 4 kez (0+3+10+30 sn) denenip işler dakikalarca boşa dönüyor, sonra iş baştan deneniyordu. Şimdi ilk "yavaşla"da devre
 * açılır: toplu çeviri 5 dk durur; 2 saat içinde yine olursa 10, 20, 40, en çok 60 dk (2 saat sessizlikten sonra baştan).
 * Durum panelde (Diller ve çeviri › Çeviri sırası) görünür.
 */
class TranslationThrottle
{
    private const KEY = 'translation:throttle';

    /** Üst üste engelde bekleme (dakika) */
    public const STEPS = [5, 10, 20, 40, 60];

    /** @return array{until: int, level: int, reason: ?string, at: int} */
    public static function state(): array
    {
        return (array) rescue(fn () => Cache::get(self::KEY), null, false) + ['until' => 0, 'level' => 0, 'reason' => null, 'at' => 0];
    }

    public static function open(): bool
    {
        return self::state()['until'] > now()->getTimestamp();
    }

    /** Açıksa kalan saniye */
    public static function remaining(): int
    {
        return max(0, self::state()['until'] - now()->getTimestamp());
    }

    public static function isThrottle(Throwable $e): bool
    {
        if ($e instanceof RateLimitException) {
            return true;
        }

        // 500, 502, 504: Google tarafı geçici sorun; aynı şekilde beklenir
        return $e instanceof TranslationRequestException && $e->getCode() >= 500 && $e->getCode() < 600;
    }

    /** Engel geldi: devreyi aç, bekleme süresini büyüt; çağıran fırlatır */
    public static function trip(Throwable $e): GoogleThrottled
    {
        $state = self::state();
        // son engelden 2 saat geçtiyse baştan başlar
        $level = $state['at'] > now()->getTimestamp() - 7200 ? min($state['level'] + 1, count(self::STEPS)) : 1;
        $minutes = self::STEPS[$level - 1];
        $reason = trim(strtok($e->getMessage(), "\n")) ?: class_basename($e);
        rescue(fn () => Cache::forever(self::KEY, ['until' => now()->getTimestamp() + $minutes * 60, 'level' => $level, 'reason' => mb_substr($reason, 0, 200), 'at' => now()->getTimestamp()]), null, false);
        TranslationQueue::stat('throttled');

        return new GoogleThrottled(__('Google çeviriyi yavaşlattı (çok istek); toplu çeviri :minutes dk bekliyor.', ['minutes' => $minutes]), previous: $e);
    }

    /** Elle sıfırlama (test, onarım komutu) */
    public static function reset(): void
    {
        rescue(fn () => Cache::forget(self::KEY), null, false);
    }
}
