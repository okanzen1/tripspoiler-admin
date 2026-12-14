<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Mağaza (sitede /shop): satış yapmayız, seçtiğimiz satıcıların ürünlerini tanıtırız. Ziyaretçi talep gönderir,
 * talep satıcıya TripSpoiler üzerinden iletilir. Ürünler şehre bağlı değildir (her yere kargo); kategoriyle ayrılır.
 * Satıcının gerçek e-postası şifreli tutulur ve sitede hiç görünmez.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shop_categories', function (Blueprint $table) {
            $table->id();
            $table->json('name');                                   // çok dilli
            $table->string('slug')->unique();                       // sitede ?category=slug
            $table->boolean('active')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('shop_sellers', function (Blueprint $table) {
            $table->id();
            $table->string('name');                                 // sitede "Sold by …"
            $table->text('contact_email');                          // şifreli; sadece aracı mail sistemi kullanır
            $table->json('about')->nullable();                      // kısa tanıtım, çok dilli
            $table->boolean('active')->default(true);
            $table->timestamps();
        });

        Schema::create('shop_products', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shop_seller_id')->constrained()->restrictOnDelete();
            $table->foreignId('shop_category_id')->nullable()->constrained()->nullOnDelete();
            $table->json('name');
            $table->string('slug')->unique();
            $table->json('slugs')->nullable();                      // dillere göre adres (HasLocalizedSlugs)
            $table->json('description')->nullable();
            $table->json('highlights')->nullable();
            $table->json('features')->nullable();
            $table->json('sizing')->nullable();
            $table->json('shipping')->nullable();
            $table->json('meta_title')->nullable();
            $table->json('meta_description')->nullable();
            $table->json('request_fields')->nullable();             // talep formunda sorulanlar: quantity, size, color, measurements
            $table->boolean('is_featured')->default(false);
            $table->boolean('active')->default(false);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();

            $table->index(['active', 'sort_order']);
        });

        Schema::create('shop_product_images', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shop_product_id')->constrained()->cascadeOnDelete();
            $table->string('path');
            $table->unsignedSmallInteger('width')->nullable();
            $table->unsignedSmallInteger('height')->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0); // 0 = kapak
            $table->timestamps();
        });

        // Ürün sayfasının SSS'leri ve yorumları mevcut tablolarda (genel SSS / genel yorum: bütün bağlar boş)
        Schema::table('faqs', function (Blueprint $table) {
            $table->foreignId('shop_product_id')->nullable()->after('activity_id')->constrained()->cascadeOnDelete();
        });
        Schema::table('reviews', function (Blueprint $table) {
            $table->foreignId('shop_product_id')->nullable()->after('activity_id')->constrained()->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('reviews', fn (Blueprint $table) => $table->dropConstrainedForeignId('shop_product_id'));
        Schema::table('faqs', fn (Blueprint $table) => $table->dropConstrainedForeignId('shop_product_id'));
        Schema::dropIfExists('shop_product_images');
        Schema::dropIfExists('shop_products');
        Schema::dropIfExists('shop_sellers');
        Schema::dropIfExists('shop_categories');
    }
};
