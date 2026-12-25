<?php

namespace Tests\Feature;

use App\Models\City;
use App\Models\Country;
use App\Models\Faq;
use App\Models\HotelChoice;
use App\Models\Page;
use App\Models\PageBanner;
use App\Models\SectionText;
use App\Models\Setting;
use App\Models\User;
use App\Support\HotelFirms;
use App\Support\MissingImages;
use App\Support\PageSections;
use App\Support\Stays;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Oteller (sol menü) ve Yönetim › Otel firmaları */
class HotelTest extends TestCase
{
    use RefreshDatabase;

    private const URL = 'https://x.test/{city}?t={campaign}';

    public function test_editor_sees_hotels_but_not_firms(): void
    {
        $this->actingAs(User::factory()->create());
        $this->get(route('hotels.index'))->assertOk()->assertDontSee(route('hotel-firms.index'))->assertDontSee(route('hotels.toggle'));
        $this->get(route('hotel-firms.index'))->assertRedirect(route('analytics.index'));
        $this->post(route('hotel-firms.store'), ['name' => 'X', 'url' => self::URL])->assertForbidden();
        $this->patchJson(route('hotels.toggle'))->assertForbidden();
        $this->assertNull(Setting::get('travel_hotel_firms'));
    }

    public function test_firm_is_added_listed_per_city_and_opened(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $this->get(route('management.index'))->assertOk()->assertSee(route('hotel-firms.index'));
        $country = Country::create(['code' => 'IT', 'name' => 'Italy', 'slug' => 'italy', 'active' => true]);
        City::create(['country_id' => $country->id, 'name' => 'La Spezia', 'slug' => 'la-spezia', 'active' => true]);

        $this->patchJson(route('hotels.toggle'))->assertStatus(422); // firma yokken açılmaz
        $this->get(route('hotel-firms.create'))->assertOk()->assertSee('aid=tripspoiler');
        $this->post(route('hotel-firms.store'), ['name' => 'Stay 22', 'url' => self::URL])->assertRedirect(route('hotel-firms.index'));
        $this->post(route('hotel-firms.store'), ['name' => 'stay 22', 'url' => self::URL])->assertSessionHasErrors('name');
        $this->get(route('hotel-firms.index'))->assertOk()->assertSee('Stay 22');
        $this->get(route('hotels.index'))->assertOk()->assertSee('https://x.test/La%20Spezia?t=la_spezia_en');
        $this->patchJson(route('hotels.toggle'))->assertOk()->assertJson(['active' => true]);

        $this->patchJson(route('hotel-firms.toggle', 'stay-22'))->assertJson(['active' => false]);
        $this->get(route('hotels.index'))->assertDontSee('x.test');
        $this->delete(route('hotel-firms.destroy', 'stay-22'))->assertRedirect();
        $this->assertCount(0, HotelFirms::all());
        $this->get(route('hotel-firms.edit', 'stay-22'))->assertNotFound();
    }

    public function test_address_needs_https_and_city(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        foreach (['https://x.test/hotels', 'http://x.test/{city}', 'javascript:{city}'] as $url) {
            $this->post(route('hotel-firms.store'), ['name' => 'X', 'url' => $url])->assertSessionHasErrors('url');
        }
    }

    public function test_key_is_encrypted_and_never_shown(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $form = ['name' => 'X', 'url' => self::URL];
        $this->post(route('hotel-firms.store'), $form + ['api_key' => ' gizli-123 ']);
        $key = HotelFirms::find('x')['key'];
        $this->assertSame('gizli-123', Crypt::decryptString($key));
        foreach ([route('hotel-firms.index'), route('hotel-firms.edit', 'x'), route('hotels.index')] as $page) {
            $this->get($page)->assertOk()->assertDontSee('gizli-123')->assertDontSee($key);
        }
        $this->put(route('hotel-firms.update', 'x'), ['name' => 'Y'] + $form);
        $this->assertSame(['x', 'Y', $key], [HotelFirms::find('x')['code'], HotelFirms::find('x')['name'], HotelFirms::find('x')['key']]);
        $this->put(route('hotel-firms.update', 'x'), $form + ['remove_key' => '1']);
        $this->assertNull(HotelFirms::find('x')['key']);
    }

