<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tumblr'a gönderilen bloglar (Yönetim › Tumblr). Her gönderim bir satır; hata olursa post_id boş, error dolu.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tumblr_posts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('blog_id')->constrained()->cascadeOnDelete();
            $table->string('post_id', 64)->nullable();
            $table->boolean('manual')->default(false);
            $table->string('error', 500)->nullable();
            $table->timestamps();
            $table->index(['blog_id', 'post_id']);
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tumblr_posts');
    }
};
