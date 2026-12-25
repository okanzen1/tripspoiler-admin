<?php

namespace Tests\Feature;

use App\Models\Blog;
use App\Models\PinterestPin;
use App\Models\Setting;
use App\Models\User;
use App\Services\Pinterest;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PinterestTest extends TestCase
{
    use RefreshDatabase;

    private function connect(): void
    {
        Setting::put('pinterest_app_id', '1234');
        Setting::put('pinterest_app_secret', Crypt::encryptString('secret'));
        Setting::put('pinterest_access_token', Crypt::encryptString('access'));
        Setting::put('pinterest_refresh_token', Crypt::encryptString('refresh'));
        Setting::put('pinterest_token_expires_at', (string) now()->addDays(20)->timestamp);
        Setting::put('pinterest_board_id', '987');
        Setting::put('pinterest_enabled', '1');
        Setting::put('pinterest_daily', '10');
    }

    private function blog(string $slug, array $extra = []): Blog
    {
        return Blog::create(['title' => ['en' => ucfirst($slug), 'tr' => 'TR ' . $slug], 'slug' => $slug, 'excerpt' => ['en' => 'Excerpt ' . $slug],
            'content' => ['en' => '<p>x</p>'], 'active' => true, 'published_at' => now()->subDays(3), 'cover_path' => 'blogs/2026/11/' . $slug . '.webp', ...$extra]);
    }

    public function test_scheduled_send_posts_published_blogs_in_order_once_and_respects_daily_limit(): void
    {
        $this->connect();
        Setting::put('pinterest_daily', '2');
        $this->travelTo(now()->setTime(21, 7)); // son saat: kalan hakkın hepsi gönderilir
        $older = $this->blog('older', ['published_at' => now()->subDays(10)]);
        $newer = $this->blog('newer');
        $third = $this->blog('third', ['published_at' => now()->subDay()]);
        $this->blog('draft', ['active' => false]);
        $this->blog('no-cover', ['cover_path' => null]);
        $this->blog('future', ['published_at' => now()->addDays(5)]);

        $n = 0;
        Http::fake(['api.pinterest.com/v5/pins' => function ($request) use (&$n) {
            return Http::response(['id' => 'pin' . ++$n]);
        }]);

        $this->artisan('pinterest:send')->assertSuccessful();
        $this->assertSame(['older', 'newer'], PinterestPin::orderBy('id')->get()->map->blog->pluck('slug')->all());

        Http::assertSent(fn ($r) => $r['board_id'] === '987' && $r['title'] === 'Older' && $r['description'] === 'Excerpt older'
            && $r['link'] === config('site.url') . '/en/blog/older' && str_ends_with($r['media_source']['url'], 'blogs/2026/11/older.webp'));

        // günlük sınır doldu: aynı gün tekrar çalışınca gönderilmez
        $this->artisan('pinterest:send');
        $this->assertSame(2, PinterestPin::count());

        // ertesi gün sıradaki gider; gönderilmiş olanlar bir daha gitmez
        $this->travelTo(now()->addDay()->setTime(21, 7));
        $this->artisan('pinterest:send');
        $this->assertSame(3, PinterestPin::count());
        $this->assertTrue($third->pinterestPins()->sent()->exists());
        $this->assertSame(0, Pinterest::queue()->count());
        $this->assertSame(1, $older->pinterestPins()->count());
    }

    public function test_nothing_is_sent_when_disabled_or_outside_hours(): void
    {
        $this->connect();
        $this->blog('one');
        Http::fake();

        $this->travelTo(now()->setTime(3, 7));
        $this->artisan('pinterest:send');
        Setting::put('pinterest_enabled', '0');
        $this->travelTo(now()->setTime(12, 7));
        $this->artisan('pinterest:send');

        Http::assertNothingSent();
        $this->assertSame(0, PinterestPin::count());
    }

    public function test_failed_pin_is_retried_automatically_after_a_pause_up_to_three_times(): void
    {
        $this->connect();
        Setting::put('pinterest_daily', '50');
        $this->travelTo(now()->setTime(9, 7));
        $blog = $this->blog('one');
        $works = false;
        Http::fake(['api.pinterest.com/v5/pins' => function () use (&$works) {
            return $works ? Http::response(['id' => 'ok1']) : Http::response(['message' => 'Invalid image'], 400);
        }]);

        $this->artisan('pinterest:send');
        $pin = PinterestPin::first();
        $this->assertNull($pin->pin_id);
        $this->assertStringContainsString('Invalid image', $pin->error);
        $this->assertSame(0, Pinterest::queue()->count()); // hemen tekrar denenmez

        $this->travelTo(now()->addHours(2));
        $this->artisan('pinterest:send');
        $this->assertSame(1, PinterestPin::count());

        $this->travelTo(now()->addHours(2)); // 4 saat geçti: yeniden denenir
        $this->artisan('pinterest:send');
        $this->travelTo(now()->addHours(4));
        $this->artisan('pinterest:send');
        $this->assertSame(3, PinterestPin::count());

        $this->travelTo(now()->addHours(4)); // 3 denemede durur
        $this->artisan('pinterest:send');
        $this->assertSame(3, PinterestPin::count());
        $this->assertSame(1, Pinterest::givenUp()->count());

        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)->get(route('pinterest.index'))->assertOk()
            ->assertSee(__('Gönderilemeyenler (:count)', ['count' => 1]))->assertSee('Invalid image')->assertSee(route('pinterest.send', $blog));
        $this->get(route('blogs.edit', $blog))->assertSee('Invalid image')->assertSee(route('pinterest.send', $blog));

        // "Hepsini yeniden sıraya al": hata kayıtları silinir, blog hemen sıraya döner
        $this->post(route('pinterest.retry'))->assertRedirect();
        $this->assertTrue($blog->is(Pinterest::queue()->first()));

        // elle gönderim: başarılı olunca blog listesinde "Pinterest ✓"
        $works = true;
        $this->post(route('pinterest.send', $blog))->assertSessionHas('success');
        $this->get(route('blogs.index'))->assertSee('Pinterest ✓');
        $this->get(route('pinterest.index'))->assertSee('https://www.pinterest.com/pin/ok1/');
    }

    public function test_manual_send_never_resends_and_needs_a_cover(): void
    {
        $this->connect();
        $fresh = $this->blog('fresh');
        $sent = $this->blog('sent');
        $noCover = $this->blog('no-cover', ['cover_path' => null]);
        PinterestPin::create(['blog_id' => $sent->id, 'pin_id' => 'old', 'board_id' => '987']);
        Http::fake(['api.pinterest.com/v5/pins' => Http::response(['id' => 'new'])]);
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->get(route('blogs.edit', $fresh))->assertOk()->assertSee(route('pinterest.send', $fresh));
        $this->get(route('blogs.edit', $sent))->assertOk()->assertDontSee(route('pinterest.send', $sent))->assertSee(__('Pini aç'));
        $this->get(route('blogs.edit', $noCover))->assertOk()->assertDontSee(route('pinterest.send', $noCover));

        $this->post(route('pinterest.send', $fresh))->assertSessionHas('success');
        $this->post(route('pinterest.send', $sent))->assertSessionHas('error');
        $this->post(route('pinterest.send', $noCover))->assertSessionHas('error');
        $this->post(route('pinterest.send', $fresh))->assertSessionHas('error'); // ikinci kez de gitmez

        Http::assertSentCount(1);
        $this->assertTrue($fresh->pinterestPins()->first()->manual);
        $this->assertSame(['old'], $sent->pinterestPins()->pluck('pin_id')->all());
    }

    public function test_without_a_chosen_board_each_city_gets_its_own_board(): void
    {
        $this->connect();
        Setting::put('pinterest_board_id', null);
        Setting::put('pinterest_scope', 'boards:read,boards:write,pins:read,pins:write,user_accounts:read');
        $country = \App\Models\Country::create(['code' => 'IT', 'name' => 'Italy', 'slug' => 'italy', 'active' => true]);
        $rome = \App\Models\City::create(['country_id' => $country->id, 'name' => 'Rome', 'slug' => 'rome', 'active' => true]);
        $milan = \App\Models\City::create(['country_id' => $country->id, 'name' => 'Milan', 'slug' => 'milan', 'active' => true]);
        $romeA = $this->blog('rome-a');
        $romeA->cities()->attach($rome);
        $romeB = $this->blog('rome-b');
        $romeB->cities()->attach($rome);
        $milanBlog = $this->blog('milan');
        $milanBlog->cities()->attach($milan);
        $general = $this->blog('general');

        $created = [];
        Http::fake([
            // Milan panosu Pinterest'te zaten var: yenisi açılmaz
            'api.pinterest.com/v5/boards?*' => Http::response(['items' => [['id' => '700', 'name' => 'Milan Travel Guide']], 'bookmark' => null]),
            'api.pinterest.com/v5/boards' => function ($request) use (&$created) {
                $created[] = $request['name'];

                return Http::response(['id' => (string) (800 + count($created)), 'name' => $request['name']]);
            },
            'api.pinterest.com/v5/pins' => fn ($request) => Http::response(['id' => 'pin-' . $request['board_id']]),
        ]);

        $service = app(Pinterest::class);
        foreach ([$romeA, $romeB, $milanBlog, $general] as $blog) {
            $service->send($blog);
        }

        $this->assertSame(['Rome Travel Guide', 'TripSpoiler Travel Guides'], $created);
        $this->assertSame(['801', '801', '700', '802'], PinterestPin::orderBy('id')->pluck('board_id')->all());
        $this->assertSame('Rome Travel Guide', Pinterest::boardMap()['city:' . $rome->id]['name']);

        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)->get(route('pinterest.index'))->assertOk()->assertSee('Rome Travel Guide')->assertSee('Milan Travel Guide');
    }

    public function test_old_connection_without_board_permission_asks_to_reconnect(): void
    {
        $this->connect();
        Setting::put('pinterest_board_id', null);
        Setting::put('pinterest_scope', 'boards:read,pins:read,pins:write,user_accounts:read');
        $blog = $this->blog('one');
        Setting::put('pinterest_scope', null); // Pinterest izinleri bildirmedi: denenir
        Http::fake([
            // testler aylar ileri gider: erişim anahtarı yenilenir
            'api.pinterest.com/v5/oauth/token' => Http::response(['access_token' => 'acc', 'expires_in' => 2592000]),
            'api.pinterest.com/v5/boards?*' => Http::response(['items' => [], 'bookmark' => null]),
            'api.pinterest.com/v5/boards' => Http::response(['code' => 3, 'message' => 'Authorization failed.'], 403),
        ]);

        $pin = app(Pinterest::class)->send($blog);

        $this->assertNull($pin->pin_id);
        $this->assertStringContainsString('yeniden bağlan', $pin->error);
        $this->assertStringContainsString('Authorization failed', $pin->error);
        Http::assertNotSent(fn ($r) => str_ends_with($r->url(), '/pins'));
    }

    public function test_expired_token_is_refreshed_before_sending(): void
    {
        $this->connect();
        Setting::put('pinterest_token_expires_at', (string) now()->subMinute()->timestamp);
        $blog = $this->blog('one');
        Http::fake([
            'api.pinterest.com/v5/oauth/token' => Http::response(['access_token' => 'fresh', 'expires_in' => 2592000]),
            'api.pinterest.com/v5/pins' => Http::response(['id' => 'p1']),
        ]);

        app(Pinterest::class)->send($blog);

        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/oauth/token') && $r['grant_type'] === 'refresh_token' && $r['refresh_token'] === 'refresh');
        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/pins') && $r->hasHeader('Authorization', 'Bearer fresh'));
        $this->assertSame('refresh', Crypt::decryptString(Setting::get('pinterest_refresh_token'))); // yeni gelmezse eskisi kalır
    }

    public function test_connect_flow_stores_encrypted_tokens_and_settings_page_lists_boards(): void
    {
        Setting::put('pinterest_app_id', '1234');
        Setting::put('pinterest_app_secret', Crypt::encryptString('secret'));
        $admin = User::factory()->admin()->create();

        $redirect = $this->actingAs($admin)->get(route('pinterest.connect'))->assertRedirect()->headers->get('Location');
        $this->assertStringStartsWith('https://www.pinterest.com/oauth/?', $redirect);
        parse_str(parse_url($redirect, PHP_URL_QUERY), $query);

        Http::fake([
            'api.pinterest.com/v5/oauth/token' => Http::response(['access_token' => 'acc', 'refresh_token' => 'ref', 'expires_in' => 2592000, 'scope' => 'boards:read,boards:write,pins:read,pins:write,user_accounts:read']),
            'api.pinterest.com/v5/user_account' => Http::response(['username' => 'tripspoiler']),
            'api.pinterest.com/v5/boards*' => Http::response(['items' => [['id' => '55', 'name' => 'Travel Guides']], 'bookmark' => null]),
        ]);

        // yanlış state reddedilir
        $this->get(route('pinterest.callback', ['code' => 'c', 'state' => 'wrong']))->assertSessionHas('error');
        $this->assertFalse(Pinterest::connected());

        $this->actingAs($admin)->get(route('pinterest.connect'));
        parse_str(parse_url($this->get(route('pinterest.connect'))->headers->get('Location'), PHP_URL_QUERY), $query);
        $this->get(route('pinterest.callback', ['code' => 'c', 'state' => $query['state']]))->assertSessionHas('success');

        $this->assertTrue(Pinterest::connected());
        $this->assertNotSame('acc', Setting::get('pinterest_access_token'));
        $this->assertSame('tripspoiler', Setting::get('pinterest_account'));

        $this->get(route('pinterest.index'))->assertOk()->assertSee('Travel Guides')->assertSee('@tripspoiler');

        $this->put(route('pinterest.settings'), ['board_id' => '55', 'daily' => 10, 'enabled' => '1'])->assertSessionHas('success');
        $this->assertTrue(Pinterest::enabled());
        $this->assertSame('55', Pinterest::boardId());
    }

    public function test_trial_access_error_pauses_sending_without_using_up_tries(): void
    {
        $this->connect();
        $this->travelTo(now()->setTime(21, 7));
        $blog = $this->blog('one');
        Http::fake(['api.pinterest.com/v5/pins' => Http::response(['code' => 29, 'message' => 'Apps with Trial access may not create Pins in production https://api.pinterest.com - use API Sandbox https://api-sandbox.pinterest.com instead.'], 403)]);

        $this->artisan('pinterest:send');

        $this->assertSame(0, PinterestPin::count());
        $this->assertFalse(Pinterest::enabled());
        $this->assertTrue(Pinterest::trialBlocked());
        $this->assertTrue($blog->is(Pinterest::queue()->first()));

        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)->get(route('pinterest.index'))->assertSee(__('Pinterest onayı bekleniyor: uygulama "Trial" erişimde'));
        $this->post(route('pinterest.send', $blog))->assertSessionHas('error');
        $this->assertSame(0, PinterestPin::count());

        // onay geldi: otomatik gönderim yeniden açılınca uyarı kalkar
        $this->put(route('pinterest.settings'), ['board_id' => '987', 'daily' => 10, 'enabled' => '1']);
        $this->assertFalse(Pinterest::trialBlocked());
    }

    public function test_disconnect_clears_tokens_and_stops_sending(): void
    {
        $this->connect();
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->from(route('pinterest.index'))->delete(route('pinterest.disconnect'))
            ->assertRedirect(route('pinterest.index'))->assertSessionHas('success');

        $this->assertFalse(Pinterest::connected());
        $this->assertFalse(Pinterest::enabled());
        $this->get(route('pinterest.index'))->assertOk()->assertSee(__('Pinterest\'e bağlan'));
    }

    public function test_editor_cannot_open_pinterest_settings(): void
    {
        $this->actingAs(User::factory()->create())->get(route('pinterest.index'))->assertRedirect();
    }

    private function activity(string $slug, \App\Models\City $city, array $extra = []): \App\Models\Activity
    {
        $activity = \App\Models\Activity::create(['city_id' => $city->id, 'slug' => $slug, 'type' => 'product', 'active' => true,
            'name' => ['en' => ucfirst($slug)], 'meta_description' => ['en' => 'About ' . $slug], ...$extra]);
        $activity->images()->create(['path' => 'activities/2026/11/' . $slug . '.webp', 'sort_order' => 0]);

        return $activity;
    }

    public function test_activities_go_to_pinterest_alternating_with_blogs_on_their_city_board(): void
    {
        $this->connect();
        Setting::put('pinterest_board_id', null);
        Setting::put('pinterest_daily', '4');
        $this->travelTo(now()->setTime(21, 7));
        $country = \App\Models\Country::create(['code' => 'IT', 'name' => 'Italy', 'slug' => 'italy', 'active' => true]);
        $rome = \App\Models\City::create(['country_id' => $country->id, 'name' => 'Rome', 'slug' => 'rome', 'active' => true]);
        $this->blog('blog-a', ['published_at' => now()->subDays(9)]);
        $this->blog('blog-b');
        $this->activity('colosseum', $rome, ['is_popular' => true]);
        $this->activity('vatican', $rome);
        $this->activity('hidden', $rome, ['active' => false]);
        $noImage = \App\Models\Activity::create(['city_id' => $rome->id, 'slug' => 'no-image', 'type' => 'product', 'active' => true, 'name' => ['en' => 'No image']]);

        Http::fake([
            'api.pinterest.com/v5/boards?*' => Http::response(['items' => [['id' => '500', 'name' => 'Rome Travel Guide']], 'bookmark' => null]),
            'api.pinterest.com/v5/boards' => Http::response(['id' => '600', 'name' => 'TripSpoiler Travel Guides']),
            'api.pinterest.com/v5/pins' => fn ($request) => Http::response(['id' => 'pin-' . $request['title']]),
        ]);

        $this->artisan('pinterest:send')->assertSuccessful();

        // bir blog, bir aktivite; popüler aktivite önce
        $this->assertSame(['blog:blog-a', 'activity:colosseum', 'blog:blog-b', 'activity:vatican'],
            PinterestPin::orderBy('id')->with(['blog', 'activity'])->get()->map(fn ($p) => $p->blog ? 'blog:' . $p->blog->slug : 'activity:' . $p->activity->slug)->all());
        Http::assertSent(fn ($r) => ($r['title'] ?? null) === 'Colosseum' && $r['board_id'] === '500' && $r['description'] === 'About colosseum'
            && $r['link'] === config('site.url') . '/en/activities/colosseum' && str_ends_with($r['media_source']['url'], 'activities/2026/11/colosseum.webp'));
        $this->assertSame(0, Pinterest::activityQueue()->count()); // gizli ve resimsiz sıraya girmez

        // elle: gönderilmiş aktivite tekrar gitmez, resimsiz gitmez
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)->post(route('pinterest.send-activity', \App\Models\Activity::where('slug', 'colosseum')->first()))->assertSessionHas('error');
        $this->actingAs($admin)->post(route('pinterest.send-activity', $noImage))->assertSessionHas('error');
        $this->assertSame(4, PinterestPin::sent()->count());
        $this->actingAs($admin)->get(route('pinterest.index'))->assertOk()->assertSee('Colosseum')->assertSee('Aktiviteleri de gönder');
    }

    private function attraction(string $slug, \App\Models\City $city, array $extra = []): \App\Models\Attraction
    {
        return \App\Models\Attraction::create(['city_id' => $city->id, 'slug' => $slug, 'active' => true, 'name' => ['en' => ucfirst($slug)],
            'summary' => ['en' => 'Summary ' . $slug], 'image_path' => 'attractions/2026/12/' . $slug . '.webp', ...$extra]);
    }

    public function test_attractions_share_the_daily_budget_with_blogs_first_and_go_only_once(): void
    {
        $this->connect();
        Setting::put('pinterest_board_id', null);
        Setting::put('pinterest_daily', '6');
        $this->travelTo(now()->setTime(21, 7)); // son saat: günlük hakkın hepsi
        $country = \App\Models\Country::create(['code' => 'IT', 'name' => 'Italy', 'slug' => 'italy', 'active' => true]);
        $rome = \App\Models\City::create(['country_id' => $country->id, 'name' => 'Rome', 'slug' => 'rome', 'active' => true]);
        $this->blog('blog-a', ['published_at' => now()->subDays(9)]);
        $this->blog('blog-b', ['published_at' => now()->subDays(5)]);
        $this->blog('blog-c');
        $this->attraction('pantheon', $rome, ['sort_order' => 1]);
        $this->attraction('forum', $rome, ['sort_order' => 2, 'meta_description' => ['en' => 'SEO forum']]);
        $this->attraction('hidden-place', $rome, ['active' => false]);
        $this->attraction('no-image-place', $rome, ['image_path' => null]);
        $this->activity('colosseum', $rome);
        $this->activity('vatican', $rome);

        Http::fake([
            'api.pinterest.com/v5/boards?*' => Http::response(['items' => [['id' => '500', 'name' => 'Rome Travel Guide']], 'bookmark' => null]),
            'api.pinterest.com/v5/boards' => Http::response(['id' => '600', 'name' => 'TripSpoiler Travel Guides']),
            'api.pinterest.com/v5/pins' => fn ($request) => Http::response(['id' => 'pin-' . $request['title']]),
        ]);

        $this->artisan('pinterest:send')->assertSuccessful();

        // günlük hak (6) aşılmaz; sıra blog, yer, blog, aktivite, blog, yer — bloglar hakkın yarısını alır
        $label = fn ($p) => $p->blog ? 'blog:' . $p->blog->slug : ($p->attraction ? 'attraction:' . $p->attraction->slug : 'activity:' . $p->activity->slug);
        $this->assertSame(['blog:blog-a', 'attraction:pantheon', 'blog:blog-b', 'activity:colosseum', 'blog:blog-c', 'attraction:forum'],
            PinterestPin::orderBy('id')->with(['blog', 'activity', 'attraction'])->get()->map($label)->all());

        // İngilizce ad, kendi metni (özet; SEO açıklaması varsa o), resmi, şehir panosu, sitedeki İngilizce sayfası
        Http::assertSent(fn ($r) => ($r['title'] ?? null) === 'Pantheon' && $r['board_id'] === '500' && $r['description'] === 'Summary pantheon'
            && $r['link'] === config('site.url') . '/en/attractions/pantheon' && str_ends_with($r['media_source']['url'], 'attractions/2026/12/pantheon.webp'));
        Http::assertSent(fn ($r) => ($r['title'] ?? null) === 'Forum' && $r['description'] === 'SEO forum');

        // gizli ve resimsiz yer sıraya girmez; giden yer tekrar gitmez
        $this->assertSame(0, Pinterest::attractionQueue()->count());
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)->post(route('pinterest.send-attraction', \App\Models\Attraction::where('slug', 'pantheon')->first()))->assertSessionHas('error');
        $this->actingAs($admin)->post(route('pinterest.send-attraction', \App\Models\Attraction::where('slug', 'no-image-place')->first()))->assertSessionHas('error');
        $this->assertSame(6, PinterestPin::sent()->count());

        // aynı gün yeniden çalışınca hak dolu: gönderim yok
        $this->artisan('pinterest:send');
        $this->assertSame(6, PinterestPin::sent()->count());

        // ertesi gün bloglar ve yerler bitti: kalan aktivite gider
        $this->travelTo(now()->addDay()->setTime(21, 7));
        $this->artisan('pinterest:send');
        $this->assertSame('activity:vatican', $label(PinterestPin::with(['blog', 'activity', 'attraction'])->latest('id')->first()));

        $this->actingAs($admin)->get(route('pinterest.index'))->assertOk()->assertSee('Pantheon')->assertSee('Yer sayfalarını da gönder');
    }

    public function test_attractions_can_be_turned_off(): void
    {
        $this->connect();
        $this->travelTo(now()->setTime(21, 7));
        $country = \App\Models\Country::create(['code' => 'IT', 'name' => 'Italy', 'slug' => 'italy', 'active' => true]);
        $rome = \App\Models\City::create(['country_id' => $country->id, 'name' => 'Rome', 'slug' => 'rome', 'active' => true]);
        $this->attraction('pantheon', $rome);
        Http::fake(['api.pinterest.com/v5/pins' => Http::response(['id' => 'p1'])]);

        $this->actingAs(User::factory()->admin()->create())->put(route('pinterest.settings'), ['daily' => 10, 'enabled' => 1, 'activities' => 1, 'attractions' => 0]);
        $this->artisan('pinterest:send');

        $this->assertSame(0, PinterestPin::count());
    }

    public function test_activities_can_be_turned_off(): void
    {
        $this->connect();
        $this->travelTo(now()->setTime(21, 7));
        $country = \App\Models\Country::create(['code' => 'IT', 'name' => 'Italy', 'slug' => 'italy', 'active' => true]);
        $rome = \App\Models\City::create(['country_id' => $country->id, 'name' => 'Rome', 'slug' => 'rome', 'active' => true]);
        $this->activity('colosseum', $rome);
        $this->blog('blog-a');
        Http::fake(['api.pinterest.com/v5/pins' => Http::response(['id' => 'p1'])]);

        $this->actingAs(User::factory()->admin()->create())->put(route('pinterest.settings'), ['daily' => 10, 'enabled' => 1, 'activities' => 0]);
        $this->artisan('pinterest:send');

        $this->assertSame(1, PinterestPin::count());
        $this->assertNull(PinterestPin::first()->activity_id);
    }

    // ---- Birden çok pin (2026-12-25): her pin yeni resim + yeni açı, 14 gün aralık, önce yeniler ----

    private function faq(Blog|\App\Models\Activity|\App\Models\Attraction $item, string $q, string $a): void
    {
        $item->faqs()->create(['question' => ['en' => $q], 'answer' => ['en' => $a], 'active' => true]);
    }

    /** @return list<array{item: string, round: int, angle: string, image: string, title: string}> */
    private function pinsLog(): array
    {
        return PinterestPin::sent()->orderBy('id')->with(['blog', 'activity', 'attraction'])->get()->map(fn ($p) => [
            'item' => $p->blog?->slug ?? $p->activity?->slug ?? $p->attraction?->slug, 'round' => $p->round,
            'angle' => $p->angle, 'image' => $p->image_path, 'title' => $p->title(),
        ])->all();
    }

    private function fakePins(): void
    {
        $n = 0;
        Http::fake([
            // testler aylar ileri gider: erişim anahtarı yenilenir
            'api.pinterest.com/v5/oauth/token' => Http::response(['access_token' => 'acc', 'expires_in' => 2592000]),
            'api.pinterest.com/v5/boards?*' => Http::response(['items' => [], 'bookmark' => null]),
            'api.pinterest.com/v5/boards' => fn ($r) => Http::response(['id' => 'b-' . $r['name'], 'name' => $r['name']]),
            'api.pinterest.com/v5/pins' => function () use (&$n) {
                return Http::response(['id' => 'pin' . ++$n]);
            },
        ]);
    }

    public function test_items_get_more_pins_over_time_with_new_images_angles_and_spacing_new_items_first(): void
    {
        $this->connect();
        Setting::put('pinterest_daily', '3');
        $start = now()->setTime(21, 7);
        $this->travelTo($start);
        // A: 3 resim, 3+ açı (ana, SEO başlığı, SSS)
        $a = $this->blog('a', ['published_at' => now()->subDays(9), 'meta_title' => ['en' => 'A guide: what to know first'],
            'meta_description' => ['en' => 'Everything about A in one place: when to go, where to stay and what to skip.']]);
        $a->images()->create(['path' => 'blogs/2026/11/a-2.webp', 'sort_order' => 0]);
        $a->images()->create(['path' => 'blogs/2026/11/a-3.webp', 'sort_order' => 1]);
        $this->faq($a, 'Is A busy in summer?', 'Mornings are much quieter than afternoons in July and August.');
        // B: tek resim, 2 açı (ana + SSS)
        $b = $this->blog('b', ['published_at' => now()->subDays(5)]);
        $this->faq($b, 'How long do you need for B?', 'Plan at least half a day to see the old town without rushing.');
        // D: tek resim, tek açı: ikinci pin hiç gitmez
        $this->blog('d', ['published_at' => now()->subDays(4)]);
        $this->fakePins();

        // 1. gün: yeniler (3 hak, 3 yeni)
        $this->artisan('pinterest:send');
        $this->assertSame(['a', 'b', 'd'], array_column($this->pinsLog(), 'item'));
        $this->assertSame([1, 1, 1], array_column($this->pinsLog(), 'round'));
        $this->assertSame('main', $this->pinsLog()[0]['angle']);

        // 13 gün sonra: aralık dolmadı, yeni de yok: hiçbir şey gitmez
        $this->travelTo($start->copy()->addDays(13));
        $this->artisan('pinterest:send');
        $this->assertCount(3, $this->pinsLog());

        // 14. gün: önce yeni gelen C, sonra A'nın 2. pini (B tek resimli: 30 gün bekler, D'nin açısı yok)
        $this->travelTo($start->copy()->addDays(14));
        $this->blog('c', ['published_at' => now()->subDay(), 'content' => ['en' => '<p>Intro.</p><h2>Getting around C</h2><p>The tram is the easiest way to reach the harbour from the station.</p>']]);
        $this->artisan('pinterest:send');
        $log = $this->pinsLog();
        $this->assertSame(['c', 'a'], array_column(array_slice($log, 3), 'item'));
        $this->assertSame(2, $log[4]['round']);
        $this->assertSame('blogs/2026/11/a-2.webp', $log[4]['image']); // yeni resim
        $this->assertSame('seo', $log[4]['angle']);                    // yeni açı
        $this->assertSame('A guide: what to know first', $log[4]['title']);
        Http::assertSent(fn ($r) => ($r['title'] ?? null) === 'A guide: what to know first' && $r['link'] === config('site.url') . '/en/blog/a'
            && str_ends_with($r['media_source']['url'], 'blogs/2026/11/a-2.webp') && $r['description'] === 'Everything about A in one place: when to go, where to stay and what to skip.');

        // 30. gün: B'nin 2. pini (aynı tek resim, başka açı) önce (az pini olan önce), sonra A'nın 3. pini (3. resim)
        $this->travelTo($start->copy()->addDays(30));
        $this->artisan('pinterest:send');
        $log = $this->pinsLog();
        $this->assertSame(['b', 'a'], array_column(array_slice($log, 5), 'item'));
        $this->assertSame(['faq1', 'blogs/2026/11/b.webp', 'How long do you need for B?'], [$log[5]['angle'], $log[5]['image'], $log[5]['title']]);
        $this->assertSame(['faq1', 'blogs/2026/11/a-3.webp'], [$log[6]['angle'], $log[6]['image']]);

        // 90. gün: A 3 pinle doldu (varsayılan 3), B tek resimle 2'de durur, D tek açılı; sadece C'nin 2. pini gider
        $this->travelTo($start->copy()->addDays(90));
        $this->artisan('pinterest:send');
        $log = $this->pinsLog();
        $this->assertSame(['c'], array_column(array_slice($log, 7), 'item'));
        $this->assertSame('section1', $log[7]['angle']);
        $this->artisan('pinterest:send');
        $this->assertCount(8, $this->pinsLog());

        // aynı kayıtta aynı resim + aynı açı iki kez yok; çok resimli kayıtta resim tekrar etmez
        $byItem = collect($this->pinsLog())->groupBy('item');
        foreach ($byItem as $pins) {
            $this->assertSame($pins->count(), $pins->pluck('angle')->unique()->count());
            $this->assertSame($pins->count(), $pins->map(fn ($p) => $p['image'] . '|' . $p['angle'])->unique()->count());
        }
        $this->assertSame(3, $byItem['a']->pluck('image')->unique()->count());

        // elle de kural aynı: A hakkı dolu, D açısı yok → gitmez, kayıt tutulmaz
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)->post(route('pinterest.send', $a))->assertSessionHas('error');
        $this->post(route('pinterest.send', Blog::where('slug', 'd')->first()))->assertSessionHas('error');
        $this->assertSame(0, PinterestPin::failed()->count());
        $this->get(route('pinterest.index'))->assertOk()->assertSee('Blog · 2. pin')->assertSee(__('Tekrar pin sırası'));
    }

    public function test_spacing_is_enforced_for_manual_sends_and_the_blog_page_shows_the_next_date(): void
    {
        $this->connect();
        $blog = $this->blog('a', ['meta_title' => ['en' => 'A: the honest guide'], 'meta_description' => ['en' => 'A longer, honest description of the place written by us.']]);
        $blog->images()->create(['path' => 'blogs/2026/11/a-2.webp', 'sort_order' => 0]);
        $this->fakePins();
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->post(route('pinterest.send', $blog))->assertSessionHas('success');
        $this->travelTo(now()->addDays(10));
        $this->post(route('pinterest.send', $blog))->assertSessionHas('error');
        $this->get(route('blogs.edit', $blog))->assertSee(now()->addDays(4)->format('d.m.Y'))->assertDontSee(route('pinterest.send', $blog));
        $this->travelTo(now()->addDays(4)->addMinute());
        $this->get(route('blogs.edit', $blog))->assertSee(route('pinterest.send', $blog));
        $this->post(route('pinterest.send', $blog))->assertSessionHas('success');
        $this->assertSame([1, 2], PinterestPin::sent()->orderBy('id')->pluck('round')->all());
        Http::assertSentCount(2);
    }

    public function test_single_image_attraction_gets_a_second_pin_only_after_30_days_and_activities_use_gallery_images(): void
    {
        $this->connect();
        Setting::put('pinterest_daily', '5');
        Setting::put('pinterest_per_item', '5');
        $start = now()->setTime(21, 7);
        $this->travelTo($start);
        $country = \App\Models\Country::create(['code' => 'IT', 'name' => 'Italy', 'slug' => 'italy', 'active' => true]);
        $rome = \App\Models\City::create(['country_id' => $country->id, 'name' => 'Rome', 'slug' => 'rome', 'active' => true]);
        $this->attraction('pantheon', $rome, ['opening_hours' => ['en' => 'Daily 09:00–19:00 (last entry 18:45)'], 'getting_there' => ['en' => 'Walk ten minutes from Piazza Navona through the old streets.']]);
        $act = $this->activity('colosseum', $rome, ['highlights' => ['en' => "Skip the ticket line\nSee the arena floor\nWalk the Roman Forum"]]);
        $act->images()->create(['path' => 'activities/2026/11/colosseum-2.webp', 'sort_order' => 1]);
        $this->fakePins();

        $this->artisan('pinterest:send');
        $this->travelTo($start->copy()->addDays(14));
        $this->artisan('pinterest:send');
        // 14. gün: aktivitenin 2. pini (2. resim, öne çıkanlar); tek resimli yer daha beklemede
        $this->assertSame(['pantheon', 'colosseum', 'colosseum'], array_column($this->pinsLog(), 'item'));
        $this->assertSame(['highlights', 'activities/2026/11/colosseum-2.webp', 'Colosseum: highlights'],
            [$this->pinsLog()[2]['angle'], $this->pinsLog()[2]['image'], $this->pinsLog()[2]['title']]);
        Http::assertSent(fn ($r) => ($r['title'] ?? null) === 'Colosseum: highlights' && $r['description'] === '• Skip the ticket line • See the arena floor • Walk the Roman Forum');

        $this->travelTo($start->copy()->addDays(30));
        $this->artisan('pinterest:send');
        $log = $this->pinsLog();
        $this->assertSame(['pantheon', 2, 'visit', 'attractions/2026/12/pantheon.webp'], [$log[3]['item'], $log[3]['round'], $log[3]['angle'], $log[3]['image']]);
        $this->assertCount(4, $log); // aktivitenin 2 resmi bitti: 3. pin yok

        // 2 pinden sonra tek resimli yer, açısı olsa da (nasıl gidilir) bir daha gitmez
        $this->travelTo($start->copy()->addDays(120));
        $this->artisan('pinterest:send');
        $this->assertCount(4, $this->pinsLog());
    }

    public function test_one_pin_per_item_setting_keeps_the_old_rule(): void
    {
        $this->connect();
        $start = now()->setTime(21, 7);
        $this->travelTo($start);
        $blog = $this->blog('a', ['meta_title' => ['en' => 'A: the honest guide'], 'meta_description' => ['en' => 'A longer, honest description of the place written by us.']]);
        $blog->images()->create(['path' => 'blogs/2026/11/a-2.webp', 'sort_order' => 0]);
        $this->fakePins();
        $this->actingAs(User::factory()->admin()->create())->put(route('pinterest.settings'), ['board_id' => '987', 'daily' => 10, 'per_item' => 1, 'enabled' => 1])->assertSessionHas('success');
        $this->assertSame(1, Pinterest::perItem());

        $this->artisan('pinterest:send');
        $this->travelTo($start->copy()->addDays(60));
        $this->artisan('pinterest:send');
        $this->assertSame(1, PinterestPin::count());
    }

    public function test_no_image_never_pins(): void
    {
        $this->connect();
        $this->travelTo(now()->setTime(21, 7));
        $this->blog('no-cover', ['cover_path' => null]);
        $country = \App\Models\Country::create(['code' => 'IT', 'name' => 'Italy', 'slug' => 'italy', 'active' => true]);
        $rome = \App\Models\City::create(['country_id' => $country->id, 'name' => 'Rome', 'slug' => 'rome', 'active' => true]);
        $noImage = \App\Models\Activity::create(['city_id' => $rome->id, 'slug' => 'no-image', 'type' => 'product', 'active' => true, 'name' => ['en' => 'No image']]);
        $this->fakePins();

        $this->artisan('pinterest:send');
        $this->assertNotNull(Pinterest::blocker($noImage));
        $this->assertNull(app(Pinterest::class)->sendActivity($noImage, true)->pin_id);
        Http::assertNothingSent();
        $this->assertSame(0, PinterestPin::count());
    }

    public function test_daily_cap_has_a_safe_ceiling(): void
    {
        $this->connect();
        Setting::put('pinterest_daily', null);
        $this->assertSame(Pinterest::DAILY_DEFAULT, Pinterest::daily());
        Setting::put('pinterest_daily', '50'); // eski ayar (eski tavan 50)
        $this->assertSame(Pinterest::DAILY_MAX, Pinterest::daily());

        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)->put(route('pinterest.settings'), ['board_id' => '987', 'daily' => 40, 'enabled' => 1])->assertSessionHasErrors('daily');
        $this->put(route('pinterest.settings'), ['board_id' => '987', 'daily' => 25, 'per_item' => 6, 'enabled' => 1])->assertSessionHasErrors('per_item');
        $this->put(route('pinterest.settings'), ['board_id' => '987', 'daily' => 25, 'per_item' => 4, 'enabled' => 1])->assertSessionHas('success');
        $this->assertSame([25, 4], [Pinterest::daily(), Pinterest::perItem()]);
    }

    public function test_rate_limit_or_spam_warning_pauses_the_queue_and_backs_off_longer_each_time(): void
    {
        $this->connect();
        $this->travelTo(now()->setTime(21, 7));
        foreach (['a', 'b', 'c', 'd'] as $i => $slug) {
            $this->blog($slug, ['published_at' => now()->subDays(10 - $i)]);
        }
        $calls = 0;
        $mode = 'limit';
        Http::fake(['api.pinterest.com/v5/pins' => function () use (&$calls, &$mode) {
            return ++$calls === 1 ? Http::response(['id' => 'p1'])
                : ($mode === 'limit' ? Http::response(['code' => 8, 'message' => 'Rate limit exceeded'], 429) : ($mode === 'spam'
                    ? Http::response(['code' => 2959, 'message' => 'Your request was blocked because it looks like spam'], 403)
                    : Http::response(['id' => 'p' . $calls])));
        }]);

        $this->artisan('pinterest:send');
        // 1. pin gitti, 2.de 429: sıra 6 saat durur, hata kaydı tutulmaz (deneme hakkı harcanmaz), kalanlar denenmez
        $this->assertSame(1, PinterestPin::count());
        $this->assertSame(2, $calls);
        $this->assertEquals(now()->addHours(6)->timestamp, Pinterest::pausedUntil()->timestamp);
        $this->assertStringContainsString('Rate limit exceeded', Pinterest::pauseReason());
        $this->actingAs(User::factory()->admin()->create())->get(route('pinterest.index'))->assertSee('Rate limit exceeded')->assertSee(route('pinterest.resume'));

        // bekleme bitince devam: ertesi gün 09:07; bu kez spam uyarısı → 24 saatin iki katı (7 gün içinde 2. kez)
        $mode = 'spam';
        $this->travelTo(now()->addDay()->setTime(9, 7));
        $this->assertNull(Pinterest::pausedUntil());
        $this->artisan('pinterest:send');
        $this->assertEquals(now()->addHours(48)->timestamp, Pinterest::pausedUntil()->timestamp);
        $this->assertStringContainsString('spam', Pinterest::pauseReason());
        $this->assertSame(1, PinterestPin::count());

        // beklemedeyken hiçbir şey gitmez; panelden "Şimdi devam et" ile hemen sürer
        $mode = 'ok';
        $this->travelTo(now()->addHours(3));
        $before = $calls;
        $this->artisan('pinterest:send');
        $this->assertSame($before, $calls);
        $this->post(route('pinterest.resume'))->assertSessionHas('success');
        $this->artisan('pinterest:send');
        $this->assertGreaterThan(1, PinterestPin::sent()->count());
    }

    public function test_plan_and_panel_show_second_rounds_when_their_spacing_ends(): void
    {
        $this->connect();
        $this->travelTo(now()->setTime(8, 0));
        $blog = $this->blog('a', ['meta_title' => ['en' => 'A: the honest guide'], 'meta_description' => ['en' => 'A longer, honest description of the place written by us.']]);
        $blog->images()->create(['path' => 'blogs/2026/11/a-2.webp', 'sort_order' => 0]);
        $pin = PinterestPin::create(['blog_id' => $blog->id, 'pin_id' => 'old', 'board_id' => '987']); // eski satır: açı/resim boş
        $pin->forceFill(['created_at' => now()->subDays(10)->setTime(12, 0)])->save();

        $this->assertSame([], Pinterest::plan(now()->addDays(3)));
        $plan = Pinterest::plan(now()->addDays(4));
        $this->assertCount(1, $plan);
        $this->assertSame([2, '12:07'], [$plan[0]['round'], $plan[0]['at']->format('H:i')]);
        $this->assertTrue($blog->is($plan[0]['item']));
        // planda 2. pinden sonra 3. tur yok (2 resim)
        $this->assertSame([], Pinterest::plan(now()->addDays(18)));

        $creative = Pinterest::nextCreative($blog->fresh());
        $this->assertSame(['seo', 'blogs/2026/11/a-2.webp'], [$creative['angle'], $creative['image']]); // eski satır kapak + ana açı sayıldı

        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)->get(route('pinterest.index'))->assertOk()->assertSee(__('Tekrar pin sırası'))
            ->assertSee(__(':n. pin en erken :date', ['n' => 2, 'date' => now()->addDays(4)->format('d.m.Y')]));
        $this->get(route('pinterest.index', ['gun' => now()->addDays(4)->toDateString()]))->assertOk()->assertSee('2. pin (yeni resim ve başlık)');
    }

    public function test_second_rounds_also_go_to_the_country_board(): void
    {
        $this->connect();
        Setting::put('pinterest_board_id', null);
        Setting::put('pinterest_scope', 'boards:read,boards:write,pins:read,pins:write,user_accounts:read');
        $country = \App\Models\Country::create(['code' => 'IT', 'name' => 'Italy', 'slug' => 'italy', 'active' => true]);
        $rome = \App\Models\City::create(['country_id' => $country->id, 'name' => 'Rome', 'slug' => 'rome', 'active' => true]);
        $act = $this->activity('colosseum', $rome, ['highlights' => ['en' => "Skip the ticket line\nSee the arena floor"]]);
        $act->images()->create(['path' => 'activities/2026/11/colosseum-2.webp', 'sort_order' => 1]);
        $this->fakePins();
        $service = app(Pinterest::class);

        $service->sendActivity($act);
        $this->travelTo(now()->addDays(15));
        $service->sendActivity($act->fresh());

        $this->assertSame(['b-Rome Travel Guide', 'b-Italy Travel Guide'], PinterestPin::orderBy('id')->pluck('board_id')->all());
        $this->assertSame('Italy Travel Guide', Pinterest::boardMap()['country:' . $country->id]['name']);
    }
}