    private function city(string $name = 'Istanbul', string $slug = 'istanbul'): City
    {
        $country = Country::firstOrCreate(['code' => 'TR'], ['name' => 'Turkey', 'slug' => 'turkey', 'active' => true]);

        return City::create(['country_id' => $country->id, 'name' => $name, 'slug' => $slug, 'active' => true]);
    }

    public function test_hotels_page_is_editable_like_activities(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $city = $this->city();
        $page = Page::where('key', 'hotels')->firstOrFail(); // göç ekler
        // SEO boş gelir: sitede 12 dilde hazır yazı var, panel onu gösterir ve eksik saymaz
        $this->assertSame(['', ''], [(string) $page->meta_title, (string) $page->meta_description]);
        $ready = $page->readySeo();
        $this->assertTrue($page->isSeoComplete());
        $this->assertFalse(\App\Support\ContentTodo::items()->contains(fn ($i) => $i['type'] === 'page' && $i['id'] === $page->id));

        $this->get(route('hotels.index'))->assertOk();
        $this->get(route('pages.index'))->assertOk()->assertSee('/hotels')->assertSee('SEO varsayılan');
        $this->get(route('pages.edit', $page))->assertOk()->assertSee(config('site.url') . '/en/hotels')->assertSee('Hazır yazılar kullanılıyor')->assertSee($ready['title']);
        $this->get(route('pages.seo', $page))->assertOk()->assertSee('placeholder="' . $ready['title'] . '"', false)->assertSee($ready['city_title']);
        $this->get(route('pages.hero-text', $page))->assertOk()->assertSee('Hotels in :city')->assertSee("city[{$city->id}]", false)->assertSee("city_mobile[{$city->id}]", false);
        $this->get(route('pages.sections', $page))->assertOk()->assertSee('Otel listesi')->assertSee('Şehre özel');
        $this->assertSame(['main', 'popular', 'blog', 'faq', 'reviews'], array_slice(PageSections::config('hotels')['order'], 0, 5));

        $this->put(route('pages.hero-text.update', $page), ['title' => 'Stay in :city', 'focus' => 30, 'overlay' => 'soft', 'city_focus' => [$city->id => 70]])->assertRedirect();
        $this->assertSame('Stay in :city', SectionText::for('hero_hotels')->title);
        $this->assertSame(['30', 'soft'], [Setting::get('banner_hotels_focus'), Setting::get('banner_hotels_overlay')]);
        $this->assertSame(70, (int) PageBanner::where(['page_key' => 'hotels', 'city_id' => $city->id])->value('focus'));

        // sorular: genel ve şehre özel
        foreach (['page:hotels' => null, "page:hotels@{$city->id}" => $city->id] as $target => $cityId) {
            $this->post(route('faqs.store'), ['question' => 'Q ' . $target, 'answer' => 'A', 'target' => $target, 'target_kind' => 'city', 'active' => 1])->assertSessionHasNoErrors();
            $this->assertTrue(Faq::where('page_key', 'hotels')->where('city_id', $cityId)->exists());
        }
        $this->get(route('faqs.index', ['scope' => 'city']))->assertOk()->assertSee('Q page:hotels')->assertSee('Oteller · Istanbul');
        $this->get(route('faqs.create'))->assertOk()->assertSee('name="city_page" value="hotels"', false);
    }

    public function test_page_migration_keeps_saved_texts(): void
    {
        $page = Page::where('key', 'hotels')->firstOrFail();
        $page->setTranslation('meta_title', 'en', 'Benim başlığım')->save();
        (require database_path('migrations/2026_12_25_230000_add_hotels_page.php'))->up();
        $this->assertSame(1, Page::where('key', 'hotels')->count());
        $this->assertSame('Benim başlığım', $page->refresh()->meta_title);
    }

