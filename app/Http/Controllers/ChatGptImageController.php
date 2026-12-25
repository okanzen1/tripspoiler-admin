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
        $slot = $request->integer('slot') ?: null;
        // Betik ChatGPT sekmesi açıkken 20 sn'de bir (7.2 ve öncesi 10 sn) "buradayım" der; sekme kapanınca "closed"
        // (panel hemen sıradakine geçer). En sık gelen istek bu: kayda hiç bakılmaz, tek önbellek satırı yazılır.
        if (!$request->hasFile('image') && $request->filled('alive')) {
            Cache::put(self::aliveKey($type, $id, $slot), ['at' => now()->getTimestampMs(), 'closed' => $request->input('alive') === 'closed'], now()->addMinutes(30));

            return response()->json(['message' => 'ok']);
        }
        $model = QuickCover::find($type, $id);
        // Betik ChatGPT'nin hata verdiğini bildirir (ör. "rate limit"): panel düğmesi kırmızı olur
        if (!$request->hasFile('image') && $request->filled('error')) {
            $message = mb_substr((string) $request->input('error'), 0, 400);
            Cache::put(self::errorKey($type, $id, $slot), ['at' => now()->getTimestampMs(), 'message' => $message], now()->addHours(6));
            Cache::forget(self::claimKey($type, $id, $slot)); // yapamadı: başka profil alabilsin
            $status = preg_match('/takıldı|stuck/iu', $message) ? 'stuck'
                : (preg_match('/sınır|limit|too many|çok fazla/iu', $message) ? 'limit' : 'error');
            self::log($request, $type, $model, $status, $message);

            return response()->json(['message' => 'ok']);
        }
        $request->validate(['image' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:' . QuickCover::maxKb($type)]]);
        // Aynı resim tekrar geldi (betik cevabı alamayıp yeniden denedi): ikinci kez kaydedilmez, ilk cevap döner
        $sameKey = 'chatgpt-image-posted:' . $type . ':' . $id . ':' . ($slot ?: 0) . ':' . md5_file($request->file('image')->getRealPath());
        if ($done = Cache::get($sameKey)) {
            return response()->json($done);
        }
        try {
            QuickCover::save($model, $request->file('image'), $slot);
        } catch (\Throwable $e) {
            // Kaydedilemedi: sebep betiğe ve Resim üretim merkezine yazılsın (sunucu kaydına bakmadan anlaşılsın)
            report($e);
            $reason = class_basename($e) . ': ' . mb_substr($e->getMessage(), 0, 300);
            self::log($request, $type, $model, 'error', 'Panel kaydedemedi · ' . $reason);

            return response()->json(['message' => $reason], 500);
        }
        Cache::forget(self::errorKey($type, $id, $slot));
        Cache::forget(self::claimKey($type, $id, $slot));
        self::markSlot($type, $id, $slot, $model);
        self::log($request, $type, $model, 'saved');
        $answer = ['message' => __('Kapak kaydedildi.'), 'url' => QuickCover::url($model)];
        Cache::put($sameKey, $answer, now()->addMinutes(30));

        return response()->json($answer);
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
        $slot = $request->integer('slot') ?: null;
        QuickCover::save($model, $request->file('image'), $slot);
        self::markSlot($type, $id, $slot, $model);

        return response()->json(['message' => __('Kapak kaydedildi.'), 'url' => QuickCover::url($model)]);
    }

    public function status(Request $request, string $type, int $id)
    {
        // Aktivitede her resim yeri (slot 1-6) ayrı iş: durum, "buradayım", hata ve gelen resim o yere göre tutulur.
        // Böylece birden çok Chrome profili / araç aynı aktivitenin farklı resimlerini aynı anda yaparken birbirinin
        // "kapandı", "sınır doldu" ya da "resim geldi" haberini kendininmiş sanmaz.
        $slot = $request->integer('slot') ?: null;
        $error = Cache::get(self::errorKey($type, $id, $slot));
        $alive = Cache::get(self::aliveKey($type, $id, $slot));
        $saved = $slot ? Cache::get(self::slotKey($type, $id, $slot)) : null;
        // Sıra bir resmi açmadan önce "bunu ben alıyorum" der (claim = o Chrome profilinin kimliği). İlk soran alır;
        // 25 dk içinde başka profil sorarsa claimed=false döner ve o profil bu resmi açmaz (aynı resim iki kez yapılmasın)
        $claim = mb_substr((string) $request->query('claim', ''), 0, 40);
        if ($claim !== '') {
            Cache::add(self::claimKey($type, $id, $slot), $claim, now()->addMinutes(25));
        }

        return response()->json([
            // resim yeri sorulduysa o yere gelen resim (yoksa boş); değilse kaydın resmi
            'url' => $slot ? ($saved['url'] ?? '') : QuickCover::url(QuickCover::find($type, $id)),
            'error_at' => $error['at'] ?? null,
            'error' => $error['message'] ?? null,
            // saniye cinsinden "en son ne zaman haber verdi" (saat farkı sorun olmasın diye sunucuda hesaplanır)
            'alive_ago' => $alive ? round((now()->getTimestampMs() - $alive['at']) / 1000, 1) : null,
            'closed' => (bool) ($alive['closed'] ?? false),
            // aktivite: bu resim yeri son 3 günde (başka profilde de olsa) yapıldı mı → toplu sıra atlar
            'slot_done' => $slot ? (bool) $saved : null,
            'claimed' => $claim !== '' ? Cache::get(self::claimKey($type, $id, $slot)) === $claim : null,
            // betiğin resmi göndereceği imzalı adres: sıra bunu saklamaz, açarken buradan alır (6 saat geçerli, hep taze)
            'auto' => QuickCover::autoUrl($type, $id, $slot),
        ]);
    }

    /** Resim yerine resim geldi: adresi 3 gün saklanır (öbür profillerin sırası bu yeri atlar, panel "geldi"yi buradan anlar) */
    private static function markSlot(string $type, int $id, ?int $slot, $model): void
    {
        if ($slot) {
            Cache::put(self::slotKey($type, $id, $slot), ['url' => QuickCover::url($model) ?? '', 'at' => now()->getTimestampMs()], now()->addDays(3));
        }
    }

    private static function aliveKey(string $type, int $id, ?int $slot = null): string
    {
        return "chatgpt-image-alive:{$type}:{$id}" . ($slot ? ":{$slot}" : '');
    }

    private static function claimKey(string $type, int $id, ?int $slot = null): string
    {
        return "chatgpt-image-claim:{$type}:{$id}" . ($slot ? ":{$slot}" : '');
    }

    private static function slotKey(string $type, int $id, int $slot): string
    {
        return "chatgpt-image-slot:{$type}:{$id}:{$slot}";
    }

    private static function errorKey(string $type, int $id, ?int $slot = null): string
    {
        return "chatgpt-image-error:{$type}:{$id}" . ($slot ? ":{$slot}" : '');
    }
}
