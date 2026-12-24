<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Ziyaretçi tablosundaki "trafikten düşür": kişinin ziyaret, partner tıklaması ve sayfa içi tıklama kayıtları buraya taşınır
 * (analitikte sayılmaz), 30 gün "geri al" ile geri konabilir, sonra silinir (App\Support\AnalyticsIps).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('dropped_visitors', function (Blueprint $table) {
            $table->id();
            $table->string('who', 128)->index();
            $table->text('ip')->nullable(); // şifreli
            $table->string('country', 2)->nullable();
            $table->string('city')->nullable();
            $table->unsignedInteger('views')->default(0);
            $table->unsignedInteger('clicks')->default(0);
            $table->longText('payload'); // {visits:[], affiliate_clicks:[], page_clicks:[]} ham satırlar
            $table->timestamp('created_at')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dropped_visitors');
    }
};
