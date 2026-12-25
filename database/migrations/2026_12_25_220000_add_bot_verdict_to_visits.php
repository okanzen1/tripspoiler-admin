<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Robot elemesi (App\Services\VisitJudge): asn / network = IP'nin ait olduğu ağ (site yazar: visits:network),
 * bot_reason = neden robot sayıldı (NULL = insan), judged_at = panel ne zaman baktı (NULL = henüz bakılmadı).
 * Kayıt silinmez; kural değişirse judged_at boşaltılıp yeniden bakılır.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('visits', function (Blueprint $table) {
            $table->unsignedBigInteger('asn')->nullable();
            $table->string('network', 120)->nullable();
            $table->string('bot_reason', 20)->nullable()->index();
            $table->timestamp('judged_at')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::table('visits', function (Blueprint $table) {
            $table->dropIndex(['bot_reason']);
            $table->dropIndex(['judged_at']);
            $table->dropColumn(['asn', 'network', 'bot_reason', 'judged_at']);
        });
    }
};
