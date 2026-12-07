<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sosyal medya (Instagram / TikTok, Metricool üzerinden) için ChatGPT bağlantısının (routes/ai.php, /mcp/social) kayıtları:
 *  - social_images: hazırlanan (1080x1350) ve dışarıdan yüklenen görseller; dosyalar media diskinde "social/" altında, herkese açık.
 *  - social_posts: paylaşılan yazılar (platform, tarih, görsel, Metricool kimliği, durum).
 * Ön yüz (tripspoiler.com) bu tabloları kullanmaz.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('social_images', function (Blueprint $table) {
            $table->id();
            $table->foreignId('blog_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('kind', 20); // generated | uploaded
            $table->string('layout', 20)->nullable(); // titled | clean (hazırlananlar)
            $table->string('path', 255);
            $table->unsignedInteger('width');
            $table->unsignedInteger('height');
            $table->unsignedInteger('bytes');
            $table->string('source_url', 1000)->nullable();
            $table->timestamps();
        });

        Schema::create('social_posts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('blog_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('platform', 20); // instagram | tiktok
            $table->string('status', 20); // scheduled | published | failed | cancelled
            $table->timestamp('shared_at')->nullable(); // yayın (ya da planlanan yayın) zamanı
            $table->string('image_url', 1000)->nullable();
            $table->string('metricool_post_id', 100)->nullable();
            $table->text('caption')->nullable();
            $table->text('error')->nullable();
            $table->timestamps();

            $table->index(['blog_id', 'platform']);
            $table->index('shared_at');
            $table->unique(['platform', 'metricool_post_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('social_posts');
        Schema::dropIfExists('social_images');
    }
};
