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
        // Betik ChatGPT'nin hata verdiğini bildirir (ör. "rate limit"): panel düğmesi kırmızı olur
        if (!$request->hasFile('image') && $request->filled('error')) {
            Cache::put(self::errorKey($type, $id), ['at' => now()->getTimestampMs(), 'message' => mb_substr((string) $request->input('error'), 0, 200)], now()->addHours(6));

            return response()->json(['message' => 'ok']);
        }
        $request->validate(['image' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:' . QuickCover::maxKb($type)]]);
        QuickCover::save($model, $request->file('image'));
        Cache::forget(self::errorKey($type, $id));

        return response()->json(['message' => __('Kapak kaydedildi.'), 'url' => QuickCover::url($model)]);
    }

    public function status(string $type, int $id)
    {
        $error = Cache::get(self::errorKey($type, $id));

        return response()->json([
            'url' => QuickCover::url(QuickCover::find($type, $id)),
            'error_at' => $error['at'] ?? null,
            'error' => $error['message'] ?? null,
        ]);
    }

    private static function errorKey(string $type, int $id): string
    {
        return "chatgpt-image-error:{$type}:{$id}";
    }
}
