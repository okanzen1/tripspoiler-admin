<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\EmbedLinkChecker;
use App\Services\SafeHttp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Analitik › Gömülü araçlar: araçlarımızı koyan siteler (embed_usage_daily / embed_sites, site yazar), yeni site uyarısı
 * (sayfa, ana sayfa, günlük rapor), kaynak bağlantısı kontrolü (sahte HTTP, dakikada bir).
 */
class EmbedUsageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        SafeHttp::$resolver = fn () => ['93.184.216.34'];
        RateLimiter::clear('embed-link-check');
    }

    protected function tearDown(): void
    {
        SafeHttp::$resolver = null;
        parent::tearDown();
    }

    private function usage(string $host, string $path, string $widget, string $key, int $views, $date, int $bots = 0): void
    {
        $at = $date->format('Y-m-d H:i:s');
        DB::table('embed_usage_daily')->insert(['date' => $date->toDateString(), 'hash' => sha1($host . $path . $widget . $key), 'host' => $host,
            'path' => $path, 'widget' => $widget, 'widget_key' => $key, 'lang' => 'en', 'theme' => 'light', 'views' => $views, 'bot_views' => $bots,
            'first_seen_at' => $at, 'last_seen_at' => $at]);
        DB::table('embed_sites')->insertOrIgnore(['host' => $host, 'first_seen_at' => $at, 'last_seen_at' => $at]);
    }

    public function test_tables_have_no_personal_columns(): void
    {
        foreach (['embed_usage_daily', 'embed_sites'] as $table) {
            $this->assertSame([], array_intersect(Schema::getColumnListing($table), ['ip', 'ip_hash', 'user_agent', 'visitor_id', 'session_id']));
        }
    }

    public function test_page_lists_sites_pages_widgets_and_views(): void
    {
        $this->usage('travelblog.example', '/spain-guide', 'holidays', 'spain', 12, now());
        $this->usage('travelblog.example', '/spain-guide', 'holidays', 'spain', 30, now()->subDays(20));
        $this->usage('travelblog.example', '/istanbul', 'time', 'istanbul', 4, now()->subDays(2));
        $this->usage('old.example', '/', 'distance', 'paris/rome', 9, now()->subDays(60));

        $response = $this->actingAs(User::factory()->create())->get(route('embed-usage.index'))->assertOk()
            ->assertSee('travelblog.example')->assertSee('/spain-guide')->assertSee('old.example')
            ->assertSee('Tatil listesi')->assertSee('Yerel saat')->assertSee('spain')
            ->assertSee('Kontrol et')->assertSee('Yeni widget kullanan site');

        $sites = $response->viewData('sites')->keyBy('host');
        $this->assertSame([16, 46, 2], [$sites['travelblog.example']->views7, $sites['travelblog.example']->views30, $sites['travelblog.example']->pages]);
        $this->assertSame(0, $sites['old.example']->views30);

        // Site filtresi: yalnızca o sitenin sayfaları
        $pages = $this->get(route('embed-usage.index', ['site' => 'old.example']))->assertOk()->viewData('pages');
        $this->assertSame(['old.example'], $pages->pluck('host')->unique()->values()->all());
    }

    public function test_page_renders_when_tables_are_missing(): void
    {
        Schema::drop('embed_usage_daily');
        Schema::drop('embed_sites');

        $user = User::factory()->create();
        $this->actingAs($user)->get(route('embed-usage.index'))->assertOk()->assertSee('migrate');
        $this->get(route('analytics.index'))->assertOk();
    }

    public function test_new_site_alert_on_dashboard_and_daily_report(): void
    {
        $this->usage('fresh.example', '/post', 'time', 'rome', 3, now()->subDay());
        $user = User::factory()->admin()->create();

        $this->actingAs($user)->get(route('analytics.index'))->assertOk()->assertSee('Yeni widget kullanan site')->assertSee('fresh.example');
        $this->get(route('reports.daily'))->assertOk()->assertSee('Yeni widget kullanan site')->assertSee('fresh.example');

        DB::table('embed_sites')->update(['first_seen_at' => now()->subDays(30)]);
        $this->get(route('analytics.index'))->assertOk()->assertDontSee('fresh.example');
    }

    public function test_link_checker_finds_credit_link_and_ignores_iframe_src(): void
    {
        $this->assertTrue(EmbedLinkChecker::hasCreditLink('<p><a class="x" href="https://tripspoiler.com/en/holidays/spain">Holidays</a></p>'));
        $this->assertTrue(EmbedLinkChecker::hasCreditLink("<a href='//www.tripspoiler.com/tr'>TripSpoiler</a>"));
        $this->assertFalse(EmbedLinkChecker::hasCreditLink('<iframe src="https://tripspoiler.com/embed/holidays/spain"></iframe><a href="https://tripspoiler.com/embed/time/rome">x</a>'));
        $this->assertFalse(EmbedLinkChecker::hasCreditLink('<a href="https://nottripspoiler.com/">x</a> tripspoiler.com'));
    }

    public function test_check_button_fetches_page_once_and_stores_result_rate_limited(): void
    {
        $this->usage('blog.example', '/', 'holidays', 'spain', 1, now());
        $this->usage('blog.example', '/spain', 'holidays', 'spain', 5, now());
        $body = '<iframe src="https://tripspoiler.com/embed/holidays/spain"></iframe><a href="https://tripspoiler.com/en/holidays/spain">Spain holidays</a>';
        Http::fake(function ($request) use (&$body) {
            return $request->url() === 'https://blog.example/spain' ? Http::response($body) : Http::response('nope', 404);
        });
        $user = User::factory()->create();

        $this->actingAs($user)->from(route('embed-usage.index'))->post(route('embed-usage.check'), ['host' => 'blog.example'])
            ->assertRedirect(route('embed-usage.index'))->assertSessionHas('success');
        $site = DB::table('embed_sites')->where('host', 'blog.example')->first();
        $this->assertSame(['found', 'https://blog.example/spain'], [$site->link_status, $site->link_checked_url]);
        $this->assertNotNull($site->link_checked_at);
        Http::assertSentCount(1);
        Http::assertSent(fn ($r) => str_contains($r->header('User-Agent')[0] ?? '', 'TripSpoilerLinkCheck'));

        // Dakikada bir: ikinci istek sayfayı açmaz
        $this->post(route('embed-usage.check'), ['host' => 'blog.example'])->assertSessionHas('error');
        Http::assertSentCount(1);

        // Bağlantı kalkmış
        RateLimiter::clear('embed-link-check');
        $body = '<p>No credit here</p>';
        $this->post(route('embed-usage.check'), ['host' => 'blog.example'])->assertSessionHas('success');
        $this->assertSame('missing', DB::table('embed_sites')->where('host', 'blog.example')->value('link_status'));
        $this->get(route('embed-usage.index'))->assertSee('Bağlantı yok');
    }

    public function test_check_refuses_private_addresses_and_unknown_hosts(): void
    {
        $this->usage('intranet.example', '/', 'time', 'rome', 1, now());
        SafeHttp::$resolver = fn () => ['10.0.0.5'];
        Http::fake();
        $user = User::factory()->create();

        $this->actingAs($user)->post(route('embed-usage.check'), ['host' => 'intranet.example'])->assertSessionHas('error');
        $this->assertSame('error', DB::table('embed_sites')->where('host', 'intranet.example')->value('link_status'));
        Http::assertNothingSent();

        RateLimiter::clear('embed-link-check');
        $this->post(route('embed-usage.check'), ['host' => 'never-seen.example'])->assertNotFound();
    }
}
