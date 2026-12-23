<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tatil Takvimi (sitede /holidays/{ülke}/{yıl}): ülkelerin resmi tatilleri ve uzun hafta sonları.
 * Bilgi ücretsiz Nager.Date servisinden ayda bir çekilir (App\Services\Holidays); site yalnızca bu tablolardan okur.
 * holiday_names: tatil adlarının (İngilizce ad başına tek satır) 11 dile çevirisi.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('public_holidays', function (Blueprint $table) {
            $table->id();
            $table->char('country_code', 2);
            $table->unsignedSmallInteger('year');
            $table->date('date');
            $table->string('local_name', 191);
            $table->string('name', 191);
            $table->boolean('tentative')->default(false);
            $table->boolean('global')->default(true);
            $table->json('counties')->nullable();
            $table->json('types')->nullable();
            $table->index(['country_code', 'year']);
            $table->index('name');
        });

        Schema::create('holiday_long_weekends', function (Blueprint $table) {
            $table->id();
            $table->char('country_code', 2);
            $table->unsignedSmallInteger('year');
            $table->date('start_date');
            $table->date('end_date');
            $table->unsignedTinyInteger('day_count');
            $table->json('bridge_days')->nullable();
            $table->index(['country_code', 'year']);
        });

        Schema::create('holiday_names', function (Blueprint $table) {
            $table->id();
            $table->string('name', 191)->unique();
            $table->json('translations')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('holiday_names');
        Schema::dropIfExists('holiday_long_weekends');
        Schema::dropIfExists('public_holidays');
    }
};
