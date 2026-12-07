<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Paylaşım kayıtlarına (social_posts) iki alan: gerçekleşen yayın zamanı ve gönderinin yayındaki adresi.
 * shared_at planlanan (ya da kaydedilen) zaman olarak kalır; published_at yalnızca yayın doğrulanınca dolar,
 * böylece "planlanan saat geçti" diye bir gönderi yayınlandı sayılmaz. Ön yüz bu tabloyu kullanmaz.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('social_posts', function (Blueprint $table) {
            $table->timestamp('published_at')->nullable()->after('shared_at');
            $table->string('post_url', 1000)->nullable()->after('metricool_post_id');
        });
    }

    public function down(): void
    {
        Schema::table('social_posts', function (Blueprint $table) {
            $table->dropColumn(['published_at', 'post_url']);
        });
    }
};
