<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Pinterest'e yer sayfaları (attractions) da gider: bir gönderim bir bloga, bir aktiviteye ya da bir yere aittir.
 * Sadece panel kullanır; site bu sütuna dayanmaz.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pinterest_pins', function (Blueprint $table) {
            $table->foreignId('attraction_id')->nullable()->after('activity_id')->constrained()->cascadeOnDelete();
            $table->index(['attraction_id', 'pin_id']);
        });
    }

    public function down(): void
    {
        Schema::table('pinterest_pins', function (Blueprint $table) {
            $table->dropIndex(['attraction_id', 'pin_id']);
            $table->dropConstrainedForeignId('attraction_id');
        });
    }
};
