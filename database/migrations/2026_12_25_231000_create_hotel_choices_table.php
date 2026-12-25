<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Otellerde bizim seçimlerimiz (gizle, öne al, kendi resmimiz). Ortağın (Stay22) şartı: otelin adı, resmi, puanı,
    // bağlantısı SAKLANMAZ; yalnızca numarası (hotel_id) ve seçim durur. Satır ancak bir seçim yapılınca açılır.
    // Site aynı tabloyu okur (tripspoiler: App\Support\Stays)
    public function up(): void
    {
        if (Schema::hasTable('hotel_choices')) {
            return;
        }
        Schema::create('hotel_choices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('city_id')->constrained()->cascadeOnDelete();
            $table->string('hotel_id', 191);
            $table->boolean('hidden')->default(false);
            $table->boolean('featured')->default(false);
            $table->string('image')->nullable();
            $table->timestamps();
            $table->unique(['city_id', 'hotel_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hotel_choices');
    }
};
