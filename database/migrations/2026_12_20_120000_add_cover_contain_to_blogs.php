<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Dik resimden yapılan kapak: sitede blogun basık üst alanında resmin tamamı gösterilir (yanlar bulanık)
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('blogs', function (Blueprint $table) {
            $table->boolean('cover_contain')->default(false)->after('cover_focus');
        });
    }

    public function down(): void
    {
        Schema::table('blogs', function (Blueprint $table) {
            $table->dropColumn('cover_contain');
        });
    }
};
