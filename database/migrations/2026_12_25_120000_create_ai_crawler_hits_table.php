<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Yapay zekâ tarayıcılarının (GPTBot, ClaudeBot, PerplexityBot, ChatGPT-User…) okuduğu sayfalar. Site yazar
 * (tripspoiler/app/Http/Middleware/RecordAiCrawlers.php): her istek ayrı satır değil, (gün, bot, adres) başına tek satır
 * ve hits sayacı. 180 günden eskiler her gece silinir (routes/console.php). Panel › Analitik › Yapay zekâ okur.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_crawler_hits', function (Blueprint $table) {
            $table->id();
            $table->date('date');
            $table->string('bot', 40);
            $table->string('path', 255);
            $table->unsignedInteger('hits')->default(1);
            $table->timestamp('last_at')->nullable();

            $table->unique(['date', 'bot', 'path']);
            $table->index(['bot', 'date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_crawler_hits');
    }
};