    public function test_activities_images_and_look_are_used_until_hotels_has_its_own(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $city = $this->city();
        $page = Page::where('key', 'hotels')->firstOrFail();
        PageBanner::create(['page_key' => 'activities', 'city_id' => $city->id, 'image' => 'hero/2026/12/akt.webp', 'focus' => 20]);
        Setting::put('banner_activities_overlay', 'strong');

        $this->assertArrayNotHasKey('hotels', MissingImages::cityBanners());
        $this->get(route('pages.hero-text', $page))->assertOk()->assertSee('hero/2026/12/akt-sm.webp', false)->assertViewHas('overlay', 'strong')->assertDontSee('Resim eksik');

        Cache::flush();
        PageBanner::create(['page_key' => 'hotels', 'city_id' => null, 'image' => 'hero/2026/12/otel.webp', 'focus' => 50]);
        $this->assertSame(1, MissingImages::cityBanners()['hotels']);
        $this->get(route('pages.hero-text', $page))->assertDontSee('akt-sm.webp')->assertSee('Resim eksik');
    }

    /** Stay22 açık, anahtar kayıtlı; cevap uydurma */
    private function stay22(array $hotels, array $chosen = []): void
    {
        HotelFirms::save(['code' => 'stay22', 'name' => 'Stay22', 'url' => HotelFirms::STAY22_URL, 'key' => Crypt::encryptString('gizli-anahtar'), 'active' => true]);
        Http::preventStrayRequests();
        Http::fake(['*hotelids=*' => Http::response(['results' => $chosen]), '*type=hotel*' => Http::response(['results' => $hotels]), '*type=rental*' => Http::response([], 500)]);
    }

    private static function row(string $id, string $name): array
    {
        return ['id' => $id, 'name' => $name, 'type' => 'Hotel', 'suppliers' => ['booking' => ['link' => 'https://www.stay22.com/git/' . $id, 'media' => ['thumbnail' => 'https://foto.test/' . $id . '.jpg'], 'rating' => ['value' => 8.7, 'count' => 4321]]]];
    }

    public function test_city_page_without_key_or_answer_shows_a_plain_message(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $city = $this->city();
        Http::preventStrayRequests();
        $this->get(route('hotels.show', $city))->assertOk()->assertSee('Stay22 anahtarı gerekiyor')->assertSee(route('hotel-firms.index'));
        Http::assertNothingSent();

        HotelFirms::save(['code' => 'stay22', 'name' => 'Stay22', 'url' => HotelFirms::STAY22_URL, 'key' => Crypt::encryptString('gizli-anahtar'), 'active' => true]);
        Http::fake(['*' => Http::response([], 500)]);
        HotelChoice::create(['city_id' => $city->id, 'hotel_id' => 'eski-1', 'hidden' => true]);
        $this->get(route('hotels.show', $city))->assertOk()->assertSee('cevap gelmedi')->assertDontSee('gizli-anahtar')->assertDontSee('eski-1');
    }

    public function test_hotels_are_hidden_and_moved_to_the_front(): void
    {
        $this->actingAs(User::factory()->create(['id' => 2])); // editör de yapabilir
        $city = $this->city();
        $this->stay22([self::row('a1', 'Birinci Otel'), self::row('b2', 'İkinci Otel')], [self::row('c3', 'Listede Olmayan')]);

        $this->get(route('hotels.show', $city))->assertOk()->assertSeeInOrder(['Birinci Otel', 'İkinci Otel'])->assertSee('8,7')->assertSee('4.321')
            ->assertSee('https://www.stay22.com/git/a1')->assertDontSee('gizli-anahtar')->assertDontSee('data-hotel-photo', false)
            ->assertHeader('Cache-Control', 'no-store, private');
        $this->assertSame(0, HotelChoice::count()); // seçim yapılmadan satır açılmaz
        Http::assertSent(fn ($request) => $request->hasHeader('X-API-KEY', 'gizli-anahtar') && str_contains($request->url(), 'address=Istanbul') && !str_contains($request->url(), 'gizli'));

        $this->patchJson(route('hotels.hide', ['city' => $city, 'otel' => 'a1']))->assertOk()->assertJson(['active' => false]);
        $this->patchJson(route('hotels.feature', ['city' => $city, 'otel' => 'b2']))->assertOk()->assertJson(['active' => true]);
        $this->assertTrue(HotelChoice::where('hotel_id', 'a1')->first()->hidden);
        $this->patchJson(route('hotels.hide', ['city' => $city, 'otel' => 'yok-9'])); // Stay22 artık göndermiyor
        $this->get(route('hotels.show', $city))->assertOk()->assertSeeInOrder(['İkinci Otel', 'Birinci Otel', 'şu an listede olmayan', 'yok-9']);
        Http::assertSent(fn ($request) => str_contains(urldecode($request->url()), 'hotelids=a1,b2,yok-9'));

        $this->patchJson(route('hotels.hide', ['city' => $city, 'otel' => 'yok-9']))->assertJson(['active' => true]);
        $this->get(route('hotels.show', $city))->assertDontSee('yok-9');
        $this->patchJson(route('hotels.hide', $city))->assertStatus(422);
        $this->assertSame(3, HotelChoice::count());
    }

