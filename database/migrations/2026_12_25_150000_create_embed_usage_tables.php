<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Gömülebilir araçlarımızın (tatil listesi, yerel saat, mesafe… /embed/*) kullanıldığı siteler. Site yazar:
 * istekler önce tampon dosyaya satır yazar, tripspoiler/app/Console/Commands/EmbedUsageAggregate 10 dakikada bir buraya işler.
 * Gizlilik: IP, tarayıcı bilgisi, çerez yok; yalnızca gömüldüğü sayfanın alan adı + yolu (soru işaretinden sonrası atılır).
 *
 *  - embed_usage_daily: (gün, site, sayfa, araç, anahtar, dil, tema) başına tek satır; hash = bu alanların sha1'i (tekil anahtar kısa kalsın).
 *    views gerçek görüntüleme, bot_views botlar (ayrı sayılır). 400 günden eskiler her gece silinir (routes/console.php).
 *  - embed_sites: site başına ilk / son görülme (yeni site uyarısı) ve "kaynak bağlantısı duruyor mu" kontrolünün sonucu.
 * Panel › Analitik › Gömülü araçlar okur (App\Services\EmbedUsageStats).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('embed_usage_daily', function (Blueprint $table) {
            $table->id();
            $table->date('date');
            $table->char('hash', 40);
            $table->string('host', 190);
            $table->string('path', 255);
            $table->string('widget', 40);
            $table->string('widget_key', 120)->default('');
            $table->string('lang', 10);
            $table->string('theme', 10);
            $table->unsignedInteger('views')->default(0);
            $table->unsignedInteger('bot_views')->default(0);
            $table->dateTime('first_seen_at');
            $table->dateTime('last_seen_at');

            $table->unique(['date', 'hash']);
            $table->index(['host', 'date']);
            $table->index('date');
        });

        Schema::create('embed_sites', function (Blueprint $table) {
            $table->id();
            $table->string('host', 190)->unique();
            $table->dateTime('first_seen_at');
            $table->dateTime('last_seen_at');
            $table->string('link_status', 20)->nullable(); // found | missing | error
            $table->string('link_checked_url', 500)->nullable();
            $table->string('link_note', 255)->nullable();
            $table->dateTime('link_checked_at')->nullable();

            $table->index('first_seen_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('embed_sites');
        Schema::dropIfExists('embed_usage_daily');
    }
};
