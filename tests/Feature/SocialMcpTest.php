<?php

namespace Tests\Feature;

use App\Mcp\Servers\SocialServer;
use App\Mcp\Social;
use App\Models\Blog;
use App\Models\City;
use App\Models\Country;
use App\Models\SocialImage;
use App\Models\SocialPost;
use App\Models\User;
use App\Services\Social\SafeImageFetcher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SocialMcpTest extends TestCase
{
    use RefreshDatabase;

    private Blog $rome;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('media');
        // testlerde DNS: "public.example" herkese açık bir IP'ye, "evil.example" yerel ağa çözülür
        SafeImageFetcher::$resolver = fn (string $host) => match ($host) {
            'evil.example' => ['127.0.0.1'],
            'meta.example' => ['169.254.169.254'],
            'mixed.example' => ['93.184.216.34', '10.0.0.5'],
            default => ['93.184.216.34'],
        };

        $italy = Country::create(['code' => 'IT', 'name' => 'Italy', 'slug' => 'italy', 'active' => true]);
        $rome = City::create(['country_id' => $italy->id, 'name' => 'Rome', 'slug' => 'rome', 'active' => true]);

        Storage::disk('media')->put('blogs/2026/11/aaaaaaaaaaaaaaaaaaaa.webp', $this->photo(1600, 900, 'webp'));
        $this->rome = Blog::create([
            'title' => ['en' => 'Colosseum Tickets Sold Out? 5 Ways to Still Get In'], 'slug' => 'colosseum-sold-out',
            'excerpt' => ['en' => 'How to still get in.'], 'tags' => ['en' => ['Rome', 'Tickets']],
            'content' => ['en' => '<p>Intro</p><img src="https://cdn.example/forum.jpg" alt="Forum"><img src="http://insecure.example/x.jpg">'],
            'active' => true, 'published_at' => now()->subDay(), 'cover_path' => 'blogs/2026/11/aaaaaaaaaaaaaaaaaaaa.webp', 'cover_focus' => 40,
        ]);
        $this->rome->cities()->attach($rome);
        Blog::create(['title' => ['en' => 'Draft'], 'slug' => 'draft', 'content' => ['en' => '<p>x</p>'], 'active' => false, 'cover_path' => 'blogs/2026/11/bbbbbbbbbbbbbbbbbbbb.webp']);
        Blog::create(['title' => ['en' => 'No cover'], 'slug' => 'no-cover', 'content' => ['en' => '<p>x</p>'], 'active' => true]);
        Blog::create(['title' => ['en' => 'Future'], 'slug' => 'future', 'content' => ['en' => '<p>x</p>'], 'active' => true, 'cover_path' => 'blogs/2026/11/cccccccccccccccccccc.webp', 'published_at' => now()->addDay()]);
    }

    protected function tearDown(): void
    {
        SafeImageFetcher::$resolver = null;
        parent::tearDown();
    }

    private function photo(int $w, int $h, string $format = 'jpg'): string
    {
        $file = UploadedFile::fake()->image("p.{$format}", $w, $h);

        return (string) file_get_contents($file->getRealPath());
    }

    public function test_endpoint_requires_login(): void
    {
        $this->postJson('/mcp/social', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'])->assertUnauthorized()->assertHeader('WWW-Authenticate');
        // Accept başlığı JSON olmasa da giriş sayfasına yönlenmez
        $this->post('/mcp/social', [], ['Accept' => 'text/event-stream', 'Authorization' => 'Bearer bad'])->assertUnauthorized()->assertHeader('WWW-Authenticate');
        $this->post('/mcp/social', [], ['Accept' => '*/*'])->assertUnauthorized();
    }

    public function test_editors_cannot_use_it(): void
    {
        $editor = User::factory()->create();
        $this->actingAs($editor, 'api')->postJson('/mcp/social', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'])->assertForbidden();
    }

    public function test_lists_only_published_articles_with_details(): void
    {
        SocialServer::tool(Social\GetArticles::class, [])
            ->assertOk()
            ->assertSee(['Colosseum Tickets Sold Out', '"total":1', 'Destination Guide', 'Rome', 'Italy', '/en/blog/colosseum-sold-out', 'aaaaaaaaaaaaaaaaaaaa.webp'])
            ->assertDontSee(['Draft', 'No cover', 'Future']);
    }

    public function test_not_shared_filter_and_share_log(): void
    {
        SocialServer::tool(Social\LogSocialPost::class, [
            'article' => 'colosseum-sold-out', 'platform' => 'instagram', 'status' => 'scheduled',
            'shared_at' => now()->addDay()->toIso8601String(), 'image_url' => 'https://admin.example/storage/media/social/x.jpg', 'metricool_post_id' => 'mc-1',
        ])->assertOk()->assertSee(['"result":"created"', 'mc-1', 'instagram', 'scheduled']);

        // aynı Metricool kimliği: güncellenir, yeni kayıt açılmaz
        SocialServer::tool(Social\LogSocialPost::class, ['article' => (string) $this->rome->id, 'platform' => 'instagram', 'status' => 'published', 'metricool_post_id' => 'mc-1'])
            ->assertOk()->assertSee(['"result":"updated"', 'published']);
        $this->assertSame(1, SocialPost::count());

        SocialServer::tool(Social\GetArticles::class, ['not_shared_since_days' => 30])->assertOk()->assertSee('"total":0');
        SocialServer::tool(Social\GetArticles::class, [])->assertOk()->assertSee(['"count":1', 'instagram']);
        SocialServer::tool(Social\GetSharedArticles::class, ['platform' => 'instagram'])->assertOk()->assertSee(['Colosseum Tickets Sold Out', 'mc-1', 'published']);
        SocialServer::tool(Social\GetSharedArticles::class, ['platform' => 'tiktok'])->assertOk()->assertSee('"count":0');

        // geçersiz platform ve yayında olmayan yazı reddedilir
        SocialServer::tool(Social\LogSocialPost::class, ['article' => 'colosseum-sold-out', 'platform' => 'facebook', 'status' => 'published'])->assertHasErrors();
        SocialServer::tool(Social\LogSocialPost::class, ['article' => 'draft', 'platform' => 'tiktok', 'status' => 'published'])->assertHasErrors(['Article not found']);
    }

    public function test_article_details_and_images(): void
    {
        SocialServer::tool(Social\GetArticle::class, ['article' => 'colosseum-sold-out'])
            ->assertOk()
            ->assertSee(['Intro', 'https://cdn.example/forum.jpg', '"role":"cover"', '"focus_y":40', 'share_history']);

        // görsel listesinde yalnızca https adresler
        $images = \App\Mcp\Social\Articles::images($this->rome, $this->rome->getTranslation('content', 'en'));
        $this->assertSame(['cover', 'content'], array_column($images, 'role'));
        $this->assertSame('https://cdn.example/forum.jpg', $images[1]['url']);
    }

    public function test_prepares_a_4x5_image_from_the_article_cover(): void
    {
        SocialServer::tool(Social\PrepareSocialImage::class, ['article' => 'colosseum-sold-out'])
            ->assertOk()->assertSee(['"width":1080', '"height":1350', '"format":"jpg"', '"fit_used":"contain"', '"crop_percent":0']);

        $image = SocialImage::sole();
        $this->assertSame('generated', $image->kind);
        $this->assertMatchesRegularExpression('~^social/\d{4}/\d{2}/[a-z0-9]{20}\.jpg$~', $image->path);
        $info = getimagesizefromstring(Storage::disk('media')->get($image->path));
        $this->assertSame([1080, 1350, 'image/jpeg'], [$info[0], $info[1], $info['mime']]);
        $this->assertStringEndsWith('.jpg', $image->url());
    }

    public function test_prepares_from_an_external_url_and_clean_layout(): void
    {
        Http::fake(['public.example/*' => Http::response($this->photo(1200, 1500), 200, ['Content-Type' => 'image/jpeg'])]);

        SocialServer::tool(Social\PrepareSocialImage::class, ['image_url' => 'https://public.example/p.jpg', 'layout' => 'clean'])
            ->assertOk()->assertSee(['"layout":"clean"', '"fit_used":"cover"']);
    }

    public function test_titled_layout_needs_a_headline_without_article(): void
    {
        Http::fake(['public.example/*' => Http::response($this->photo(1200, 1500), 200)]);

        SocialServer::tool(Social\PrepareSocialImage::class, ['image_url' => 'https://public.example/p.jpg'])->assertHasErrors(['headline']);
    }

    public function test_too_small_images_are_refused(): void
    {
        Http::fake(['public.example/*' => Http::response($this->photo(400, 300), 200)]);

        SocialServer::tool(Social\PrepareSocialImage::class, ['image_url' => 'https://public.example/p.jpg', 'layout' => 'clean'])->assertHasErrors(['too small']);
        $this->assertSame(0, SocialImage::count());
    }

    public function test_ssrf_protection(): void
    {
        Http::fake(['*' => Http::response($this->photo(1200, 1500), 200)]);
        $try = fn (string $url) => SocialServer::tool(Social\UploadSocialImage::class, ['image_url' => $url]);

        $try('http://public.example/p.jpg')->assertHasErrors(['Only https']);
        $try('https://evil.example/p.jpg')->assertHasErrors(['private or reserved']);
        $try('https://meta.example/latest/meta-data')->assertHasErrors(['private or reserved']);
        $try('https://mixed.example/p.jpg')->assertHasErrors(['private or reserved']);
        $try('https://10.0.0.1/p.jpg')->assertHasErrors(['private or reserved']);
        $try('https://[::1]/p.jpg')->assertHasErrors(['private or reserved']);
        $try('https://localhost/p.jpg')->assertHasErrors(['not allowed']);
        $try('https://public.example:8443/p.jpg')->assertHasErrors(['port']);
        $try('https://user:pw@public.example/p.jpg')->assertHasErrors(['credentials']);
        Http::assertNothingSent();
    }

    public function test_redirects_are_checked_again(): void
    {
        Http::fake([
            'public.example/*' => Http::response('', 302, ['Location' => 'https://evil.example/secret.jpg']),
            'evil.example/*' => Http::response($this->photo(1200, 1500), 200),
        ]);

        SocialServer::tool(Social\UploadSocialImage::class, ['image_url' => 'https://public.example/p.jpg'])->assertHasErrors(['private or reserved']);
        Http::assertSentCount(1);
    }

    public function test_uploads_from_url_and_base64_and_validates_type(): void
    {
        Http::fake([
            'public.example/ok.png' => Http::response($this->photo(2400, 1600, 'png'), 200),
            'public.example/page.html' => Http::response('<html>hi</html>', 200, ['Content-Type' => 'text/html']),
        ]);

        SocialServer::tool(Social\UploadSocialImage::class, ['image_url' => 'https://public.example/ok.png', 'article' => 'colosseum-sold-out'])
            ->assertOk()->assertSee(['"kind":"uploaded"', '"width":2160', '"format":"jpg"']);
        SocialServer::tool(Social\UploadSocialImage::class, ['image_url' => 'https://public.example/page.html'])->assertHasErrors(['Only JPEG, PNG or WebP']);

        SocialServer::tool(Social\UploadSocialImage::class, ['image_base64' => 'data:image/png;base64,' . base64_encode($this->photo(800, 800, 'png'))])
            ->assertOk()->assertSee('"width":800');
        SocialServer::tool(Social\UploadSocialImage::class, ['image_base64' => base64_encode('GIF89a not really')])->assertHasErrors(['Only JPEG, PNG or WebP']);
        SocialServer::tool(Social\UploadSocialImage::class, [])->assertHasErrors(['exactly one']);

        $this->assertSame(2, SocialImage::where('kind', 'uploaded')->count());
    }

    public function test_image_tools_are_rate_limited(): void
    {
        $user = User::factory()->admin()->create();
        $this->actingAs($user, 'api');
        for ($i = 0; $i < 10; $i++) {
            SocialServer::tool(Social\UploadSocialImage::class, [])->assertHasErrors(['exactly one']);
        }
        SocialServer::tool(Social\UploadSocialImage::class, [])->assertHasErrors(['Too many requests']);
    }

    public function test_generated_jpgs_survive_the_nightly_media_prune(): void
    {
        SocialServer::tool(Social\PrepareSocialImage::class, ['article' => 'colosseum-sold-out'])->assertOk();
        $path = SocialImage::sole()->path;
        $this->travel(3)->days();

        $this->artisan('media:prune')->assertSuccessful();
        Storage::disk('media')->assertExists($path);
    }
}
