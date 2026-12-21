<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Zamanlanmış görevlerin (cron) günlük karnesi: her görev için günde tek satır (kaç kez çalıştı, atlandı, hata verdi).
 * Yönetim › Raporlar › Günlük rapor bunu gösterir (App\Support\CronRuns).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cron_runs', function (Blueprint $table) {
            $table->id();
            $table->date('date');
            $table->string('task', 120);
            $table->unsignedInteger('runs')->default(0);
            $table->unsignedInteger('skipped')->default(0);
            $table->unsignedInteger('failed')->default(0);
            $table->timestamp('first_at')->nullable();
            $table->timestamp('last_at')->nullable();
            $table->unsignedInteger('last_ms')->nullable();
            $table->string('last_output', 500)->nullable();
            $table->string('last_error', 500)->nullable();
            $table->unique(['date', 'task']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cron_runs');
    }
};
