<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Banner resim geçmişi: anasayfa hero'su ve sayfa bannerlarına (genel / şehre özel, masaüstü / telefon) yüklenen her resim
 * burada kalır. Yeni resim yüklenince ya da resim kaldırılınca eskisi silinmez; panelde "Bunu kullan" ile geri seçilir.
 * Yol bu tabloda durduğu için gece temizliği (media:prune) dosyaya dokunmaz. Ön yüz bu tabloyu kullanmaz.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('image_history', function (Blueprint $table) {
            $table->id();
            $table->string('slot', 120); // hero | hero_mobile | banner:{sayfa}:{şehir id ya da 0}[:mobile]
            $table->string('path', 255);
            $table->timestamps();

            $table->unique(['slot', 'path']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('image_history');
    }
};
