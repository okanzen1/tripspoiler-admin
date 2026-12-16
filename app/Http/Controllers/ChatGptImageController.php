<?php

namespace App\Http\Controllers;

use App\Support\QuickCover;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/**
 * ChatGPT'de üretilen resim panele kendiliğinden gelir: Tampermonkey betiği resmi imzalı adrese gönderir (store),
 * panel satırı resmin değiştiğini status ile görüp yeniler.
 */
class ChatGptImageController extends Controller
{
    public function store(Request $request, string $type, int $id)
    {
        $model = QuickCover::find($type, $id);
        // Betik ChatGPT sekmesi açıkken 10 sn'de bir "buradayım" der; sekme kapanınca "closed" (panel hemen sıradakine geçer)
        if (!$request->hasFile('image') && $request->filled('alive')) {
            Cache::put(self::aliveKey($type, $id), ['at' => now()->getTimestampMs(), 'closed' => $request->input('alive') === 'closed'], now()->addMinutes(30));

            return response()->json(['message' => 'ok']);
        }
        // Betik ChatGPT'nin hata verdiğini bildirir (ör. "rate limit"): panel düğmesi kırmızı olur
        if (!$request->hasFile('image') && $request->filled('error')) {
            Cache::put(self::errorKey($type, $id), ['at' => now()->getTimestampMs(), 'message' => mb_substr((string) $request->input('error'), 0, 400)], now()->addHours(6));

            return response()->json(['message' => 'ok']);
        }
        $request->validate(['image' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:' . QuickCover::maxKb($type)]]);
        QuickCover::save($model, $request->file('image'), $request->integer('slot') ?: null);
        Cache::forget(self::errorKey($type, $id));

        return response()->json(['message' => __('Kapak kaydedildi.'), 'url' => QuickCover::url($model)]);
    }

    /** Panelde "Kopyaladığın resmi kaydet" (giriş gerekir): blog ve alan kendi adresini kullanır, yerler bunu */
    public function manual(Request $request, string $type, int $id)
    {
        $model = QuickCover::find($type, $id);
        $request->validate(['image' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:' . QuickCover::maxKb($type)]]);
        QuickCover::save($model, $request->file('image'), $request->integer('slot') ?: null);

        return response()->json(['message' => __('Kapak kaydedildi.'), 'url' => QuickCover::url($model)]);
    }

    public function status(string $type, int $id)
    {
        $error = Cache::get(self::errorKey($type, $id));
        $alive = Cache::get(self::aliveKey($type, $id));

        return response()->json([
            'url' => QuickCover::url(QuickCover::find($type, $id)),
            'error_at' => $error['at'] ?? null,
            'error' => $error['message'] ?? null,
            // saniye cinsinden "en son ne zaman haber verdi" (saat farkı sorun olmasın diye sunucuda hesaplanır)
            'alive_ago' => $alive ? round((now()->getTimestampMs() - $alive['at']) / 1000, 1) : null,
            'closed' => (bool) ($alive['closed'] ?? false),
        ]);
    }

    private static function aliveKey(string $type, int $id): string
    {
        return "chatgpt-image-alive:{$type}:{$id}";
    }

    private static function errorKey(string $type, int $id): string
    {
        return "chatgpt-image-error:{$type}:{$id}";
    }
}