    public function test_menu_refresh_does_not_ask_stay22(): void
    {
        $this->actingAs(User::factory()->create());
        $city = $this->city();
        $this->stay22([self::row('a1', 'Birinci Otel')]);
        $this->withHeader('X-Live-Refresh', '1')->get(route('hotels.show', $city))->assertOk();
        Http::assertNothingSent();
    }

    public function test_photo_is_replaced_and_removed(): void
    {
        Storage::fake('media');
        $owner = User::factory()->admin()->create(['id' => 1]); // resim üretimi 1 numaralı kullanıcıda
        $city = $this->city();
        $this->stay22([self::row('a1', 'Birinci Otel')]);

        $this->actingAs(User::factory()->create())->postJson(route('hotels.photo', ['city' => $city, 'otel' => 'a1']))->assertForbidden();
        $this->actingAs($owner)->get(route('hotels.show', $city))->assertSee('Fotoğrafı değiştir');
        $html = $this->postJson(route('hotels.photo', ['city' => $city, 'otel' => 'a1']))->assertOk()->json('html');
        $choice = HotelChoice::firstOrFail();
        $this->assertStringContainsString(route('quick-cover.store', ['hotel', $choice->id]), $html);
        $this->assertStringNotContainsString('Birinci Otel', $html);

        // elle yükleme ve betiğin imzalı adresi
        $this->postJson(route('quick-cover.store', ['hotel', $choice->id]), ['image' => UploadedFile::fake()->image('x.jpg', 1600, 900)])->assertOk();
        $first = $choice->refresh()->image;
        Storage::disk('media')->assertExists($first);
        $this->postJson(\App\Support\QuickCover::autoUrl('hotel', $choice->id), ['image' => UploadedFile::fake()->image('y.jpg', 1600, 900), 'title' => $choice->aiTitle()])->assertOk();
        $this->assertNotSame($first, $choice->refresh()->image);
        $this->get(route('hotels.show', $city))->assertSee(basename($choice->image, '.webp') . '-sm.webp', false)->assertSee('Kapak resmi var');
        $this->get(route('image-center.index'))->assertOk();
        $this->artisan('media:prune')->assertSuccessful();
        Storage::disk('media')->assertExists($choice->image);

        $this->deleteJson(route('hotels.photo.destroy', ['city' => $city, 'otel' => 'a1']))->assertOk();
        $this->assertNull($choice->refresh()->image);
    }

    public function test_prompt_shows_the_city_never_the_hotel(): void
    {
        $city = $this->city();
        $titles = collect(range(1, 40))->map(fn ($i) => (new HotelChoice(['hotel_id' => "otel-$i"]))->setRelation('city', $city->load('country'))->aiTitle());
        $this->assertTrue($titles->every(fn ($title) => str_starts_with($title, 'Istanbul, Turkey: ')));
        $this->assertGreaterThan(20, $titles->unique()->count());
        $this->assertSame($titles[0], (new HotelChoice(['hotel_id' => 'otel-1']))->setRelation('city', $city)->aiTitle());
        $this->assertDoesNotMatchRegularExpression('/hotel|room|lobby/i', $titles->implode(' '));
        $this->assertStringContainsString('Do NOT show a hotel', HotelChoice::AI_CONTEXT);
    }

