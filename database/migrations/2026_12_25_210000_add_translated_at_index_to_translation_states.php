<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * "Çevirisi eksik" listesi artık artımlı yenilenir (App\Support\TranslationTodo::incremental): son yenilemeden sonra
 * çevirisi kaydedilen kayıtlar translated_at ile bulunur. Site bu dizine dayanmaz.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('translation_states', function (Blueprint $table) {
            $table->index(['translatable_type', 'translated_at'], 'translation_states_type_translated_at');
        });
    }

    public function down(): void
    {
        Schema::table('translation_states', function (Blueprint $table) {
            $table->dropIndex('translation_states_type_translated_at');
        });
    }
};
