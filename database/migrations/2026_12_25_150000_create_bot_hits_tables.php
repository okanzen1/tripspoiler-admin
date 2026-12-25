<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Robot ziyaretleri (Googlebot, Bingbot, GPTBot, facebookexternalhit, AhrefsBot…). Site yazar: istekler tampon dosyaya satır
 * ekler, 10 dakikada bir tripspoiler/app/Console/Commands/BotTrafficAggregate.php toplar. Panel › Analitik › Robotlar okur.
 * Bunlar trafiğe (visits) eklenmez. IP yok; Googlebot / Bingbot için yalnızca DNS'ten doğrulandı / sahte sayısı.
 *   bot_hits         gün + bot + adres başına tek satır (180 gün saklanır)
 *   bot_hits_hourly  saat + bot başına tek satır (saat saat grafik; 30 gün saklanır)
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bot_hits', function (Blueprint $table) {
            $table->id();
            $table->date('date');
            $table->string('bot', 40);
            $table->string('family', 10); // search | ai | social | seo | other
            $table->string('path', 255);
            $table->unsignedInteger('hits')->default(0);
            $table->unsignedInteger('s2xx')->default(0);
            $table->unsignedInteger('s3xx')->default(0);
            $table->unsignedInteger('s4xx')->default(0);
            $table->unsignedInteger('s5xx')->default(0);
            $table->unsignedBigInteger('ms_sum')->default(0);
            $table->unsignedInteger('cache_hits')->default(0);
            $table->unsignedInteger('verified')->default(0);
            $table->unsignedInteger('fake')->default(0);
            $table->dateTime('last_at')->nullable();

            $table->unique(['date', 'bot', 'path']);
            $table->index(['date', 'family']);
        });

        Schema::create('bot_hits_hourly', function (Blueprint $table) {
            $table->id();
            $table->dateTime('hour');
            $table->string('bot', 40);
            $table->string('family', 10);
            $table->unsignedInteger('hits')->default(0);

            $table->unique(['hour', 'bot']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bot_hits_hourly');
        Schema::dropIfExists('bot_hits');
    }
};
