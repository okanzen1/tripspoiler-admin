<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Paylaşımları Metricool yerine panel kendisi yapar (App\Services\Social\SocialPublisher, social:publish):
 *  - external_id: platformdaki kimlik (Instagram gönderi kimliği; TikTok'ta önce publish_id, yayına girince gönderi kimliği)
 *  - attempts / attempted_at: başarısız denemeler (en fazla 3, aralarında bekleme). Var olan (Metricool) kayıtlar 3 sayılır, gönderilmez.
 * Ön yüz bu tabloyu kullanmaz.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('social_posts', function (Blueprint $table) {
            $table->string('external_id', 100)->nullable()->after('metricool_post_id');
            $table->unsignedTinyInteger('attempts')->default(0)->after('error');
            $table->timestamp('attempted_at')->nullable()->after('attempts');
            $table->index(['status', 'shared_at']);
        });

        // şimdiye kadarki kayıtların hepsi Metricool'dan: panel bunları bir daha göndermesin
        \Illuminate\Support\Facades\DB::table('social_posts')->update(['attempts' => 3]);
    }

    public function down(): void
    {
        Schema::table('social_posts', function (Blueprint $table) {
            $table->dropIndex(['status', 'shared_at']);
            $table->dropColumn(['external_id', 'attempts', 'attempted_at']);
        });
    }
};
