<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Bir kayıt artık birkaç kez pinlenebilir (her seferinde başka resim ve başka başlık/açıklama açısı):
 * hangi turda (1., 2., 3. pin), hangi açıyla, hangi başlıkla ve hangi resimle gittiği saklanır.
 * Sadece panel kullanır; site bu sütunlara dayanmaz. Eski satırlarda boş = ilk pin, ana açı, ilk resim.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pinterest_pins', function (Blueprint $table) {
            $table->unsignedTinyInteger('round')->nullable()->after('attraction_id');
            $table->string('angle', 32)->nullable()->after('round');
            $table->string('image_path', 500)->nullable()->after('angle');
            $table->string('title', 200)->nullable()->after('image_path'); // pinin kendi başlığı (açıya göre)
        });
    }

    public function down(): void
    {
        Schema::table('pinterest_pins', function (Blueprint $table) {
            $table->dropColumn(['round', 'angle', 'image_path', 'title']);
        });
    }
};
