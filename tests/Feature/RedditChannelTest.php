<?php

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\Blog;
use App\Models\ChannelPost;
use App\Services\Channels\Channels;
use App\Services\Channels\Reddit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class RedditChannelTest extends TestCase
{
    use RefreshDatabase;

    private int $n = 0;

    private function blog(array $extra = []): Blog
    {
        $this->n++;

        return Blog::create($extra + ['title' => ['en' => "Rome guide {$this->n} 🎉!!!"], 'slug' => "rome-guide-{$this->n}", 'content' => ['en' => '<p>x</p>'],
            'excerpt' => ['en' => 'All about Rome.'], 'active' => true, 'published_at' => now()->subDay(), 'cover_path' => "blogs/rome{$this->n}.webp"]);
    }

    private function submitOk(string $id = 'abc'): array
    {
        return ['json' => ['errors' => [], 'data' => ['id' => $id, 'name' => 't3_'.$id, 'url' => "https://www.reddit.com/r/TripSpoiler/comments/{$id}/rome/"]]];
    }

    /** Bağlı Reddit kanalı (profil ya da subreddit hedefli) */
    private function connected(?string $subreddit = null, array $fakes = []): Reddit
    {
        Http::fake($fakes + [
            'www.reddit.com/api/v1/access_token' => Http::response(['access_token' => 'a1', 'expires_in' => 3600, 'refresh_token' => 'r1', 'scope' => 'identity submit edit read']),
            'oauth.reddit.com/api/v1/me' => Http::response(['name' => 'TripSpoiler']),
            'oauth.reddit.com/r/TripSpoiler/about' => Http::response(['data' => ['display_name' => 'TripSpoiler', 'user_is_moderator' => true]]),
            'oauth.reddit.com/r/travel/about' => Http::response(['data' => ['display_name' => 'travel', 'user_is_moderator' => false]]),
            'oauth.reddit.com/api/submit' => Http::response($this->submitOk()),
            'oauth.reddit.com/api/del' => Http::response([]),
            'www.reddit.com/api/v1/revoke_token' => Http::response('', 204),
        ]);
        $ch = Channels::get('reddit');
        $ch->saveCredentials(['client_id' => 'cid', 'client_secret' => 'sec', 'username' => 'u/TripSpoiler', 'subreddit' => $subreddit]);
        $ch->handleCallback('code123');

        return $ch;
    }

    public function test_oauth_connects_to_own_profile_and_posts_a_clean_link(): void
    {
        $ch = Channels::get('reddit');
        $ch->saveCredentials(['client_id' => 'cid', 'client_secret' => 'sec', 'username' => 'https://www.reddit.com/user/TripSpoiler/', 'subreddit' => '']);
        $this->assertSame('TripSpoiler', $ch->setting('username'));
        $this->assertTrue($ch->hasCredentials());
        $this->assertFalse($ch->connected());
        $url = $ch->authorizeUrl('st');
        $this->assertStringContainsString('duration=permanent', $url);
        $this->assertStringContainsString('scope=identity+submit+edit+read', $url);

        $ch = $this->connected();
        $this->assertTrue($ch->connected());
        $this->assertSame('u/TripSpoiler', $ch->account());
        $this->assertSame('u_TripSpoiler', $ch->setting('user_id'));
        $this->assertSame('r1', $ch->secret('extra'));
        $this->assertNotSame('r1', $ch->setting('extra'), 'yenileme anahtarı şifreli saklanır');
        $this->assertSame(1, $ch->daily());

        $post = $ch->send($this->blog());
        $this->assertSame('t3_abc', $post->remote_id);
        $this->assertStringStartsWith('https://www.reddit.com/', $post->url);
        Http::assertSent(fn ($r) => $r->url() === 'https://www.reddit.com/api/v1/access_token'
            && $r->hasHeader('Authorization', 'Basic '.base64_encode('cid:sec'))
            && $r->hasHeader('User-Agent', 'web:tripspoiler-panel:v1.0 (by /u/TripSpoiler)'));
        Http::assertSent(fn ($r) => $r->url() === 'https://oauth.reddit.com/api/submit'
            && $r['sr'] === 'u_TripSpoiler' && $r['kind'] === 'link' && $r['title'] === 'Rome guide 1!'
            && str_contains($r['url'], '/en/') && $r->hasHeader('Authorization', 'Bearer a1')
            && $r->hasHeader('User-Agent', 'web:tripspoiler-panel:v1.0 (by /u/TripSpoiler)'));
    }

    public function test_refreshes_expired_token_before_posting(): void
    {
        $ch = $this->connected(fakes: [
            'www.reddit.com/api/v1/access_token' => Http::sequence()
                ->push(['access_token' => 'a1', 'expires_in' => 3600, 'refresh_token' => 'r1'])
                ->push(['access_token' => 'a2', 'expires_in' => 3600]),
        ]);
        $ch->put('token_expires_at', (string) now()->subMinute()->timestamp);

        $this->assertSame('t3_abc', $ch->send($this->blog())->remote_id);
        $this->assertSame('a2', $ch->secret('token'));
        $this->assertSame('r1', $ch->secret('extra'));
        Http::assertSent(fn ($r) => str_contains($r->url(), 'access_token') && $r['grant_type'] === 'refresh_token' && $r['refresh_token'] === 'r1');
        Http::assertSent(fn ($r) => $r->url() === 'https://oauth.reddit.com/api/submit' && $r->hasHeader('Authorization', 'Bearer a2'));
    }

    public function test_own_subreddit_only(): void
    {
        $ch = $this->connected('r/TripSpoiler');
        $this->assertSame('TripSpoiler', $ch->setting('user_id'));
        $this->assertSame('r/TripSpoiler (u/TripSpoiler)', $ch->account());
        $ch->send($this->blog());
        Http::assertSent(fn ($r) => $r->url() === 'https://oauth.reddit.com/api/submit' && $r['sr'] === 'TripSpoiler');

        // moderatörü olmadığı başka bir subreddit hedef yapılamaz
        try {
            $ch->saveCredentials(['client_id' => 'cid', 'username' => 'TripSpoiler', 'subreddit' => 'travel']);
            $this->fail('başka subreddit kabul edilmemeli');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('moderatörü değil', $e->getMessage());
        }
        $this->assertFalse($ch->connected());
        $this->travel(11)->minutes();
        $ch->put('daily', '3');
        $post = $ch->send($this->blog());
        $this->assertNull($post->remote_id);
        Http::assertNotSent(fn ($r) => $r->url() === 'https://oauth.reddit.com/api/submit' && $r['sr'] === 'travel');
    }

    public function test_rejects_wrong_account_on_callback(): void
    {
        try {
            $this->connected(fakes: ['oauth.reddit.com/api/v1/me' => Http::response(['name' => 'SomeoneElse'])]);
            $this->fail('başka hesap kabul edilmemeli');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('u/SomeoneElse', $e->getMessage());
        }
        $this->assertFalse(Channels::get('reddit')->connected());
    }

    public function test_rate_limit_429_pauses_and_backs_off(): void
    {
        $ch = $this->connected(fakes: ['oauth.reddit.com/api/submit' => Http::response(['message' => 'Too Many Requests', 'error' => 429], 429, ['Retry-After' => '600'])]);
        $post = $ch->send($this->blog());
        $this->assertNull($post->remote_id);
        $this->assertTrue($post->exists, 'hata kaydedilir');
        $this->assertNotNull($ch->pausedUntil());
        $this->assertNotNull($ch->notice());

        // beklemedeyken: istek gitmez, deneme hakkı harcanmaz
        $this->travel(5)->minutes();
        $count = ChannelPost::count();
        $blocked = $ch->send($this->blog());
        $this->assertFalse($blocked->exists);
        $this->assertStringContainsString('beklemede', $blocked->error);
        $this->assertSame($count, ChannelPost::count());

        // RATELIMIT (200 + errors) da bekletir
        $ch->resume();
        $this->assertNull($ch->pausedUntil());
        $this->travel(20)->minutes();
        Http::fake(['oauth.reddit.com/api/submit' => Http::response(['json' => ['errors' => [['RATELIMIT', 'you are doing that too much. try again in 9 minutes.', 'ratelimit']]]])]);
        $ch->put('daily', '3');
        $this->assertNull($ch->send($this->blog())->remote_id);
        $this->assertNotNull($ch->pausedUntil());
        $this->assertGreaterThanOrEqual(now()->addMinutes(9)->timestamp, $ch->pausedUntil()->timestamp);
    }

    public function test_403_pauses_for_a_day(): void
    {
        $ch = $this->connected(fakes: ['oauth.reddit.com/api/submit' => Http::response(['message' => 'Forbidden', 'error' => 403], 403)]);
        $this->assertNull($ch->send($this->blog())->remote_id);
        $this->assertTrue($ch->pausedUntil()->gt(now()->addHours(23)));
    }

    public function test_daily_cap_and_ten_minute_gap(): void
    {
        $ch = $this->connected();
        $ch->put('daily', '9');
        $this->assertSame(3, $ch->daily(), 'en fazla 3');
        $ch->put('daily', '2');

        $this->assertNotNull($ch->send($this->blog(), manual: true)->remote_id);
        $gap = $ch->send($this->blog());
        $this->assertFalse($gap->exists);
        $this->assertStringContainsString('10 dakikada', $gap->error);

        $this->travel(11)->minutes();
        $this->assertNotNull($ch->send($this->blog())->remote_id);
        $this->travel(11)->minutes();
        $capped = $ch->send($this->blog(), manual: true);
        $this->assertFalse($capped->exists);
        $this->assertStringContainsString('sınırı doldu', $capped->error);
        $this->assertSame(2, ChannelPost::where('channel', 'reddit')->sent()->count());
    }

    public function test_scheduler_sends_at_most_one_per_run(): void
    {
        $ch = $this->connected();
        $ch->put('daily', '3');
        $this->blog();
        $this->blog();
        $this->blog();
        $this->travelTo(now()->setTime(20, 5));
        $this->assertSame(1, $ch->sendScheduled());
        $this->assertSame(0, $ch->sendScheduled(), '10 dakika kuralı');
        $this->assertSame(1, ChannelPost::where('channel', 'reddit')->count());
    }

    public function test_only_blogs_with_cover_go(): void
    {
        $ch = $this->connected();
        $ch->put('daily', '3');
        $noCover = $this->blog(['cover_path' => null]);
        $this->assertFalse($ch->queue()->whereKey($noCover->id)->exists());
        $post = $ch->send($noCover, manual: true);
        $this->assertFalse($post->exists);
        $this->assertStringContainsString('Kapak resmi', $post->error);

        $this->assertSame(0, $ch->dailyActivities());
        $this->assertSame(0, $ch->activityQueue()->count());
        $activity = new Activity;
        $activity->id = 99;
        $this->assertStringContainsString('yalnızca blog', $ch->send($activity, manual: true)->error);
        Http::assertNotSent(fn ($r) => str_contains($r->url(), '/api/submit'));
    }

    public function test_each_blog_once_delete_and_disconnect_revokes(): void
    {
        $ch = $this->connected();
        $ch->put('daily', '3');
        $blog = $this->blog();
        $post = $ch->send($blog);
        $this->assertFalse($ch->queue()->whereKey($blog->id)->exists());
        $this->travel(11)->minutes();
        $this->assertNull($ch->send($blog, manual: true)->remote_id);

        $ch->delete($post);
        Http::assertSent(fn ($r) => $r->url() === 'https://oauth.reddit.com/api/del' && $r['id'] === 't3_abc');

        $ch->disconnect();
        Http::assertSent(fn ($r) => str_contains($r->url(), 'revoke_token') && $r['token'] === 'r1');
        $this->assertFalse($ch->connected());
        $this->assertNull($ch->secret('extra'));
    }

    public function test_clean_title(): void
    {
        $this->assertSame('Best Rome tips!', Reddit::cleanTitle('🔥 Best   Rome tips!!! ✈️'));
    }

    public function test_pages_render(): void
    {
        $this->actingAs(\App\Models\User::factory()->create(['role' => 'admin']));
        $this->get(route('channels.index', 'reddit'))->assertOk()
            ->assertSee('reddit.com/prefs/apps')->assertSee(route('channels.callback', 'reddit'))
            ->assertSee('Gönderi türü')->assertDontSee('Sıradaki aktiviteler');
        $this->get(route('management.index'))->assertOk()->assertSee('Reddit');
        $this->put(route('channels.settings', 'reddit'), ['daily' => 5, 'daily_activities' => 0, 'enabled' => 1])->assertSessionHasErrors('daily');
        $this->put(route('channels.settings', 'reddit'), ['daily' => 2, 'daily_activities' => 0, 'enabled' => 1, 'opt_post_type' => 'self'])->assertSessionHasNoErrors();
        $this->assertSame('self', Channels::get('reddit')->option('post_type'));
        $this->get(route('reports.daily'))->assertOk()->assertSee('Reddit');
    }
}
