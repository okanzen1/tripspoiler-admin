<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Şehri boş satır = genel kart resmi (kart-booking…): şehrin kendi resmi yoksa sitede bu görünür
    public function up(): void
    {
        Schema::table('hotel_choices', fn (Blueprint $table) => $table->unsignedBigInteger('city_id')->nullable()->change());
    }

    public function down(): void
    {
        DB::table('hotel_choices')->whereNull('city_id')->delete();
        Schema::table('hotel_choices', fn (Blueprint $table) => $table->unsignedBigInteger('city_id')->nullable(false)->change());
    }
};
