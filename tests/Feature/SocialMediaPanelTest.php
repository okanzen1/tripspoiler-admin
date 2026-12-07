<?php

namespace Tests\Feature;

use App\Mcp\Servers\SocialServer;
use App\Mcp\Social;
use App\Models\Blog;
use App\Models\SocialPost;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Yönetim › Social Media: ChatGPT / Metricool paylaşım kayıtlarının panel görünümü (yalnızca okur) */
class SocialMediaPanelTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Blog $rome;

    private Blog $paris;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('media');
        Http::preventStrayRequests();

        $this->admin = User::factory()->admin()->create();
        $this->rome = Blog::create(['title' => ['en' => 'Colosseum Tickets Sold Out'], 'slug' => 'colosseum-sold-out', 'content' => ['en' => '<p>x</p>'],
            'active' => true, 'published_at' => now()->subDays(3), 'cover_path' => 'blogs/2026/11/aaaaaaaaaaaaaaaaaaaa.webp']);
        $this->paris = Blog::create(['title' => ['en' => 'Louvre Without the Queue'], 'slug' => 'louvre-queue', 'content' => ['en' => '<p>x</p>'],
            'active' => true, 'published_at' => now()->subDays(3), 'cover_path' => 'blogs/2026/11/bbbbbbbbbbbbbbbbbbbb.webp']);

        // aynı yazı iki platformda: Instagram yayınlandı, TikTok planlanmış ve saati geçmiş (durumu bildirilmemiş)
        SocialPost::create(['blog_id' => $this->rome->id, 'platform' => 'instagram', 'status' => 'published', 'shared_at' => now()->subDays(2)->setTime(18, 0),
            'published_at' => now()->subDays(2)->setTime(18, 2), 'image_url' => 'https://admin.example/storage/media/social/2026/12/rome.jpg', 'metricool_post_id' => 'mc-ig-1',
            'post_url' => 'https://www.instagram.com/p/ABC123/', 'caption' => "Colosseum sold out? Here is how to still get in.\n\n#rome #colosseum #italytravel"]);
        SocialPost::create(['blog_id' => $this->rome->id, 'platform' => 'tiktok', 'status' => 'scheduled', 'shared_at' => now()->subDay()->setTime(19, 0),
            'image_url' => 'https://admin.example/storage/media/social/2026/12/rome.jpg', 'metricool_post_id' => 'mc-tt-1',
            'caption' => "Colosseum sold out? Here is how to still get in.\n\n#rome #colosseum #italytravel"]);
        // başka yazı: gelecekte planlı (Instagram) ve başarısız (TikTok)
        SocialPost::create(['blog_id' => $this->paris->id, 'platform' => 'instagram', 'status' => 'scheduled', 'shared_at' => now()->addDays(2)->setTime(18, 0),
            'image_url' => 'https://admin.example/storage/media/social/2026/12/paris.jpg', 'metricool_post_id' => 'mc-ig-2', 'caption' => 'Skip the Louvre line. #paris']);
        SocialPost::create(['blog_id' => $this->paris->id, 'platform' => 'tiktok', 'status' => 'failed', 'shared_at' => now()->addDays(2)->setTime(18, 0),
            'image_url' => 'https://broken.example/missing.jpg', 'metricool_post_id' => 'mc-tt-2', 'error' => 'TikTok account disconnected']);
    }

    public function test_only_admins_can_open_it(): void
    {
        $this->get(route('social-media.index'))->assertRedirect(route('login'));
        // editör: panelin genel kuralı gibi ana sayfaya yönlenir
        $this->actingAs(User::factory()->create())->get(route('social-media.index'))->assertRedirect(route('analytics.index'));
        $this->actingAs($this->admin)->get(route('social-media.index'))->assertOk();
    }

    public function test_list_shows_counts_grouped_posts_and_images_from_their_urls(): void
    {
        $response = $this->actingAs($this->admin)->get(route('social-media.index'))->assertOk();

        // sayılar: toplam 4, yayınlanan 1, planlanan 2 (biri saati geçmiş), başarısız 1
        $response->assertSeeInOrder(['Toplam paylaşım', '4', 'Yayınlandı', '1', 'Planlandı', '2', '1 tanesinin saati geçti', 'Başarısız', '1'], false);
        $response->assertSee('1 planlanmış gönderinin saati geçti ama yayınlandığı bildirilmedi.');

        // aynı yazının iki platformu tek kartta: başlık bir kez, iki platform rozeti
        $html = $response->getContent();
        $this->assertSame(1, substr_count($html, '<h2 class="text-base font-semibold leading-snug text-slate-900">Colosseum Tickets Sold Out</h2>'));
        $response->assertSee(['4 paylaşım · 2 yazı', 'mc-ig-1', 'mc-tt-1', 'mc-tt-2', 'TikTok account disconnected', 'https://www.instagram.com/p/ABC123/', 'Gönderiyi aç']);
        $response->assertSee($this->rome->siteUrl());

        // görsel kayıttaki adresinden, tembel yüklenir: satırda küçük + detayda büyük (aynı adres; iki platform için tekrar edilmez); hata göstergesi hazır
        $this->assertSame(2, substr_count($html, 'src="https://admin.example/storage/media/social/2026/12/rome.jpg"'));
        $response->assertSee(['Detay', 'Yenile', '<details class="group/row" id="blog-' . $this->rome->id . '"'], false);
        $response->assertSee(['loading="lazy"', 'data-social-error', 'data-social-lightbox', 'aspect-[4/5]', 'https://broken.example/missing.jpg'], false);

        // açıklama ve hashtag'ler; iki platformda aynı açıklama bir kez
        $response->assertSee(['Colosseum sold out? Here is how to still get in.', '#rome', '#colosseum', '#italytravel', 'iki platformda aynı', 'Skip the Louvre line.', '#paris']);
        $this->assertSame(1, substr_count($html, 'Colosseum sold out? Here is how to still get in.'));

        // planlanan / gerçekleşen tarihler; saati geçen kayıt yayınlandı sayılmaz
        $response->assertSee([now()->subDays(2)->format('d.m.Y') . ' 18:00', now()->subDays(2)->format('d.m.Y') . ' 18:02', 'Saati geçti · doğrulanmadı', 'Doğrulanmadı']);
    }

    public function test_viewing_never_changes_statuses_or_files(): void
    {
        $before = SocialPost::orderBy('id')->get(['id', 'status', 'shared_at', 'published_at', 'image_url'])->toArray();

        $this->actingAs($this->admin)->get(route('social-media.index'))->assertOk();
        $this->actingAs($this->admin)->get(route('social-media.index', ['view' => 'calendar']))->assertOk();

        $this->assertSame($before, SocialPost::orderBy('id')->get(['id', 'status', 'shared_at', 'published_at', 'image_url'])->toArray());
        $this->assertSame([], Storage::disk('media')->allFiles());
        $this->assertSame('scheduled', SocialPost::where('metricool_post_id', 'mc-tt-1')->value('status'));
    }

    public function test_filters_by_platform_status_and_date(): void
    {
        $this->actingAs($this->admin);

        $this->get(route('social-media.index', ['platform' => 'tiktok']))->assertOk()
            ->assertSee(['mc-tt-1', 'mc-tt-2', '2 paylaşım · 2 yazı'])->assertDontSee(['mc-ig-1', 'mc-ig-2']);

        $this->get(route('social-media.index', ['status' => 'overdue']))->assertOk()
            ->assertSee(['mc-tt-1', '1 paylaşım · 1 yazı'])->assertDontSee(['mc-ig-1', 'mc-ig-2', 'mc-tt-2']);

        $this->get(route('social-media.index', ['status' => 'published']))->assertOk()
            ->assertSee('mc-ig-1')->assertDontSee(['mc-tt-1', 'mc-ig-2']);

        $this->get(route('social-media.index', ['from' => now()->addDay()->format('Y-m-d'), 'to' => now()->addDays(5)->format('Y-m-d')]))->assertOk()
            ->assertSee(['mc-ig-2', 'mc-tt-2', 'Louvre Without the Queue'])->assertDontSee(['mc-ig-1', 'mc-tt-1']);

        $this->get(route('social-media.index', ['platform' => 'facebook']))->assertSessionHasErrors('platform');
        $this->get(route('social-media.index', ['status' => 'instagram', 'platform' => 'tiktok', 'from' => '2026-99-01']))->assertSessionHasErrors(['status', 'from']);
    }

    public function test_calendar_view_shows_the_month(): void
    {
        $this->actingAs($this->admin);
        $month = SocialPost::where('metricool_post_id', 'mc-ig-2')->value('shared_at');

        $this->get(route('social-media.index', ['view' => 'calendar', 'month' => $month->format('Y-m')]))->assertOk()
            ->assertSee(['Louvre Without the Queue', 'https://admin.example/storage/media/social/2026/12/paris.jpg', 'Önceki ay', 'Sonraki ay'])
            ->assertSee('loading="lazy"', false);

        // başka ay boş
        $this->get(route('social-media.index', ['view' => 'calendar', 'month' => $month->copy()->addMonths(3)->format('Y-m')]))->assertOk()
            ->assertSee('Bu ay 0 paylaşım')->assertDontSee('Louvre Without the Queue');
    }

    public function test_management_page_links_to_it(): void
    {
        $this->actingAs($this->admin)->get(route('management.index'))->assertOk()
            ->assertSee(['Social Media', route('social-media.index'), '1 yayında · 2 planlandı']);
    }

    public function test_mcp_status_update_keeps_the_plan_and_records_the_real_publish(): void
    {
        $this->actingAs($this->admin, 'api');
        $planned = SocialPost::where('metricool_post_id', 'mc-tt-1')->value('shared_at');

        // saati geçmiş gönderiler ChatGPT'ye "kontrol et" diye işaretlenir
        SocialServer::tool(Social\GetSharedArticles::class, ['needs_status_check' => true])->assertOk()
            ->assertSee(['"count":1', 'mc-tt-1', '"needs_status_check":true'])->assertDontSee('mc-ig-2');

        SocialServer::tool(Social\LogSocialPost::class, [
            'article' => 'colosseum-sold-out', 'platform' => 'tiktok', 'status' => 'published', 'metricool_post_id' => 'mc-tt-1',
            'published_at' => '2026-12-06T16:05:00Z', 'post_url' => 'https://www.tiktok.com/@tripspoiler/video/123',
        ])->assertOk()->assertSee(['"result":"updated"', 'published', 'tiktok.com']);

        $post = SocialPost::where('metricool_post_id', 'mc-tt-1')->first();
        $this->assertTrue($post->shared_at->equalTo($planned)); // planlanan zaman silinmedi
        $this->assertSame('2026-12-06 19:05', $post->published_at->format('Y-m-d H:i')); // İstanbul saatine çevrildi
        $this->assertSame('https://www.tiktok.com/@tripspoiler/video/123', $post->post_url);
        $this->assertSame('https://admin.example/storage/media/social/2026/12/rome.jpg', $post->image_url);
        $this->assertSame(0, SocialPost::overdue()->count());

        SocialServer::tool(Social\LogSocialPost::class, ['article' => 'louvre-queue', 'platform' => 'instagram', 'status' => 'published', 'metricool_post_id' => 'mc-ig-2', 'post_url' => 'http://insecure.example/p'])
            ->assertHasErrors();
    }

    public function test_admin_updates_status_by_hand(): void
    {
        $post = SocialPost::where('metricool_post_id', 'mc-tt-1')->first();
        $planned = $post->shared_at;

        // editör değiştiremez
        $this->actingAs(User::factory()->create())->patch(route('social-media.update', $post), ['status' => 'published']);
        $this->assertSame('scheduled', $post->fresh()->status);

        $this->actingAs($this->admin)->get(route('social-media.index'))->assertSee(['Durumu değiştir', route('social-media.update', $post)]);

        // yayınlandı: zaman boşsa planlanan zaman alınır, link kaydedilir; görsel ve plan değişmez
        $this->from(route('social-media.index'))->patch(route('social-media.update', $post), ['status' => 'published', 'post_url' => 'https://www.tiktok.com/@tripspoiler/video/9'])
            ->assertRedirect(route('social-media.index'))->assertSessionHas('success')->assertSessionHas('social_open', 'blog-' . $this->rome->id);
        $post->refresh();
        $this->assertSame('published', $post->status);
        $this->assertTrue($post->published_at->equalTo($planned));
        $this->assertTrue($post->shared_at->equalTo($planned));
        $this->assertSame('https://www.tiktok.com/@tripspoiler/video/9', $post->post_url);
        $this->assertSame('https://admin.example/storage/media/social/2026/12/rome.jpg', $post->image_url);

        // verilen gerçek zaman
        $this->patch(route('social-media.update', $post), ['status' => 'published', 'published_at' => '2026-12-06T19:12']);
        $this->assertSame('2026-12-06 19:12', $post->fresh()->published_at->format('Y-m-d H:i'));

        // başarısız: hata notu kalır, yayın zamanı silinir
        $this->patch(route('social-media.update', $post), ['status' => 'failed', 'error' => 'Video rejected']);
        $post->refresh();
        $this->assertSame(['failed', 'Video rejected', null], [$post->status, $post->error, $post->published_at]);

        // geçersiz girişler
        $this->patch(route('social-media.update', $post), ['status' => 'live'])->assertSessionHasErrors('status');
        $this->patch(route('social-media.update', $post), ['status' => 'published', 'post_url' => 'javascript:alert(1)'])->assertSessionHasErrors('post_url');
        $this->assertSame(4, SocialPost::count());
        $this->assertSame([], Storage::disk('media')->allFiles());
    }

    public function test_hashtags_are_split_from_the_caption(): void
    {
        $post = new SocialPost(['caption' => "Rome on a budget!  Tips inside.\n\n#Rome #travel_tips #roma2026 #rome email@x.com C#"]);

        $this->assertSame(['Rome', 'travel_tips', 'roma2026', 'rome'], $post->hashtags());
        $this->assertSame("Rome on a budget! Tips inside.\n\nemail@x.com C#", $post->captionText());
    }
}
