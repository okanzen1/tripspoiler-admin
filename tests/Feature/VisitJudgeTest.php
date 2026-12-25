<?php

namespace Tests\Feature;

use App\Models\AffiliateClick;
use App\Models\User;
use App\Models\Visit;
use App\Services\Analytics;
use App\Services\VisitJudge;
use App\Support\Privacy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Canlıda 2026-12-25'te görülen gerçek robot ve insan örnekleri */
class VisitJudgeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Date::setTestNow('2026-12-25 20:00:00');
    }

    private function visit(string $who, array $extra = []): Visit
    {
        $ip = $extra['ip'] ?? null;

        return Visit::create($extra + ['visitor_id' => $who, 'session_id' => $who, 'path' => '/en/x', 'device' => 'desktop', 'browser' => 'Chrome', 'os' => 'Windows',
            'country' => 'US', 'duration' => 12, 'interacted' => 1, 'created_at' => '2026-12-25 12:00:00', 'ip_hash' => $ip ? Privacy::hash($ip) : null]);
    }

    private function reasonOf(Visit $visit): ?string
    {
        VisitJudge::run();
        $row = DB::table('visits')->find($visit->id);
        $this->assertNotNull($row->judged_at);

        return $row->bot_reason;
    }

    public function test_a_claimed_source_is_not_proof(): void
    {
        $this->assertSame('no_move', $this->reasonOf($this->visit('a', ['referrer_host' => 'bing.com', 'interacted' => 0, 'duration' => 40])));
        $this->assertSame('no_sign', $this->reasonOf($this->visit('b', ['referrer_host' => 'google.com', 'interacted' => null, 'duration' => null])));
        $this->assertSame('script', $this->reasonOf($this->visit('c', ['referrer_host' => 'google.com', 'os' => 'Linux', 'duration' => 16])));
        $this->assertSame('script', $this->reasonOf($this->visit('d', ['duration' => 5])));
        $this->assertSame('script', $this->reasonOf($this->visit('f', ['referrer_host' => 'google.com', 'os' => 'Linux', 'duration' => 27])));
        $this->assertSame('script', $this->reasonOf($this->visit('g', ['duration' => 6])));
        $this->assertSame('china', $this->reasonOf($this->visit('e', ['country' => 'CN'])));
    }

    public function test_meta_and_datacenters(): void
    {
        $this->assertSame('meta', $this->reasonOf($this->visit('a', ['ip' => '2a03:2880:ff:4c::', 'referrer_host' => 'facebook.com', 'duration' => 60])));
        $this->assertSame('datacenter', $this->reasonOf($this->visit('b', ['asn' => 16509, 'network' => 'Amazon.com, Inc.', 'referrer_host' => 'facebook.com'])));
        $this->assertSame('datacenter', $this->reasonOf($this->visit('c', ['asn' => 999999, 'network' => 'Example Hosting Ltd', 'device' => 'mobile'])));
        // VPN kullanan ama gerçekten gezen kişi ve Cloudflare WARP / iCloud Özel Geçiş insandır
        $this->assertNull($this->reasonOf($this->visit('d', ['asn' => 9009, 'network' => 'M247', 'duration' => 45])));
        $this->assertNull($this->reasonOf($this->visit('e', ['asn' => 13335, 'network' => 'Cloudflare, Inc.'])));
    }

    public function test_real_people_are_kept(): void
    {
        $this->assertNull($this->reasonOf($this->visit('a', ['referrer_host' => 'bing.com'])));
        $this->assertNull($this->reasonOf($this->visit('b', ['device' => 'mobile', 'os' => 'iOS', 'interacted' => 0, 'duration' => 9])));
        $this->assertNull($this->reasonOf($this->visit('c', ['os' => 'Linux', 'duration' => 90])));
        $this->assertNull($this->reasonOf($this->visit('e', ['referrer_host' => 'bing.com', 'duration' => 5])));
        // sayfada bir yere tıklayan, 5 saniyede çıksa da insandır
        $clicker = $this->visit('d', ['duration' => 5]);
        DB::table('page_clicks')->insert(['visit_id' => $clicker->id, 'path' => '/en/x', 'path_hash' => sha1('/en/x'), 'device' => 'desktop', 'x' => 1, 'y' => 1, 'vw' => 1200, 'created_at' => now()]);
        $this->assertNull($this->reasonOf($clicker));
    }

    public function test_bots_opening_several_pages_for_five_seconds_each(): void
    {
        foreach (['CN' => 'china', 'US' => 'script'] as $country => $reason) {
            $first = $this->visit($country, ['country' => $country, 'duration' => 5, 'path' => '/zh/blog/a']);
            $this->visit($country, ['country' => $country, 'duration' => 6, 'path' => '/zh/blog/b']);
            $this->assertSame($reason, $this->reasonOf($first));
        }
        // Çin'den kaynaksız gelen uzun kalsa da robot; arama motorundan gelen gerçek kişi
        $this->assertSame('china', $this->reasonOf($this->visit('long', ['country' => 'CN', 'duration' => 40])));
        $this->assertNull($this->reasonOf($this->visit('bing', ['country' => 'CN', 'duration' => 19, 'referrer_host' => 'cn.bing.com'])));
    }

    public function test_rule_change_looks_at_old_records_again(): void
    {
        $visit = $this->visit('a', ['created_at' => '2026-12-20 12:00:00', 'judged_at' => '2026-12-20 12:05:00', 'duration' => 5]);
        \App\Models\Setting::put('visit_judge_rules', '1');
        $this->assertSame('script', $this->reasonOf($visit));
    }

    public function test_verdict_changes_when_late_information_arrives(): void
    {
        $visit = $this->visit('a', ['created_at' => '2026-12-25 19:59:00', 'duration' => null, 'interacted' => null]);
        $this->visit('other');
        $this->assertNull($this->reasonOf($visit)); // yeni açtı: bekle

        Date::setTestNow('2026-12-25 20:05:00');
        $this->assertSame('no_sign', $this->reasonOf($visit));

        $visit->update(['duration' => 50, 'interacted' => 1]);
        $this->assertNull($this->reasonOf($visit));
    }

    public function test_records_before_measurement_keep_the_old_rule(): void
    {
        $this->visit('new');
        $old = ['created_at' => '2026-11-20 12:00:00', 'interacted' => null, 'duration' => null];
        $this->assertNull($this->reasonOf($this->visit('a', $old + ['referrer_host' => 'bing.com'])));
        $this->assertSame('no_sign', $this->reasonOf($this->visit('b', $old)));
    }

    public function test_bots_leave_every_number_and_the_panel_says_why(): void
    {
        $this->visit('human', ['referrer_host' => 'bing.com']);
        $this->visit('bot', ['ip' => '2a03:2880:ff::1', 'referrer_host' => 'facebook.com']);
        foreach (['human' => null, 'bot' => Privacy::hash('2a03:2880:ff::1')] as $who => $hash) {
            AffiliateClick::create(['visitor_id' => $who, 'session_id' => 's', 'ip_hash' => $hash, 'partner' => 'megapass', 'path' => '/en/x', 'target_url' => 'https://example.com', 'created_at' => '2026-12-25 12:00:30']);
        }
        VisitJudge::run();

        $kpis = (new Analytics(7))->kpis();
        $this->assertSame(1, $kpis['visitors']['value']);
        $this->assertSame(1, $kpis['clicks']['value']);
        $this->assertSame(['bing.com'], (new Analytics(7))->sources()->pluck('label')->all());
        $this->assertSame(2, Visit::count()); // hiçbir kayıt silinmez

        $this->actingAs(User::factory()->admin()->create())->get(route('analytics.index', ['range' => 7]))->assertOk()
            ->assertSee('1 robot elendi')->assertSee('bağlantı kontrol robotu');
    }
}
