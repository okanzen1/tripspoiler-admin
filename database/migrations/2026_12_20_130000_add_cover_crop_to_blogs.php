<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Dik resimden yapılan kapağın ayarları {x, y, zoom}: panelde tekrar açınca kaydırıcılar kaldığı yerde olsun
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('blogs', function (Blueprint $table) {
            $table->json('cover_crop')->nullable()->after('cover_contain');
        });
    }

    public function down(): void
    {
        Schema::table('blogs', function (Blueprint $table) {
            $table->dropColumn('cover_crop');
        });
    }
};
