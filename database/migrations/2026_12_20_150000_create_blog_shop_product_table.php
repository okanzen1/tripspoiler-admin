<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Bloga bağlı mağaza ürünleri (aktiviteler gibi): sitede yazının altında ürün kartları
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('blog_shop_product', function (Blueprint $table) {
            $table->foreignId('blog_id')->constrained()->cascadeOnDelete();
            $table->foreignId('shop_product_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('sort_order')->default(0);
            $table->primary(['blog_id', 'shop_product_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('blog_shop_product');
    }
};
