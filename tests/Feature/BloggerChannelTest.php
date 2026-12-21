<?php

namespace Tests\Feature;

use App\Models\Blog;
use App\Models\ChannelPost;
use App\Services\Channels\Channels;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class BloggerChannelTest extends TestCase
{
    use RefreshDatabase;

    public function test_connects_refreshes_token_and_posts_a_blog(): void
    {
        Http::fake([
            'oauth2.googleapis.com/token' => Http::sequence()
                ->push(['access_token' => 'a1', 'expires_in' => 3600, 'refresh_token' => 'r1'])
                ->push(['access_token' => 'a2', 'expires_in' => 3600]),
            'www.googleapis.com/blogger/v3/users/self/blogs' => Http::response(['items' => [['id' => '111', 'name' => 'agkonaklilar fm', 'url' => 'https://agkonaklilar.blogspot.com/'], ['id' => '777', 'name' => 'TripSpoiler', 'url' => 'https://tripspoiler.blogspot.com/']]]),
            'www.googleapis.com/blogger/v3/blogs/777/posts/' => Http::response(['id' => '555', 'url' => 'https://tripspoiler.blogspot.com/2026/12/rome.html']),
        ]);

        $ch = Channels::get('blogger');
        $ch->saveCredentials(['client_id' => 'cid.apps.googleusercontent.com', 'client_secret' => 'sec']);
        $this->assertTrue($ch->hasCredentials());
        $this->assertFalse($ch->connected());
        $this->assertStringContainsString('access_type=offline', $ch->authorizeUrl('st'));

        $ch->handleCallback('code123');
        $this->assertTrue($ch->connected());
        $this->assertSame('TripSpoiler', $ch->account());
        $this->assertTrue($ch->enabled());

        // anahtar bitmiş gibi: gönderimden önce yenilenir
        $ch->put('token_expires_at', (string) now()->subMinute()->timestamp);
        $blog = Blog::create(['title' => ['en' => 'Rome & guide'], 'slug' => 'rome-guide', 'content' => ['en' => '<p>x</p>'], 'excerpt' => ['en' => 'All about Rome.'], 'active' => true]);
        $post = $ch->send($blog);

        $this->assertSame('555', $post->remote_id);
        $this->assertSame('https://tripspoiler.blogspot.com/2026/12/rome.html', $post->url);
        $this->assertSame('a2', $ch->secret('token'));
        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/blogs/777/posts/')
            && $r->hasHeader('Authorization', 'Bearer a2')
            && $r['title'] === 'Rome & guide'
            && str_contains($r['content'], 'All about Rome.')
            && str_contains($r['content'], 'Read the full guide'));
        $this->assertSame(1, ChannelPost::where('channel', 'blogger')->count());
    }

    public function test_management_and_channel_pages_render(): void
    {
        $this->actingAs(\App\Models\User::factory()->create(['role' => 'admin']));
        $this->get(route('channels.index', 'blogger'))->assertOk()->assertSee('Blogger API v3')->assertSee(route('channels.callback', 'blogger'));
        $this->get(route('management.index'))->assertOk()->assertSee('Blogger');
    }
}
