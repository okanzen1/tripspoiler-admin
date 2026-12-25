<?php

namespace Tests\Feature;

use App\Mcp\Servers\SocialServer;
use App\Mcp\Social;
use App\Models\Blog;
use App\Models\Setting;
use App\Models\SocialPost;
use App\Models\User;
use App\Services\Buffer;
use App\Services\TikTok;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Planlı paylaşımları panel kendisi gönderir (Metricool yerine): social:publish, "Şimdi paylaş", ChatGPT planlama, TikTok bağlantısı */
class SocialPublishTest extends TestCase
{
    use RefreshDatabase;

    private Blog $blog;

    private const IMG = 'https://admin.tripspoiler.com/storage/media/social/2026/12/rome.jpg';

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        $this->blog = Blog::create(['title' => ['en' => 'Colosseum Tickets Sold Out'], 'slug' => 'colosseum-sold-out', 'content' => ['en' => '<p>x</p>'],
            'active' => true, 'published_at' => now()->subDays(3), 'cover_path' => 'blogs/2026/11/aaaaaaaaaaaaaaaaaaaa.webp']);
    }

    private function instagram(): void
    {
        Setting::put('instagram_token', Crypt::encryptString('token'));
        Setting::put('instagram_host', 'facebook');
        Setting::put('instagram_user_id', '555');
        Setting::put('instagram_token_expires_at', '0');
    }

    private function tiktok(): void
    {
        Setting::put('tiktok_client_key', 'abc');
        Setting::put('tiktok_client_secret', Crypt::encryptString('secret'));
        Setting::put('tiktok_access_token', Crypt::encryptString('tt-token'));
        Setting::put('tiktok_refresh_token', Crypt::encryptString('tt-refresh'));
        Setting::put('tiktok_token_expires_at', (string) now()->addHours(20)->timestamp);
    }

    private function makePost(string $platform, array $attrs = []): SocialPost
    {
        return SocialPost::create($attrs + ['blog_id' => $this->blog->id, 'platform' => $platform, 'status' => 'scheduled',
            'shared_at' => now()->subMinute(), 'image_url' => self::IMG, 'caption' => "Colosseum sold out?\n#rome"]);
    }

    public function test_due_instagram_post_is_published_and_recorded(): void
    {
        $this->instagram();
        $due = $this->makePost('instagram');
        $later = $this->makePost('instagram', ['shared_at' => now()->addHour()]);
        Http::fake([
            'graph.facebook.com/v23.0/555/media_publish' => Http::response(['id' => 'M1']),
            'graph.facebook.com/v23.0/555/media' => Http::response(['id' => 'C1']),
            'graph.facebook.com/v23.0/C1*' => Http::response(['status_code' => 'FINISHED']),
            'graph.facebook.com/v23.0/M1*' => Http::response(['permalink' => 'https://www.instagram.com/p/XYZ/']),
        ]);

        $this->artisan('social:publish')->assertSuccessful();

        $due->refresh();
        $this->assertSame('published', $due->status);
        $this->assertSame('M1', $due->external_id);
        $this->assertSame('https://www.instagram.com/p/XYZ/', $due->post_url);
        $this->assertNotNull($due->published_at);
        $this->assertSame('scheduled', $later->fresh()->status);
        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/555/media') && $r['image_url'] === self::IMG && str_contains($r['caption'], '#rome'));

        // ikinci çalıştırma tekrar göndermez
        $this->artisan('social:publish')->assertSuccessful();
        Http::assertSentCount(4);
    }

    public function test_failures_retry_then_fail_and_unconnected_platform_waits(): void
    {
        $this->instagram();
        $post = $this->makePost('instagram');
        $tiktok = $this->makePost('tiktok');
        Http::fake(['graph.facebook.com/*' => Http::response(['error' => ['message' => 'Media download failed']], 400)]);

        $this->artisan('social:publish')->assertSuccessful();
        $post->refresh();
        $this->assertSame('scheduled', $post->status);
        $this->assertSame(1, $post->attempts);
        $this->assertStringContainsString('Media download failed', $post->error);

        // bekleme süresi dolmadan denenmez
        $this->artisan('social:publish')->assertSuccessful();
        $this->assertSame(1, $post->fresh()->attempts);

        $this->travel(31)->minutes();
        $this->artisan('social:publish');
        $this->travel(31)->minutes();
        $this->artisan('social:publish');
        $post->refresh();
        $this->assertSame('failed', $post->status);
        $this->assertSame(3, $post->attempts);

        // TikTok bağlı değil: dokunulmaz
        $this->assertSame(0, $tiktok->fresh()->attempts);
        $this->assertSame('scheduled', $tiktok->fresh()->status);
    }

    public function test_metricool_records_are_never_sent(): void
    {
        $this->instagram();
        $legacy = $this->makePost('instagram', ['metricool_post_id' => 'mc-1']);
        Http::fake();

        $this->artisan('social:publish')->assertSuccessful();

        Http::assertNothingSent();
        $this->assertSame('scheduled', $legacy->fresh()->status);
        $this->actingAs(User::factory()->admin()->create())->post(route('social-media.publish', $legacy))->assertSessionHas('error');
        Http::assertNothingSent();
    }

    public function test_tiktok_photo_post_is_started_and_completed(): void
    {
        $this->tiktok();
        $post = $this->makePost('tiktok');
        Http::fake([
            'open.tiktokapis.com/v2/post/publish/creator_info/query/' => Http::response(['data' => ['privacy_level_options' => ['SELF_ONLY']], 'error' => ['code' => 'ok']]),
            'open.tiktokapis.com/v2/post/publish/content/init/' => Http::response(['data' => ['publish_id' => 'p_1'], 'error' => ['code' => 'ok']]),
            'open.tiktokapis.com/v2/post/publish/status/fetch/' => Http::sequence()
                ->push(['data' => ['status' => 'PROCESSING_DOWNLOAD'], 'error' => ['code' => 'ok']])
                ->push(['data' => ['status' => 'PUBLISH_COMPLETE', 'publicaly_available_post_id' => [7123]], 'error' => ['code' => 'ok']]),
        ]);

        $this->artisan('social:publish')->assertSuccessful();
        $post->refresh();
        $this->assertSame('scheduled', $post->status);
        $this->assertSame('publish:p_1', $post->external_id);
        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/content/init/') && $r['media_type'] === 'PHOTO'
            && $r['post_info']['privacy_level'] === 'SELF_ONLY' && $r['post_info']['title'] === 'Colosseum Tickets Sold Out'
            && $r['source_info']['photo_images'] === [self::IMG] && $r->hasHeader('Authorization', 'Bearer tt-token'));

        $this->artisan('social:publish')->assertSuccessful();
        $post->refresh();
        $this->assertSame('published', $post->status);
        $this->assertSame('7123', $post->external_id);
        Http::assertSentCount(4);
    }

    public function test_tiktok_access_token_is_refreshed_before_use(): void
    {
        $this->tiktok();
        Setting::put('tiktok_token_expires_at', (string) now()->subMinute()->timestamp);
        Http::fake([
            'open.tiktokapis.com/v2/oauth/token/' => Http::response(['access_token' => 'new-token', 'expires_in' => 86400, 'refresh_token' => 'new-refresh']),
            'open.tiktokapis.com/v2/post/publish/creator_info/query/' => Http::response(['data' => ['privacy_level_options' => ['PUBLIC_TO_EVERYONE', 'SELF_ONLY']], 'error' => ['code' => 'ok']]),
        ]);

        $this->assertSame(['PUBLIC_TO_EVERYONE', 'SELF_ONLY'], app(TikTok::class)->creatorInfo()['privacy_level_options']);
        $this->assertSame('new-refresh', Crypt::decryptString(Setting::get('tiktok_refresh_token')));
        Http::assertSent(fn ($r) => str_contains($r->url(), 'creator_info') && $r->hasHeader('Authorization', 'Bearer new-token'));
    }

    public function test_publish_now_button(): void
    {
        $this->instagram();
        $post = $this->makePost('instagram', ['shared_at' => now()->addDay()]);
        Http::fake([
            'graph.facebook.com/v23.0/555/media_publish' => Http::response(['id' => 'M9']),
            'graph.facebook.com/v23.0/555/media' => Http::response(['id' => 'C9']),
            'graph.facebook.com/v23.0/*' => Http::response(['status_code' => 'FINISHED', 'permalink' => 'https://www.instagram.com/p/NOW/']),
        ]);
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->get(route('social-media.index'))->assertOk()->assertSee(['Şimdi paylaş', 'Instagram bağlı']);
        $this->actingAs($admin)->post(route('social-media.publish', $post))->assertSessionHas('success');
        $this->assertSame('published', $post->fresh()->status);
        $this->actingAs($admin)->post(route('social-media.publish', $post))->assertSessionHas('error');
    }

    public function test_chatgpt_schedules_changes_and_cancels_posts(): void
    {
        SocialServer::tool(Social\LogSocialPost::class, ['article' => 'colosseum-sold-out', 'platform' => 'instagram', 'status' => 'scheduled',
            'shared_at' => now()->addDay()->toIso8601String(), 'image_url' => self::IMG, 'caption' => 'Hi #rome'])
            ->assertOk()->assertSee(['"result":"created"', 'will publish it']);
        $post = SocialPost::sole();
        $this->assertSame(0, $post->attempts);

        // ChatGPT yayınlandı / başarısız yazamaz; yeni kayıt resim ve açıklama ister
        SocialServer::tool(Social\LogSocialPost::class, ['article' => 'colosseum-sold-out', 'platform' => 'instagram', 'status' => 'published', 'post_id' => $post->id])->assertHasErrors();
        SocialServer::tool(Social\LogSocialPost::class, ['article' => 'colosseum-sold-out', 'platform' => 'tiktok', 'status' => 'scheduled'])->assertHasErrors(['image_url']);

        // yeniden planlama: hata ve denemeler sıfırlanır
        $post->forceFill(['attempts' => 2, 'error' => 'x', 'attempted_at' => now()])->save();
        SocialServer::tool(Social\LogSocialPost::class, ['article' => 'colosseum-sold-out', 'platform' => 'instagram', 'status' => 'scheduled', 'post_id' => $post->id,
            'shared_at' => now()->addDays(2)->toIso8601String()])->assertOk()->assertSee('"result":"updated"');
        $post->refresh();
        $this->assertSame(0, $post->attempts);
        $this->assertNull($post->error);

        SocialServer::tool(Social\LogSocialPost::class, ['article' => 'colosseum-sold-out', 'platform' => 'instagram', 'status' => 'cancelled', 'post_id' => $post->id])->assertOk();
        $this->assertSame('cancelled', $post->fresh()->status);

        // yayınlanmış gönderi değiştirilemez
        $post->forceFill(['status' => 'published'])->save();
        SocialServer::tool(Social\LogSocialPost::class, ['article' => 'colosseum-sold-out', 'platform' => 'instagram', 'status' => 'cancelled', 'post_id' => $post->id])->assertHasErrors(['already published']);
        $this->assertSame(1, SocialPost::count());
    }

    public function test_tiktok_admin_page_app_verify_file_and_connect(): void
    {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)->get(route('tiktok.index'))->assertOk()->assertSee(['Client key', TikTok::redirectUri(), TikTok::mediaPrefix()]);

        $this->actingAs($admin)->put(route('tiktok.app'), ['client_key' => 'awkey123', 'client_secret' => 'sec'])->assertSessionHas('success');
        $this->assertTrue(TikTok::hasApp());

        // doğrulama dosyası: yalnızca TikTok'un dosyası kabul edilir, sitenin kökünde sunulur
        $bad = UploadedFile::fake()->createWithContent('notes.txt', 'hello');
        $this->actingAs($admin)->post(route('tiktok.verify'), ['file' => $bad])->assertSessionHas('error');
        $file = UploadedFile::fake()->createWithContent('tiktokAbC123xyz.txt', 'tiktok-developers-site-verification=AbC123xyz');
        $this->actingAs($admin)->post(route('tiktok.verify'), ['file' => $file])->assertSessionHas('success');
        auth()->logout();
        $this->get('/tiktokAbC123xyz.txt')->assertOk()->assertSeeText('tiktok-developers-site-verification=AbC123xyz');
        $this->get('/tiktokOther999.txt')->assertNotFound();
        // ikinci dosya (Production) eklenir, ilki silinmez
        $second = UploadedFile::fake()->createWithContent('tiktokSecond123.txt', 'tiktok-developers-site-verification=Second123');
        $this->actingAs($admin)->post(route('tiktok.verify'), ['file' => $second])->assertSessionHas('success');
        auth()->logout();
        $this->get('/tiktokSecond123.txt')->assertOk()->assertSeeText('verification=Second123');
        $this->get('/tiktokAbC123xyz.txt')->assertOk();

        $this->actingAs($admin)->get(route('tiktok.connect'))->assertRedirectContains('https://www.tiktok.com/v2/auth/authorize/?client_key=awkey123');
        $state = session('tiktok_state');
        Http::fake([
            'open.tiktokapis.com/v2/oauth/token/' => Http::response(['access_token' => 'a', 'expires_in' => 86400, 'refresh_token' => 'r', 'open_id' => 'o1', 'scope' => 'user.info.basic,video.publish']),
            'open.tiktokapis.com/v2/user/info/*' => Http::response(['data' => ['user' => ['display_name' => 'TripSpoiler']], 'error' => ['code' => 'ok']]),
        ]);
        $this->actingAs($admin)->get(route('tiktok.callback', ['state' => $state, 'code' => 'c']))->assertSessionHas('success');
        $this->assertTrue(TikTok::connected());
        $this->assertSame('TripSpoiler', TikTok::account());
        $this->actingAs($admin)->get(route('tiktok.callback', ['state' => 'wrong', 'code' => 'c']))->assertSessionHas('error');
        $this->actingAs($admin)->get(route('management.index'))->assertOk()->assertSee('TikTok');
    }

    public function test_late_backlog_goes_one_per_day_per_platform(): void
    {
        $this->instagram();
        $a = $this->makePost('instagram', ['shared_at' => now()->subDays(3)]);
        $b = $this->makePost('instagram', ['shared_at' => now()->subDays(2)]);
        Http::fake([
            'graph.facebook.com/v23.0/555/media_publish' => Http::response(['id' => 'M1']),
            'graph.facebook.com/v23.0/555/media' => Http::response(['id' => 'C1']),
            'graph.facebook.com/v23.0/*' => Http::response(['status_code' => 'FINISHED', 'permalink' => 'https://www.instagram.com/p/A/']),
        ]);

        $this->artisan('social:publish')->assertSuccessful();
        $this->assertSame('published', $a->fresh()->status);
        $this->assertSame('scheduled', $b->fresh()->status);

        $this->travel(21)->hours();
        $this->artisan('social:publish')->assertSuccessful();
        $this->assertSame('published', $b->fresh()->status);
    }

    public function test_metricool_handover_migration(): void
    {
        $this->travelTo(\Illuminate\Support\Carbon::create(2026, 12, 20, 19, 30, 0, 'Europe/Istanbul'));
        $other = Blog::create(['title' => ['en' => 'Prado'], 'slug' => 'prado', 'content' => ['en' => '<p>x</p>'], 'active' => true, 'published_at' => now()->subDays(3)]);
        $done = $this->makePost('instagram', ['metricool_post_id' => 'mc-1', 'shared_at' => '2026-12-16 10:00:00', 'attempts' => 3]);
        $ig = $this->makePost('instagram', ['metricool_post_id' => 'mc-2', 'shared_at' => '2026-12-18 10:00:00', 'attempts' => 3]);
        $tt = $this->makePost('tiktok', ['metricool_post_id' => 'mc-3', 'shared_at' => '2026-12-18 10:00:00', 'attempts' => 3]);
        $next = $this->makePost('instagram', ['blog_id' => $other->id, 'metricool_post_id' => 'mc-4', 'shared_at' => '2026-12-22 18:00:00', 'attempts' => 3]);
        $cancelled = $this->makePost('instagram', ['metricool_post_id' => 'mc-5', 'shared_at' => '2026-12-25 10:00:00', 'status' => 'cancelled', 'attempts' => 3]);

        (require base_path('database/migrations/2026_12_20_120000_hand_metricool_posts_to_panel.php'))->up();

        $this->assertSame('published', $done->fresh()->status);
        $this->assertSame('mc-1', $done->fresh()->metricool_post_id);
        foreach ([$ig, $tt] as $post) {
            $post->refresh();
            $this->assertSame('scheduled', $post->status);
            $this->assertNull($post->metricool_post_id);
            $this->assertSame(0, $post->attempts);
            $this->assertSame('2026-12-20 19:35', $post->shared_at->format('Y-m-d H:i'));
        }
        $this->assertSame('2026-12-21 18:00', $next->fresh()->shared_at->format('Y-m-d H:i'));
        $this->assertSame('cancelled', $cancelled->fresh()->status);
        $this->assertSame('mc-5', $cancelled->fresh()->metricool_post_id);
    }

    public function test_unaudited_tiktok_app_waits_without_using_attempts(): void
    {
        $this->tiktok();
        Setting::put('tiktok_token_expires_at', (string) now()->addDays(3)->timestamp);
        $post = $this->makePost('tiktok');
        Http::fake([
            'open.tiktokapis.com/v2/post/publish/creator_info/query/' => Http::response(['data' => ['privacy_level_options' => ['PUBLIC_TO_EVERYONE', 'SELF_ONLY']], 'error' => ['code' => 'ok']]),
            'open.tiktokapis.com/v2/post/publish/content/init/' => Http::response(['error' => ['code' => 'unaudited_client_can_only_post_to_private_accounts', 'message' => 'x']], 403),
        ]);

        $this->artisan('social:publish')->assertSuccessful();

        $post->refresh();
        $this->assertSame('scheduled', $post->status);
        $this->assertSame(0, $post->attempts);
        $this->assertTrue(TikTok::paused());
        // beklerken TikTok'a hiç istek gitmez
        $this->travel(2)->hours();
        $this->artisan('social:publish');
        Http::assertSentCount(3); // creator_info + herkese açık + sadece ben
        // bir gün sonra yeniden denenir
        $this->travel(23)->hours();
        $this->artisan('social:publish');
        Http::assertSentCount(6);
        $this->assertSame('scheduled', $post->fresh()->status);
    }

    public function test_unaudited_app_on_private_account_posts_self_only(): void
    {
        $this->tiktok();
        $post = $this->makePost('tiktok');
        Http::fake([
            'open.tiktokapis.com/v2/post/publish/creator_info/query/' => Http::response(['data' => ['privacy_level_options' => ['FOLLOWER_OF_CREATOR', 'SELF_ONLY']], 'error' => ['code' => 'ok']]),
            'open.tiktokapis.com/v2/post/publish/content/init/' => fn ($r) => $r['post_info']['privacy_level'] === 'SELF_ONLY'
                ? Http::response(['data' => ['publish_id' => 'p_5'], 'error' => ['code' => 'ok']])
                : Http::response(['error' => ['code' => 'unaudited_client_can_only_post_to_private_accounts', 'message' => 'x']], 403),
            'open.tiktokapis.com/v2/post/publish/status/fetch/' => Http::response(['data' => ['status' => 'PUBLISH_COMPLETE'], 'error' => ['code' => 'ok']]),
        ]);

        $this->artisan('social:publish')->assertSuccessful();

        $this->assertSame('published', $post->fresh()->status);
        $this->assertFalse(TikTok::paused());
    }

    private function buffer(): void
    {
        Setting::put('buffer_api_key', Crypt::encryptString('buf-key'));
        Setting::put('buffer_tiktok_channel_id', 'ch1');
    }

    public function test_buffer_key_is_checked_and_tiktok_channel_found(): void
    {
        $admin = User::factory()->admin()->create();
        $channel = fn (string $service) => ['id' => 'ch-' . $service, 'name' => 'tripspoilerofficial', 'service' => $service, 'isDisconnected' => false, 'isLocked' => false];
        Http::fake(['api.buffer.com*' => Http::sequence()
            ->push(['errors' => [['message' => 'Not authorized', 'extensions' => ['code' => 'UNAUTHORIZED']]]])
            ->push(['data' => ['account' => ['organizations' => [['id' => 'org1']]]]])
            ->push(['data' => ['channels' => [$channel('instagram')]]])
            ->push(['data' => ['account' => ['organizations' => [['id' => 'org1']]]]])
            ->push(['data' => ['channels' => [$channel('instagram'), $channel('tiktok')]]])]);

        $this->actingAs($admin)->put(route('tiktok.buffer'), ['buffer_key' => 'bad'])->assertSessionHas('error');
        $this->actingAs($admin)->put(route('tiktok.buffer'), ['buffer_key' => 'no-tiktok'])->assertSessionHas('error');
        $this->assertFalse(Buffer::connected());
        $this->actingAs($admin)->put(route('tiktok.buffer'), ['buffer_key' => 'good'])->assertSessionHas('success');

        $this->assertTrue(Buffer::connected());
        $this->assertSame('ch-tiktok', Setting::get('buffer_tiktok_channel_id'));
        $this->assertNotSame('good', Setting::get('buffer_api_key'));
        $this->actingAs($admin)->get(route('tiktok.index'))->assertOk()->assertSee('tripspoilerofficial');
        $this->actingAs($admin)->delete(route('tiktok.buffer.disconnect'))->assertSessionHas('success');
        $this->assertFalse(Buffer::connected());
    }

    public function test_tiktok_goes_through_buffer_even_while_own_app_is_unapproved(): void
    {
        $this->tiktok();
        $this->buffer();
        Setting::put('tiktok_paused_until', (string) now()->addHours(20)->timestamp);
        $post = $this->makePost('tiktok');
        Http::fake(['api.buffer.com*' => Http::sequence()
            ->push(['data' => ['createPost' => ['post' => ['id' => 'b1']]]])
            ->push(['data' => ['post' => ['status' => 'sending', 'externalLink' => null, 'error' => null]]])
            ->push(['data' => ['post' => ['status' => 'sent', 'externalLink' => 'https://www.tiktok.com/@tripspoilerofficial/photo/1', 'error' => null]]])]);

        $this->artisan('social:publish')->assertSuccessful();
        $this->assertSame('publish:buffer:b1', $post->fresh()->external_id);
        Http::assertSent(fn ($r) => ($in = $r['variables']['input'] ?? []) && ($in['mode'] ?? null) === 'shareNow' && $in['channelId'] === 'ch1'
            && $in['schedulingType'] === 'automatic' && $in['assets'] === [['image' => ['url' => self::IMG]]]
            && $in['metadata']['tiktok'] === ['title' => 'Colosseum Tickets Sold Out', 'isAiGenerated' => true, 'isBrandOrganic' => true]
            && $r->hasHeader('Authorization', 'Bearer buf-key'));

        $this->artisan('social:publish')->assertSuccessful();
        $post->refresh();
        $this->assertSame('published', $post->status);
        $this->assertSame('https://www.tiktok.com/@tripspoilerofficial/photo/1', $post->post_url);
        Http::assertSentCount(3); // TikTok'un kendisine istek gitmez
    }

    public function test_buffer_errors_retry_but_unknown_results_are_not_resent(): void
    {
        $this->buffer();
        $post = $this->makePost('tiktok');
        Http::fake(['api.buffer.com*' => Http::sequence()
            ->push(['data' => ['createPost' => ['message' => 'Image is too small']]])
            ->push(['data' => ['createPost' => ['post' => ['id' => 'b2']]]])
            ->whenEmpty(Http::response(['data' => ['post' => ['status' => 'sending', 'externalLink' => null, 'error' => null]]]))]);

        $this->artisan('social:publish');
        $post->refresh();
        $this->assertSame('scheduled', $post->status);
        $this->assertStringContainsString('Image is too small', $post->error);

        $this->travel(31)->minutes();
        $this->artisan('social:publish');
        $this->assertSame('publish:buffer:b2', $post->fresh()->external_id);

        // sonucu öğrenilemeyen gönderi yeniden gönderilmez (iki kez çıkmasın)
        $this->travel(3)->hours();
        $this->artisan('social:publish');
        $this->assertSame('failed', $post->fresh()->status);
    }

    public function test_buffer_timeout_while_creating_is_not_retried(): void
    {
        $this->buffer();
        $post = $this->makePost('tiktok');
        Http::fake(['api.buffer.com*' => fn () => throw new \Illuminate\Http\Client\ConnectionException('timeout')]);

        $this->artisan('social:publish');

        $this->assertSame('failed', $post->fresh()->status);
    }
}
