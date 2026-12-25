<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Tıklama türü: 'activity' | 'hotel' | 'car' (App\Models\AffiliateClick::TYPES). Yeni tıklamalarda site yazar.
 * Eski kayıtlarda yalnızca kesin bilinen doldurulur (aktivitesi yazılı olan); gerisi boş kalır, panelde "Diğer" görünür.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('affiliate_clicks', 'type')) {
            Schema::table('affiliate_clicks', fn (Blueprint $table) => $table->string('type', 20)->nullable()->after('partner'));
        }

        DB::table('affiliate_clicks')->whereNull('type')->whereNotNull('activity_id')->update(['type' => 'activity']);
    }

    public function down(): void
    {
        if (Schema::hasColumn('affiliate_clicks', 'type')) {
            Schema::table('affiliate_clicks', fn (Blueprint $table) => $table->dropColumn('type'));
        }
    }
};
