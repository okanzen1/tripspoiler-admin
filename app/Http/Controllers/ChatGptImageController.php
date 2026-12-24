<?php

namespace App\Http\Controllers;

use App\Support\QuickCover;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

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
            $message = mb_substr((string) $request->input('error'), 0, 400);
            Cache::put(self::errorKey($type, $id), ['at' => now()->getTimestampMs(), 'message' => $message], now()->addHours(6));
            $status = preg_match('/takıldı|stuck/iu', $message) ? 'stuck'
                : (preg_match('/sınır|limit|too many|çok fazla/iu', $message) ? 'limit' : 'error');
            self::log($request, $type, $model, $status, $message);

            return response()->json(['message' => 'ok']);
        }
        $request->validate(['image' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:' . QuickCover::maxKb($type)]]);
        try {
            QuickCover::save($model, $request->file('image'), $request->integer('slot') ?: null);
        } catch (\Throwable $e) {
            // Kaydedilemedi: sebep betiğe ve Resim üretim merkezine yazılsın (sunucu kaydına bakmadan anlaşılsın)
            report($e);
            $reason = class_basename($e) . ': ' . mb_substr($e->getMessage(), 0, 300);
            self::log($request, $type, $model, 'error', 'Panel kaydedemedi · ' . $reason);

            return response()->json(['message' => $reason], 500);
        }
        Cache::forget(self::errorKey($type, $id));
        // aktivite resim yeri (1-6) yapıldı: öbür Chrome profilinin sırası aynı yeri bir daha yapmasın (bkz. status → slot_done)
        if ($slot = $request->integer('slot')) {
            Cache::put(self::slotKey($type, $id, $slot), true, now()->addDays(3));
        }
        self::log($request, $type, $model, 'saved');

        return response()->json(['message' => __('Kapak kaydedildi.'), 'url' => QuickCover::url($model)]);
    }

    /** Resim üretim merkezi için kayıt (betik 5.0+ hangi araçla yapıldığını ve başlığı gönderir; eskisi hep ChatGPT) */
    private static function log(Request $request, string $type, $model, string $status, ?string $message = null): void
    {
        try {
            $title = (string) ($request->input('title') ?: ($model->title ?? $model->name ?? $model->heading ?? ''));
            DB::table('image_generation_logs')->insert([
                'engine' => array_key_exists((string) $request->input('engine'), ImageCenterController::ENGINES) ? (string) $request->input('engine') : 'chatgpt',
                'type' => $type,
                'model_id' => $model->getKey(),
                'title' => mb_substr(is_string($title) ? $title : '', 0, 250) ?: null,
                'status' => $status,
                'message' => $message,
                'created_at' => now(),
            ]);
        } catch (\Throwable) {
            // kayıt tutulamadı (ör. tablo henüz yok): resim kaydı yine de geçerli
        }
    }

    /** Panelde "Kopyaladığın resmi kaydet" (giriş gerekir): blog ve alan kendi adresini kullanır, yerler bunu */
    public function manual(Request $request, string $type, int $id)
    {
        $model = QuickCover::find($type, $id);
        $request->validate(['image' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:' . QuickCover::maxKb($type)]]);
        QuickCover::save($model, $request->file('image'), $request->integer('slot') ?: null);

        return response()->json(['message' => __('Kapak kaydedildi.'), 'url' => QuickCover::url($model)]);
    }

    public function status(Request $request, string $type, int $id)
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
            // aktivite: bu resim yeri son 3 günde (başka profilde de olsa) yapıldı mı
            'slot_done' => $request->integer('slot') ? Cache::has(self::slotKey($type, $id, $request->integer('slot'))) : null,
            // betiğin resmi göndereceği imzalı adres: sıra bunu saklamaz, açarken buradan alır (6 saat geçerli, hep taze)
            'auto' => QuickCover::autoUrl($type, $id, $request->integer('slot') ?: null),
        ]);
    }

    private static function aliveKey(string $type, int $id): string
    {
        return "chatgpt-image-alive:{$type}:{$id}";
    }

    private static function slotKey(string $type, int $id, int $slot): string
    {
        return "chatgpt-image-slot:{$type}:{$id}:{$slot}";
    }

    private static function errorKey(string $type, int $id): string
    {
        return "chatgpt-image-error:{$type}:{$id}";
    }
}
