<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Çeviri sırası (App\Support\TranslationQueue): kayıt başına TEK satır (type + record_id tekil). Aynı kayıt kaç kez
 * sıraya alınırsa alınsın satır bir tane kalır; sıra boyu hiçbir zaman "çevrilecek kayıt sayısı"nı geçemez.
 * (2026-12-25: jobs tablosunda 56.568 tekrarlı çeviri işi birikmişti.)
 * translation_stats: saat başı kaç kayıt / dil çevrildi, kaç hata, Google kaç kez yavaşlattı (panel durumu, günlük rapor).
 * Yalnızca panel kullanır; site bu tablolara bakmaz.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('translation_queue', function (Blueprint $table) {
            $table->id();
            $table->string('type', 40);
            $table->unsignedBigInteger('record_id');
            // 0 = panelden tek kayıt (öncelikli), 1 = diğer otomatik işler, 2 = toplu çeviri
            $table->unsignedTinyInteger('priority')->default(2);
            // "yeniden çevir": güncel olsa da baştan çevrilecek diller (null: yalnızca eksik / eskimiş diller)
            $table->json('forced_locales')->nullable();
            // pending: sırada · failed: denendi, olmadı (sebebi last_error; İngilizce değişince ya da elle tekrar sıraya girer)
            $table->string('status', 10)->default('pending');
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->string('source_hash', 64)->nullable();
            $table->text('last_error')->nullable();
            $table->timestamp('available_at')->nullable();
            $table->timestamp('reserved_at')->nullable();
            $table->timestamps();

            $table->unique(['type', 'record_id']);
            $table->index(['status', 'priority', 'available_at']);
        });

        Schema::create('translation_stats', function (Blueprint $table) {
            $table->dateTime('hour')->primary();
            $table->unsignedInteger('records')->default(0);
            $table->unsignedInteger('locales')->default(0);
            $table->unsignedInteger('errors')->default(0);
            $table->unsignedInteger('throttled')->default(0);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('translation_stats');
        Schema::dropIfExists('translation_queue');
    }
};
