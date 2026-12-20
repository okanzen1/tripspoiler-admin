<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Metricool'un ücretsiz planı bitti (Aralık 2026); planlı kalan paylaşımları artık panel gönderir.
 * Instagram ve TikTok profillerine bakılarak doğrulandı: Metricool 16 Aralık 2026'ya kadar planlananları paylaştı, sonrakileri paylaşmadı.
 *  - 17 Aralık'tan önce planlanmış, durumu güncellenmemiş kayıtlar: yayınlandı (Metricool gönderdi).
 *  - Sonrakiler: panelin kaydı olur (Metricool kimliği silinir) ve eski sıralarıyla, çalıştırıldığı günden başlayarak günde bir yazı
 *    olacak şekilde yeniden tarihlenir (yazının iki platformu aynı gün, kendi saatinde; ilk yazı bugün).
 */
return new class extends Migration
{
    public function up(): void
    {
        $tz = config('app.timezone');
        $cutoff = '2026-12-17 00:00:00'; // tarihler veritabanında panel saatiyle (Europe/Istanbul) durur

        DB::table('social_posts')->where('status', 'scheduled')->whereNotNull('metricool_post_id')
            ->where('shared_at', '<', $cutoff)
            ->update(['status' => 'published', 'published_at' => DB::raw('shared_at'), 'updated_at' => now()]);

        $posts = DB::table('social_posts')->where('status', 'scheduled')->whereNotNull('metricool_post_id')
            ->orderBy('shared_at')->orderBy('id')->get();
        // yazı sırası: ilk planlanma zamanına göre
        $order = $posts->groupBy(fn ($p) => $p->blog_id ?? 'post-' . $p->id)->keys()->values();
        $now = now($tz);

        foreach ($posts as $post) {
            $day = $order->search($post->blog_id ?? 'post-' . $post->id);
            $old = Carbon::parse($post->shared_at, $tz);
            $at = $now->copy()->startOfDay()->addDays($day)->setTime($old->hour, $old->minute);
            // bugünün saati geçtiyse birkaç dakika sonra
            if ($at->lt($now)) {
                $at = $now->copy()->addMinutes(5)->second(0);
            }
            DB::table('social_posts')->where('id', $post->id)->update([
                'shared_at' => $at->format('Y-m-d H:i:s'),
                'metricool_post_id' => null,
                'attempts' => 0,
                'attempted_at' => null,
                'error' => null,
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        // geri alınamaz (eski Metricool kimlikleri ve tarihleri tutulmadı)
    }
};
