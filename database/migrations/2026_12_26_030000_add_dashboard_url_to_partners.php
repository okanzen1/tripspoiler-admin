<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Partnerin kazanç paneli: kazancı gördüğümüz sayfanın adresi (yalnızca panelde düğme). İki kez çalışabilir. */
return new class extends Migration
{
    private const URLS = [
        'megapass' => 'https://affiliate.megapass.com/login',
        'getyourguide' => 'https://partner.getyourguide.com/en-us/dashboard/analytics/bookings',
        'stay22' => 'https://hub.stay22.com',
    ];

    public function up(): void
    {
        if (!Schema::hasColumn('partners', 'dashboard_url')) {
            Schema::table('partners', fn (Blueprint $table) => $table->string('dashboard_url', 500)->nullable());
        }
        foreach (self::URLS as $slug => $url) {
            DB::table('partners')->where('slug', $slug)->whereNull('dashboard_url')->update(['dashboard_url' => $url]);
        }
    }

    public function down(): void
    {
        Schema::table('partners', fn (Blueprint $table) => $table->dropColumn('dashboard_url'));
    }
};
