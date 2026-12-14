<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Mağaza talepleri: misafir ürün sayfasındaki formu doldurur, talep numarası (SR-12345) alır. Ad, e-posta, telefon,
 * ülke ve formdaki bütün cevaplar şifreli (site ve panel aynı APP_KEY); email_hash ile şifre açılmadan eşleşir.
 * Ürün / satıcı silinse de talep kalır (adı kayıtta durur). 12 ay sonra silinir.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shop_requests', function (Blueprint $table) {
            $table->id();
            $table->string('reference', 20)->unique();
            $table->foreignId('shop_product_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('shop_seller_id')->nullable()->constrained()->nullOnDelete();
            $table->string('product_name');                     // talep anındaki ürün adı (İngilizce)
            $table->text('name');                               // şifreli
            $table->text('email');                              // şifreli
            $table->string('email_hash', 64)->index();
            $table->text('phone')->nullable();                  // şifreli
            $table->text('details');                            // şifreli JSON: ülke, adet, beden, renk, ölçüler, mesaj
            $table->string('locale', 5)->default('en');
            $table->string('status', 20)->default('new')->index(); // new, replied, talking, closed
            $table->timestamp('consented_at')->nullable();      // "bilgilerim satıcıya TripSpoiler üzerinden iletilsin" onayı
            $table->timestamp('seller_replied_at')->nullable();
            $table->text('admin_note')->nullable();             // şifreli; sadece panelde
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shop_requests');
    }
};
