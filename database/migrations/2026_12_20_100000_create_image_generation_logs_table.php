<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Resim üretim merkezi: ChatGPT / Gemini betiğinin kaydettiği resimler ve hataları (ne kadar üretti, takıldı mı)
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('image_generation_logs', function (Blueprint $table) {
            $table->id();
            $table->string('engine', 16)->default('chatgpt'); // chatgpt | gemini
            $table->string('type', 32);
            $table->unsignedBigInteger('model_id');
            $table->string('title')->nullable();
            $table->string('status', 16); // saved | error | stuck | limit
            $table->text('message')->nullable();
            $table->timestamp('created_at')->useCurrent()->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('image_generation_logs');
    }
};
