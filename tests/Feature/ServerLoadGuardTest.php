<?php

namespace Tests\Feature;

use App\Support\ServerLoad;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Sunucu yükü koruması (App\Support\ServerLoad): yük yüksekken ağır arka plan işleri o tur atlanır, sebebi günlük
 * rapora yazılır; yük hiç düşmese de iş sonsuza dek beklemez.
 */
class ServerLoadGuardTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        ServerLoad::$fake = null;
        parent::tearDown();
    }

    public function test_busy_server_skips_task_and_writes_reason_to_daily_report(): void
    {
        config(['site.load_limit' => 6]);
        ServerLoad::$fake = 9.5;

        $this->assertTrue(ServerLoad::busy('translations:work'));
        $row = DB::table('cron_runs')->where('task', 'translations:work')->first();
        $this->assertNotNull($row);
        $this->assertStringContainsString('Sunucu yoğundu (yük 9.5 > 6)', $row->last_output);
        $this->assertSame('translations:work', Cache::get('server-load:last-skip')['task']);
    }

    public function test_quiet_server_or_disabled_guard_runs_task(): void
    {
        config(['site.load_limit' => 6]);
        ServerLoad::$fake = 2.0;
        $this->assertFalse(ServerLoad::busy('translations:work'));

        ServerLoad::$fake = 50.0;
        config(['site.load_limit' => 0]); // 0 = koruma kapalı
        $this->assertFalse(ServerLoad::busy('translations:work'));
        $this->assertSame(0, DB::table('cron_runs')->count());
    }

    public function test_task_skipped_too_long_runs_once_anyway(): void
    {
        config(['site.load_limit' => 6, 'site.load_max_skip_minutes' => 30]);
        ServerLoad::$fake = 12.0;

        $this->assertTrue(ServerLoad::busy('relations:fill'));
        $this->travel(31)->minutes();
        $this->assertFalse(ServerLoad::busy('relations:fill')); // 30 dk'dır atlanıyordu: bu tur çalışır
        $this->assertTrue(ServerLoad::busy('relations:fill')); // sonra yine bekler
    }

    public function test_scheduler_skips_heavy_tasks_when_busy_but_not_light_ones(): void
    {
        config(['site.load_limit' => 6]);
        $events = collect(app(Schedule::class)->events());
        $find = fn (string $needle) => $events->first(fn ($e) => str_contains((string) $e->command, $needle));

        ServerLoad::$fake = 1.0;
        $this->assertTrue($find('translations:work')->filtersPass($this->app));

        ServerLoad::$fake = 20.0;
        foreach (['translations:work', 'translations:repair', 'site:cache-refresh', 'relations:fill', 'indexnow:sync'] as $task) {
            $this->assertFalse($find($task)->filtersPass($this->app), $task);
        }
        // hafif işler (bildirim, mağaza maili) yük yüksekken de çalışır
        $this->assertTrue($find('notify:scan')->filtersPass($this->app));
    }

    public function test_new_schedule_is_lighter(): void
    {
        $events = collect(app(Schedule::class)->events());
        $expr = fn (string $needle) => $events->first(fn ($e) => str_contains((string) $e->command, $needle))->expression;

        $this->assertSame('*/5 * * * *', $expr('panel:refresh-counters'));
        $this->assertSame('*/2 * * * *', $expr('translations:work'));
        $this->assertSame('20 * * * *', $expr('translations:repair'));
        $this->assertSame('0,30 * * * *', $expr('site:cache-refresh'));
        $this->assertStringContainsString('--max-time=30', (string) $events->first(fn ($e) => str_contains((string) $e->command, 'translations:work'))->command);
        $this->assertStringContainsString('--max-time=30', (string) $events->first(fn ($e) => str_contains((string) $e->command, 'queue:work'))->command);
    }

    public function test_default_load_limit_fits_shared_server(): void
    {
        // Paylaşımlı sunucunun genel yükü bizden bağımsız hep 17–35 civarı: varsayılan sınır bunun üstünde olmalı
        $old = [$_ENV['SERVER_LOAD_LIMIT'] ?? null, $_SERVER['SERVER_LOAD_LIMIT'] ?? null, getenv('SERVER_LOAD_LIMIT')];
        unset($_ENV['SERVER_LOAD_LIMIT'], $_SERVER['SERVER_LOAD_LIMIT']);
        putenv('SERVER_LOAD_LIMIT');
        try {
            $config = require config_path('site.php');
            $this->assertSame(45.0, $config['load_limit']);
        } finally {
            if ($old[0] !== null) { $_ENV['SERVER_LOAD_LIMIT'] = $old[0]; }
            if ($old[1] !== null) { $_SERVER['SERVER_LOAD_LIMIT'] = $old[1]; }
            if ($old[2] !== false) { putenv('SERVER_LOAD_LIMIT=' . $old[2]); }
        }
    }
}
