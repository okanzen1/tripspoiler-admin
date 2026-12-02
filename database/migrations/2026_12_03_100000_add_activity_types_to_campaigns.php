<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Kampanya ürün düğmelerine bağlanır: partnerin hangi ürün türlerinde (pass / product / package) geçerli ve indirim yüzdesi.
 * Seçiliyse sitede o partnerin bu türdeki ürünlerinde "Bilet al" linki kampanya koduyla gider, düğmede "-%X" yazar.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('campaigns', function (Blueprint $table) {
            $table->json('activity_types')->nullable()->after('code');
            $table->unsignedTinyInteger('discount_percent')->nullable()->after('activity_types');
        });

        // Megapass'ın mevcut iki kodu (panelde Megapass tablosundaki gibi)
        DB::table('campaigns')->where('code', 'TRIPPASS')->update(['activity_types' => json_encode(['pass']), 'discount_percent' => 5]);
        DB::table('campaigns')->where('code', 'TRIPACTIVITE')->update(['activity_types' => json_encode(['product', 'package']), 'discount_percent' => 5]);
    }

    public function down(): void
    {
        Schema::table('campaigns', function (Blueprint $table) {
            $table->dropColumn(['activity_types', 'discount_percent']);
        });
    }
};
