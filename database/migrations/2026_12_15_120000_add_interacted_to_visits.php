<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * visits.interacted: sayfada gerçek el hareketi oldu mu (fare kıpırdadı, tekerlek, dokunma, tuş). Site yazar (track.js → /t/leave).
 * NULL = eski kayıt (bilgi yok), 0 = hiç hareket yok, 1 = hareket var. Panel bilgisayardan "Doğrudan" gelende bunu arar.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('visits', function (Blueprint $table) {
            $table->boolean('interacted')->nullable()->after('duration');
        });
    }

    public function down(): void
    {
        Schema::table('visits', function (Blueprint $table) {
            $table->dropColumn('interacted');
        });
    }
};
