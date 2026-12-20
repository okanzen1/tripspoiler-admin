<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Models\User;
use App\Services\Instagram;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class InstagramTest extends TestCase
{
    use RefreshDatabase;

    private function png(): string
    {
        $img = imagecreatetruecolor(20, 20);
        ob_start();
        imagepng($img);

        return (string) ob_get_clean();
    }

    private function fakeApi(array $media): void
    {
        Http::fake([
            'graph.instagram.com/v23.0/me/media*' => Http::response(['data' => $media]),
            'graph.instagram.com/v23.0/me*' => Http::response(['username' => 'tripspoilerofficial', 'name' => 'TripSpoiler', 'profile_picture_url' => 'https://cdn.test/avatar.jpg?x=1',
                'followers_count' => 10900, 'follows_count' => 35, 'media_count' => 459]),
            'graph.instagram.com/refresh_access_token*' => Http::response(['access_token' => 'refreshed', 'expires_in' => 5184000]),
            'cdn.test/*' => Http::response($this->png()),
        ]);
    }

    private function connect(int $expiresInDays = 50): void
    {
        Setting::put('instagram_app_id', '123');
        Setting::put('instagram_app_secret', Crypt::encryptString('secret'));
        Setting::put('instagram_token', Crypt::encryptString('token'));
        Setting::put('instagram_token_expires_at', (string) now()->addDays($expiresInDays)->timestamp);
        Setting::put('instagram_feed_enabled', '1');
    }

    public function test_sync_stores_profile_and_posts_with_copied_images(): void
    {
        Storage::fake('media');
        $this->connect();
        $this->fakeApi([
            ['id' => '1', 'media_type' => 'IMAGE', 'media_url' => 'https://cdn.test/1.jpg', 'permalink' => 'https://instagram.com/p/1', 'caption' => 'Christmas', 'like_count' => 15, 'comments_count' => 1],
            ['id' => '2', 'media_type' => 'VIDEO', 'media_url' => 'https://cdn.test/2.mp4', 'thumbnail_url' => 'https://cdn.test/2.jpg', 'permalink' => 'https://instagram.com/reel/2', 'comments_count' => 0],
        ]);

        $this->artisan('instagram:sync')->assertSuccessful();

        $feed = Instagram::feed();
        $this->assertSame('tripspoilerofficial', $feed['username']);
        $this->assertSame(10900, $feed['followers']);
        $this->assertCount(2, $feed['items']);
        $this->assertSame('video', $feed['items'][1]['type']);
        $this->assertNull($feed['items'][1]['likes']);
        $this->assertMatchesRegularExpression('~^instagram/\d{4}/\d{2}/[a-z0-9]{20}\.webp$~', $feed['items'][0]['image']);
        Storage::disk('media')->assertExists([$feed['items'][0]['image'], $feed['avatar']]);
        // token far from expiry: not refreshed
        Http::assertNotSent(fn ($r) => str_contains($r->url(), 'refresh_access_token'));

        // second sync: same images are not downloaded again
        $this->artisan('instagram:sync')->assertSuccessful();
        $this->assertSame($feed['items'][0]['image'], Instagram::feed()['items'][0]['image']);
        $this->assertSame($feed['avatar'], Instagram::feed()['avatar']);
    }

    public function test_token_is_refreshed_when_close_to_expiry(): void
    {
        Storage::fake('media');
        $this->connect(10);
        $this->fakeApi([]);

        $this->artisan('instagram:sync')->assertSuccessful();

        $this->assertSame('refreshed', Crypt::decryptString(Setting::get('instagram_token')));
        $this->assertGreaterThan(now()->addDays(55)->timestamp, (int) Setting::get('instagram_token_expires_at'));
    }

    public function test_failed_sync_keeps_old_feed_and_shows_error(): void
    {
        $this->connect();
        Setting::put('instagram_feed', json_encode(['username' => 'old', 'items' => []]));
        Http::fake(['*' => Http::response(['error' => ['message' => 'Invalid OAuth access token']], 400)]);

        $this->artisan('instagram:sync')->assertFailed();

        $this->assertSame('old', Instagram::feed()['username']);
        $this->assertStringContainsString('Invalid OAuth', Setting::get('instagram_error'));
    }

    public function test_admin_page_and_settings(): void
    {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)->get(route('instagram.index'))->assertOk()->assertSee('Generate token');

        $this->connect();
        Setting::put('instagram_feed', json_encode(['username' => 'tripspoilerofficial', 'avatar' => null, 'posts' => 1, 'followers' => 2, 'following' => 3,
            'items' => [['id' => '1', 'type' => 'image', 'image' => 'instagram/2026/12/abc.webp', 'url' => 'https://instagram.com/p/1', 'caption' => 'x', 'likes' => 5, 'comments' => 1, 'date' => null]]]));
        $this->actingAs($admin)->get(route('instagram.index'))->assertOk()->assertSee('@tripspoilerofficial');

        $version = Setting::get('page_cache_version');
        $this->actingAs($admin)->put(route('instagram.toggle'), ['enabled' => '0'])->assertRedirect();
        $this->assertFalse(Instagram::enabled());
        $this->assertNotSame($version, Setting::get('page_cache_version'));

        $this->actingAs($admin)->get(route('management.index'))->assertOk()->assertSee('Instagram');
    }

    public function test_pasted_instagram_login_token_connects_and_syncs(): void
    {
        Storage::fake('media');
        $admin = User::factory()->admin()->create();
        Http::fake([
            'graph.instagram.com/v23.0/me/media*' => Http::response(['data' => []]),
            'graph.instagram.com/v23.0/me?fields=user_id*' => Http::response(['user_id' => '1784', 'username' => 'tripspoilerofficial']),
            'graph.instagram.com/v23.0/me*' => Http::response(['username' => 'tripspoilerofficial', 'media_count' => 3]),
        ]);

        $this->actingAs($admin)->put(route('instagram.token'), ['token' => 'IGAA' . str_repeat('x', 40)])->assertSessionHas('success');

        $this->assertTrue(Instagram::connected());
        $this->assertSame('instagram', Instagram::host());
        $this->assertSame('1784', Setting::get('instagram_user_id'));
        $this->assertSame('tripspoilerofficial', Instagram::feed()['username']);
    }

    public function test_pasted_facebook_token_uses_the_linked_instagram_account(): void
    {
        Storage::fake('media');
        $admin = User::factory()->admin()->create();
        Http::fake([
            'graph.instagram.com/*' => Http::response(['error' => ['message' => 'Invalid OAuth access token']], 400),
            'graph.facebook.com/v23.0/me/assigned_instagram_accounts*' => Http::response(['data' => []]),
            'graph.facebook.com/v23.0/me/accounts*' => Http::response(['data' => [['instagram_business_account' => ['id' => '555']]]]),
            'graph.facebook.com/v23.0/555/media*' => Http::response(['data' => []]),
            'graph.facebook.com/v23.0/555*' => Http::response(['username' => 'tripspoilerofficial']),
        ]);

        $this->actingAs($admin)->put(route('instagram.token'), ['token' => 'EAA' . str_repeat('y', 40)])->assertSessionHas('success');

        $this->assertSame('facebook', Instagram::host());
        $this->assertSame('555', Setting::get('instagram_user_id'));
        $this->assertSame('0', Setting::get('instagram_token_expires_at'));
    }

    public function test_bad_token_is_rejected(): void
    {
        $admin = User::factory()->admin()->create();
        Http::fake(['*' => Http::response(['error' => ['message' => 'Invalid OAuth access token']], 400)]);

        $this->actingAs($admin)->put(route('instagram.token'), ['token' => str_repeat('z', 40)])->assertSessionHas('error');
        $this->assertFalse(Instagram::connected());
    }
}