    public function test_nothing_from_stay22_is_stored(): void
    {
        Storage::fake('media');
        Cache::flush();
        $owner = User::factory()->admin()->create(['id' => 1]); // resim üretimi 1 numaralı kullanıcıda
        $this->actingAs($owner);
        $city = $this->city();
        $this->stay22([self::row('a1', 'Gizemli Saray')], [self::row('a1', 'Gizemli Saray')]);
        $log = storage_path('logs/laravel.log');
        $before = is_file($log) ? filesize($log) : 0;

        $key = ['city' => $city, 'otel' => 'a1'];
        $this->get(route('hotels.show', $city))->assertSee('Gizemli Saray');
        $this->patchJson(route('hotels.hide', $key));
        $this->patchJson(route('hotels.feature', $key));
        $this->postJson(route('hotels.photo', $key));
        $choice = HotelChoice::firstOrFail();
        $this->postJson(\App\Support\QuickCover::autoUrl('hotel', $choice->id), ['image' => UploadedFile::fake()->image('y.jpg', 1600, 900), 'title' => $choice->aiTitle()])->assertOk();
        $this->get(route('hotels.show', $city))->assertOk();
        app()->terminate(); // işlem kaydı istek bitince yazılır

        $this->assertSame(['id', 'city_id', 'hotel_id', 'hidden', 'featured', 'image', 'created_at', 'updated_at'], Schema::getColumnListing('hotel_choices'));
        $this->assertGreaterThan(0, DB::table('activity_logs')->where('subject_type', 'hotel_choice')->count());
        $stored = '';
        foreach (Schema::getTables() as $table) {
            $stored .= json_encode(DB::table($table['name'])->get(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR);
        }
        $stored .= serialize((fn () => $this->storage ?? [])->call(Cache::getStore()));
        $stored .= is_file($log) ? (string) file_get_contents($log, offset: $before) : '';
        foreach (['Gizemli', 'foto.test', 'stay22.com/git', '4321', 'gizli-anahtar'] as $secret) {
            $this->assertStringNotContainsString($secret, $stored);
        }
    }

    private function click(?string $type, array $extra = []): void
    {
        \App\Models\AffiliateClick::create(['visitor_id' => 'v' . uniqid(), 'session_id' => 's', 'partner' => 'x', 'type' => $type, 'path' => '/en/hotels', 'target_url' => 'https://x.test', 'created_at' => now()] + $extra);
    }

    public function test_clicks_are_counted_by_type(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $city = $this->city();
        HotelFirms::save(['code' => 'x', 'name' => 'X Firma', 'url' => self::URL, 'key' => null, 'active' => true]);
        $this->click('activity');
        $this->click('activity');
        $this->click(null); // eski kayıt: tahmin edilmez
        $this->assertSame(['activity' => 2, 'hotel' => 0, 'other' => 1], (new \App\Services\Analytics(7))->clickTypes());
        $this->click('hotel', ['city_id' => $city->id]);
        $this->click('car');
        $this->assertSame(['activity' => 2, 'hotel' => 1, 'car' => 1, 'other' => 1], (new \App\Services\Analytics(7))->clickTypes());

        \App\Models\Visit::create(['visitor_id' => 'a', 'session_id' => 's', 'path' => '/en/hotels', 'page_type' => 'hotel', 'interacted' => 1, 'duration' => 60, 'created_at' => now()]);
        $this->get(route('analytics.index'))->assertOk()->assertSee('2 Aktivite · 1 Otel · 1 Araç kiralama · 1 Diğer')->assertSee('bg-indigo-100 text-indigo-700', false);
        $this->get(route('reports.daily', ['tarih' => now()->toDateString()]))->assertOk()->assertSee('2 Aktivite · 1 Otel · 1 Araç kiralama · 1 Diğer');
        // Oteller ve Otel firmaları yalnızca otel tıklamasını sayar (aynı firmanın diğer türleri değil)
        $this->assertSame(1, (int) $this->get(route('hotels.index'))->viewData('clicks')[$city->id]);
        $this->assertSame(1, (int) $this->get(route('hotel-firms.index'))->viewData('clicks')['x']);
    }

    public function test_click_type_migration_runs_twice_and_fills_only_certain_rows(): void
    {
        $this->click(null, ['activity_id' => 5]);
        $this->click(null);
        $this->click('hotel', ['activity_id' => 6]);
        $migration = require database_path('migrations/2026_12_26_000000_add_type_to_affiliate_clicks.php');
        $migration->up();
        $migration->up();
        $this->assertSame(['activity', null, 'hotel'], DB::table('affiliate_clicks')->orderBy('id')->pluck('type')->all());
    }

    public function test_home_section_is_listed_after_popular_and_toggles(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $this->get(route('site-settings.index'))->assertOk()->assertSeeInOrder(['data-card="popular"', 'data-card="hotels"', 'data-card="faq"'], false)->assertSee('Oteller kapalı, bölüm gizli');
        Setting::put('site_settings_order', 'steps,popular,blog');
        $this->get(route('site-settings.index'))->assertSee('data-initial-order="steps,popular,hotels,blog"', false);
        Setting::put('site_settings_order', 'hotels,steps,popular');
        $this->assertSame('hotels,steps,popular', \App\Support\SiteSections::cardOrder());
        $this->patchJson(route('site-settings.section', 'home_hotels'))->assertOk()->assertJson(['active' => false]);
        $this->assertSame('home_hotels', Setting::get('sections_disabled'));
    }

    public function test_activity_log_shows_firm_changes_but_never_the_key(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $form = ['name' => 'X', 'url' => self::URL];
        $log = function (): array {
            $this->app->terminate();

            // aynı istekteki teknik ayarlar (önbellek sürümü vb.) hariç
            return array_filter(\App\Models\ActivityLog::latest('id')->first()->changes, fn ($field) => str_starts_with($field, 'hotel_firm_'), ARRAY_FILTER_USE_KEY);
        };
        $keys = [];
        $remember = function () use (&$keys) { $keys[] = HotelFirms::find('x')['key']; };

        $this->post(route('hotel-firms.store'), $form + ['api_key' => 'gizli-1']);
        $remember();
        $this->assertEquals(['hotel_firm_name (X)' => [null, 'X'], 'hotel_firm_url (X)' => [null, self::URL], 'hotel_firm_active (X)' => [null, 'açık'], 'hotel_firm_key (X)' => [null, 'anahtar eklendi']], $log());
        $this->put(route('hotel-firms.update', 'x'), ['name' => 'Y', 'api_key' => 'gizli-2'] + $form);
        $remember();
        $this->assertEquals(['hotel_firm_name (Y)' => ['X', 'Y'], 'hotel_firm_key (Y)' => [null, 'anahtar değişti']], $log());
        $this->patchJson(route('hotel-firms.toggle', 'x'));
        $this->assertEquals(['hotel_firm_active (Y)' => ['açık', 'kapalı']], $log());
        $this->put(route('hotel-firms.update', 'x'), ['name' => 'Y', 'url' => self::URL, 'remove_key' => '1']);
        $this->assertEquals(['hotel_firm_key (Y)' => [null, 'anahtar silindi']], $log());
        $this->delete(route('hotel-firms.destroy', 'x'));
        $this->assertSame(['Y', null], $log()['hotel_firm_name (Y)']);

        $all = \App\Models\ActivityLog::all()->map(fn ($l) => json_encode($l->changes, JSON_UNESCAPED_SLASHES))->implode('');
        foreach (['gizli-', ...$keys] as $secret) {
            $this->assertStringNotContainsString($secret, $all);
        }
        $this->get(route('activity-logs.index'))->assertOk()->assertSee('Otel firmasının anahtarı (Y)')->assertSee('anahtar değişti')->assertDontSee($keys[0]);
    }
}
