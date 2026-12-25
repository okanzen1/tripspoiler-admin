<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Visit;
use App\Services\Analytics;
use App\Services\BotTrafficStats;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Analitik › Robotlar: robot istekleri (bot_hits, bot_hits_hourly; site yazar) ayrı gösterilir, trafiğe asla eklenmez.
 */
class BotTrafficTest extends TestCase
{
    use RefreshDatabase;

    private function hit(string $bot, string $family, string $path, int $hits, $at, array $extra = []): void
    {
        $at = $at->copy()->timezone(Analytics::TIMEZONE);
        DB::table('bot_hits')->insert(['date' => $at->toDateString(), 'bot' => $bot, 'family' => $family, 'path' => $path, 'hits' => $hits,
            's2xx' => $hits, 'ms_sum' => $hits * 100, 'last_at' => $at->format('Y-m-d H:i:s'), ...$extra]);
        DB::table('bot_hits_hourly')->upsert([['hour' => $at->format('Y-m-d H:00:00'), 'bot' => $bot, 'family' => $family, 'hits' => $hits]],
            ['hour', 'bot'], ['hits' => DB::raw('hits + excluded.hits')]);
    }

    public function test_page_renders_without_data(): void
    {
        $this->actingAs(User::factory()->create())->get(route('bot-traffic.index'))
            ->assertOk()
            ->assertSee('Bu sayılar trafiğe eklenmez')
            ->assertSee('Bu dönemde robot görülmedi.')
            ->assertSee('data-live="bot-cards"', false);
    }

    public function test_page_renders_when_tables_are_missing(): void
    {
        Schema::drop('bot_hits_hourly');
        Schema::drop('bot_hits');

        $this->actingAs(User::factory()->create())->get(route('bot-traffic.index', ['range' => 30]))
            ->assertOk()
            ->assertSee('Robot kaydı henüz başlamadı');
    }

    public function test_page_shows_families_bots_pages_and_verification(): void
    {
        $now = now(Analytics::TIMEZONE);
        $this->hit('Googlebot', 'search', '/en/cities/rome', 40, $now, ['verified' => 36, 'fake' => 4, 's4xx' => 2, 's5xx' => 1]);
        $this->hit('GPTBot', 'ai', '/en/cities/rome', 7, $now);
        $this->hit('facebookexternalhit', 'social', '/en/blog/rome-in-3-days', 3, $now);
        $this->hit('AhrefsBot', 'seo', '/en/cities/paris', 5, $now->copy()->subDays(10));

        $stats = new BotTrafficStats(7);
        $totals = BotTrafficStats::familyTotals();
        $this->assertSame(40, $totals[1]['search']);
        $this->assertSame(0, $totals[7]['seo']);
        $this->assertSame(5, $totals[30]['seo']);
        $this->assertSame(55, $totals[30]['total']);

        $google = $stats->bots()->firstWhere('bot', 'Googlebot');
        $this->assertSame([40, 90, 2, 1, 100], [$google->hits, $google->verified_pct, $google->s4xx, $google->s5xx, $google->avg_ms]);
        $this->assertNull($stats->bots()->firstWhere('bot', 'GPTBot')->verified_pct);
        $this->assertSame(['/en/cities/rome', '/en/blog/rome-in-3-days'], $stats->topPages()->pluck('path')->all());
        $this->assertSame(['Googlebot', 'GPTBot'], $stats->topPages()->first()->bots->pluck('bot')->all());
        $this->assertSame(50, BotTrafficStats::timeline()->sum('total'));

        $this->actingAs(User::factory()->create())->get(route('bot-traffic.index'))
            ->assertOk()
            ->assertSee('Googlebot')->assertSee('GPTBot')->assertSee('facebookexternalhit')
            ->assertSee('%90')
            ->assertSee('/en/cities/rome')
            ->assertDontSee('AhrefsBot'); // 10 gün önce: 7 günlük tabloda yok
    }

    public function test_robots_never_change_human_analytics(): void
    {
        Visit::create(['visitor_id' => 'v1', 'session_id' => 's1', 'path' => '/en', 'page_type' => 'home', 'device' => 'desktop', 'created_at' => now()]);
        $before = (new Analytics(7))->kpis();

        $now = now(Analytics::TIMEZONE);
        $this->hit('Googlebot', 'search', '/en', 5000, $now);
        $this->hit('GPTBot', 'ai', '/en/cities/rome', 800, $now);

        $after = (new Analytics(7))->kpis();
        $this->assertSame($before, $after);
        $this->assertSame(1, $after['visitors']['value']);
        $this->assertSame(1, $after['views']['value']);
        $this->assertSame(1, (new Analytics(7))->topPages()->sum('views'));
    }

    public function test_analytics_header_and_menu_link_to_robots_page(): void
    {
        $this->actingAs(User::factory()->create())->get(route('analytics.index'))
            ->assertOk()
            ->assertSee(route('bot-traffic.index'));
    }

    public function test_daily_report_shows_googlebot_and_top_ai_bot(): void
    {
        $y = now(Analytics::TIMEZONE)->subDay();
        $this->hit('Googlebot', 'search', '/en/cities/rome', 120, $y, ['verified' => 118, 'fake' => 2]);
        $this->hit('Googlebot-Image', 'search', '/en/cities/rome', 30, $y);
        $this->hit('ClaudeBot', 'ai', '/en/cities/rome', 9, $y);
        $this->hit('GPTBot', 'ai', '/en/cities/paris', 14, $y);

        $day = BotTrafficStats::day($y);
        $this->assertSame([150, 118, 2, 'GPTBot', 14, 173], [$day['google'], $day['google_verified'], $day['google_fake'], $day['top_ai'], $day['top_ai_hits'], $day['total']]);

        $this->actingAs(User::factory()->admin()->create())->get(route('reports.daily'))
            ->assertOk()
            ->assertSee('Googlebot 150 istek')
            ->assertSee('GPTBot (14)')
            ->assertSee('trafiğe eklenmez');
    }

    public function test_prune_removes_old_rows(): void
    {
        $now = now(Analytics::TIMEZONE);
        $this->hit('Googlebot', 'search', '/old', 1, $now->copy()->subDays(BotTrafficStats::KEEP_DAYS + 2));
        $this->hit('Googlebot', 'search', '/mid', 1, $now->copy()->subDays(BotTrafficStats::HOURLY_KEEP_DAYS + 2));
        $this->hit('Googlebot', 'search', '/new', 1, $now);

        $event = collect(app(\Illuminate\Console\Scheduling\Schedule::class)->events())->first(fn ($e) => $e->description === 'bot-hits-prune');
        $this->assertNotNull($event);
        $event->run($this->app);

        $this->assertSame(['/mid', '/new'], DB::table('bot_hits')->orderBy('id')->pluck('path')->all());
        $this->assertSame(1, DB::table('bot_hits_hourly')->count());
    }
}
