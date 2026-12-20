<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Otomatik paylaşım kanallarına (Bluesky, Mastodon, Telegram, Facebook sayfası, Threads) gönderilen bloglar ve
 * aktiviteler (App\Services\Channels). Her gönderim bir satır; hata olursa remote_id boş, error dolu.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('channel_posts', function (Blueprint $table) {
            $table->id();
            $table->string('channel', 20);
            $table->foreignId('blog_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('activity_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('remote_id', 191)->nullable();
            $table->string('url', 500)->nullable();
            $table->boolean('manual')->default(false);
            $table->string('error', 500)->nullable();
            $table->timestamps();
            $table->index(['channel', 'blog_id', 'remote_id']);
            $table->index(['channel', 'activity_id', 'remote_id']);
            $table->index(['channel', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('channel_posts');
    }
};
