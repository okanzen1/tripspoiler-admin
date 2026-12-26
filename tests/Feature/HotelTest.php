<?php

namespace Tests\Feature;

use App\Models\City;
use App\Models\Country;
use App\Models\Faq;
use App\Models\HotelChoice;
use App\Models\Page;
use App\Models\PageBanner;
use App\Models\Partner;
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

/** Oteller (sol menü); firmalar Otel etiketli partnerler */
class HotelTest extends TestCase
{
    use RefreshDatabase;

    private const URL = 'https://x.test/{city}?t={campaign}';

    public function test_editor_sees_hotels_but_not_partners(): void
    {
        $this->actingAs(User::factory()->create());
        $this->get(route('hotels.index'))->assertOk()->assertDontSee(route('partners.index'))->assertDontSee(route('hotels.toggle'));
        $this->patchJson(route('hotels.toggle'))->assertForbidden();
    }

    public function test_hotels_open_with_a_hotel_partner(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $this->get('/yonetim/otel-firmalari')->assertRedirect(route('partners.index'));
        $this->get(route('management.index'))->assertOk()->assertDontSee('Otel firmaları');
        $spezia = $this->city('La Spezia', 'la-spezia');

        $partner = $this->partner(['types' => ['activity']]);
        $this->patchJson(route('hotels.toggle'))->assertStatus(422); // otel etiketi yok
        $partner->update(['types' => ['hotel'], 'hotel_url' => null]);
        $this->patchJson(route('hotels.toggle'))->assertStatus(422); // adresi yok
        $this->get(route('hotels.index'))->assertOk()->assertSee('Otel etiketi ve anahtar ekle');
        $partner->update(['types' => ['activity', 'hotel'], 'hotel_url' => self::URL]);
        $this->get(route('hotels.index'))->assertOk()->assertSee('La Spezia');
        $this->get(route('hotels.show', $spezia))->assertOk()->assertSee('https://x.test/La%20Spezia?t=la_spezia_en');
        $this->patchJson(route('hotels.toggle'))->assertOk()->assertJson(['active' => true]);

        $partner->update(['active' => false]);
        $this->get(route('hotels.index'))->assertDontSee('x.test');
        $this->assertCount(0, HotelFirms::active());
    }

    private function partner(array $data = [], ?string $key = null): Partner
    {
        return tap(new Partner($data + ['name' => 'X Firma', 'slug' => 'x', 'types' => ['hotel'], 'hotel_url' => self::URL, 'active' => true]), function (Partner $partner) use ($key) {
            $partner->hotel_key = $key === null ? null : Crypt::encryptString($key);
            $partner->save();
        });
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
        $this->partner(['name' => 'Stay22', 'slug' => 'stay22', 'hotel_url' => HotelFirms::STAY22_URL], 'gizli-anahtar');
        Http::preventStrayRequests();
        Http::fake(['*hotelids=*' => Http::response(['results' => $chosen]), '*type=hotel*' => Http::response(['results' => $hotels]), '*type=rental*' => Http::response([], 500)]);
    }

    private static function row(string $id, string $name): array
    {
        return ['id' => $id, 'name' => $name, 'type' => 'Hotel', 'suppliers' => ['booking' => ['link' => 'https://www.stay22.com/git/' . $id, 'media' => ['thumbnail' => 'https://foto.test/' . $id . '.jpg'], 'rating' => ['value' => 8.7, 'count' => 4321]]]];
    }

    public function test_city_page_without_a_list_shows_one_sentence_and_both_buttons(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $city = $this->city();
        Setting::put('travel_hotel_active', '1');
        Http::preventStrayRequests();
        $this->get(route('hotels.show', $city))->assertOk()->assertSee('otel sitelerinin kartlarından açar')->assertDontSee('anahtarı gerekiyor');
        Http::assertNothingSent();

        $this->partner(['name' => 'Stay22', 'slug' => 'stay22', 'hotel_url' => HotelFirms::STAY22_URL], 'gizli-anahtar');
        Http::fake(['*' => Http::response([], 500)]);
        HotelChoice::create(['city_id' => $city->id, 'hotel_id' => 'eski-1', 'hidden' => true]);
        $html = $this->get(route('hotels.show', $city))->assertOk()->assertSee('Istanbul, Turkey')->assertSee('otel sitelerinin kartlarından açar')->assertDontSee('cevap gelmedi')->assertDontSee('anahtarı gerekiyor')->assertDontSee('gizli-anahtar')->assertDontSee('eski-1')->getContent();
        $this->assertSame([1, 1], [substr_count($html, 'Bağlantıyı dene: Stay22'), substr_count($html, 'Sayfayı aç ↗')]);
    }

    public function test_hotels_are_hidden_and_moved_to_the_front(): void
    {
        $this->actingAs(User::factory()->create(['id' => 2])); // editör de yapabilir
        $city = $this->city();
        $this->stay22([self::row('a1', 'Birinci Otel'), self::row('b2', 'İkinci Otel')], [self::row('c3', 'Listede Olmayan')]);

        $this->get(route('hotels.show', $city))->assertOk()->assertSeeInOrder(['Birinci Otel', 'İkinci Otel'])->assertSee('8,7')->assertSee('4.321')->assertSee('Bağlantıyı dene: Stay22')->assertDontSee('otel sitelerinin kartlarından açar')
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
        $choice = HotelChoice::whereNotIn('hotel_id', array_map(fn ($code) => 'kart-' . $code, array_keys(HotelFirms::CARDS)))->firstOrFail();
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

    public function test_list_is_searched_and_paged(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $this->partner(['hotel_url' => HotelFirms::STAY22_URL]);
        $this->city('London', 'london');
        $rome = $this->city('Rome', 'rome');
        foreach (range(1, 20) as $i) {
            $this->city("Town $i", "town-$i");
        }
        $names = fn (array $query) => collect($this->get(route('hotels.index', $query))->assertOk()->viewData('cities')->items())->pluck('name')->values()->all();
        $this->assertCount(10, $names([]));
        $this->assertSame(['London', 'Rome', 'Town 1'], array_slice($names([]), 0, 3)); // alfabetik
        $this->assertCount(2, $names(['page' => 3]));
        $this->assertSame(['London'], $names(['search' => 'LONDRA']));
        $this->assertSame(['London'], $names(['search' => 'lond']));
        $this->get(route('hotels.index', ['search' => 'yokböyleyer']))->assertOk()->assertSee('Şehir bulunamadı');
        $this->assertSame([], $names(['country' => 99999]));
        $this->assertSame(['Rome'], $names(['city' => $rome->id]));
        $this->assertSame([], $names(['country' => 99999, 'city' => $rome->id]));
        app()->terminate(); // istek dışındaki kayıtlar da yazılsın (sonraki teste taşmasın)
    }

    public function test_cities_have_no_card_images_of_their_own(): void
    {
        $this->actingAs(User::factory()->admin()->create(['id' => 1]));
        $city = $this->city();
        $this->partner(['hotel_url' => HotelFirms::STAY22_URL]);
        HotelChoice::create(['city_id' => $city->id, 'hotel_id' => 'kart-booking', 'image' => 'hotels/eski.webp']); // eski satır: kullanılmaz

        $this->get(route('hotels.index'))->assertOk()->assertSee(route('hotels.show', $city))->assertDontSee('hotel-count-', false)->assertDontSee('Resmi eksik');
        $this->get(route('hotels.show', $city))->assertOk()->assertSee('Istanbul, Turkey')->assertDontSee('Kart resimleri')->assertDontSee('hotels/eski', false)->assertDontSee('data-ai-quick', false);
        $this->assertSame(1, HotelChoice::count()); // şehir sayfası kart satırı açmaz
        Cache::flush();
        $this->assertSame(6, MissingImages::hotelCards()); // yalnızca genel resimler sayılır

        $key = ['city' => $city, 'otel' => 'kart-booking'];
        $this->postJson(route('hotels.photo', $key))->assertStatus(422);
        $this->deleteJson(route('hotels.photo.destroy', $key))->assertStatus(422);
        $this->assertSame('hotels/eski.webp', HotelChoice::firstOrFail()->image);
        app()->terminate(); // istek dışındaki kayıtlar da yazılsın (sonraki teste taşmasın)
    }

    public function test_general_images_are_used_for_every_city(): void
    {
        Storage::fake('media');
        $owner = User::factory()->admin()->create(['id' => 1]);
        $city = $this->city();
        $this->partner(['hotel_url' => HotelFirms::STAY22_URL]);
        $key = ['otel' => 'kart-booking'];
        $this->actingAs(User::factory()->create())->get(route('hotels.index'))->assertOk()->assertDontSee('Genel otel resimleri');
        $this->get(route('hotels.general'))->assertNotFound();
        $this->postJson(route('hotels.general-photo', $key))->assertForbidden();
        $this->actingAs($owner)->get(route('hotels.index'))->assertOk()->assertSee('Genel otel resimleri')->assertSee(route('hotels.general'));
        $this->get(route('hotels.general'))->assertOk()->assertSee('Vrbo')->assertSee('1600 × 900 piksel')->assertSee('data-ai-quick', false)->assertSee(route('quick-cover.store', ['hotel', HotelChoice::where('hotel_id', 'kart-vrbo')->value('id')]))->assertSee(route('hotels.general-photo', $key));
        $this->postJson(route('hotels.general-photo', ['otel' => 'a1']))->assertStatus(422);
        $html = $this->postJson(route('hotels.general-photo', $key))->assertOk()->json('html');
        $this->postJson(route('hotels.general-photo', $key))->assertOk();
        $this->get(route('hotels.general'))->assertOk();
        $this->assertSame(6, HotelChoice::count()); // her kart bir kez açılır
        $choice = HotelChoice::where('hotel_id', 'kart-booking')->firstOrFail();
        $this->assertNull($choice->city_id);
        Setting::put('page_cache_version', 'eski');
        $this->assertStringContainsString('Hotel: a bright hotel room', $html);
        $this->assertStringNotContainsString('never a hotel', $html);
        $this->postJson(\App\Support\QuickCover::autoUrl('hotel', $choice->id), ['image' => UploadedFile::fake()->image('x.jpg', 1600, 900), 'title' => $choice->aiTitle()])->assertOk();
        $this->assertNotSame('eski', Setting::get('page_cache_version')); // kart hazır sayfanın içinde: site hemen yenilenir
        $file = basename($choice->refresh()->image, '.webp') . '-sm.webp';
        $this->get(route('image-center.index'))->assertOk();
        $this->get(route('hotels.index'))->assertSee('5 resim eksik');
        $this->assertSame(5, MissingImages::hotelCards());
        $this->get(route('hotels.general'))->assertSee($file, false);
        $this->get(route('hotels.show', $city))->assertOk()->assertDontSee($file, false)->assertDontSee('Resim eksik');
        $this->artisan('media:prune')->assertSuccessful();
        Storage::disk('media')->assertExists($choice->image);
        $this->deleteJson(route('hotels.general-photo.destroy', $key))->assertOk();
        $this->assertNull($choice->refresh()->image);
        app()->terminate();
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
        $choice = HotelChoice::whereNotIn('hotel_id', array_map(fn ($code) => 'kart-' . $code, array_keys(HotelFirms::CARDS)))->firstOrFail();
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
        $this->partner();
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
        // Oteller yalnızca otel tıklamasını sayar (aynı firmanın diğer türleri değil); firmanın adı partnerden
        $this->assertSame(1, (int) $this->get(route('hotels.index'))->viewData('clicks')[$city->id]);
        $this->assertSame('X Firma', (new \App\Services\Analytics(7))->partners()->first()->label);
    }

    public function test_hotel_clicks_are_split_by_site_and_city(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $this->partner(['name' => 'Stay22', 'slug' => 'stay22', 'hotel_url' => HotelFirms::STAY22_URL]);
        $rome = $this->city('Rome', 'rome');
        $spezia = $this->city('La Spezia', 'la-spezia');
        $go = fn (string $path, ?City $city, array $extra = []) => \App\Models\AffiliateClick::create($extra + ['visitor_id' => 'v' . uniqid(), 'session_id' => 's', 'partner' => 'stay22', 'type' => 'hotel',
            'path' => '/en/hotels', 'target_url' => 'https://www.stay22.com' . $path, 'city_id' => $city?->id, 'created_at' => now()]);
        $go('/allez/booking?aid=x&address=Rome,%20Italy&campaign=rome_en', $rome);
        $go('/allez/booking?aid=x&address=Rome,%20Italy&campaign=rome_tr', $rome);
        $go('/allez/airbnb?aid=x&address=La%20Spezia,%20Italy&campaign=la_spezia_en', $spezia);
        $go('/allez/roam?aid=x&address=Rome,%20Italy&campaign=rome_en', $rome); // siteyi Stay22 seçer
        // partnerin kendi ana sayfası otel tıklaması değil
        foreach (['', '/', '?utm=x', '/?utm=x', '/#a'] as $home) {
            $go($home, null);
        }
        // robotun tıklaması sayılmaz
        \App\Models\Visit::create(['visitor_id' => 'robot', 'session_id' => 'r', 'path' => '/en/hotels', 'bot_reason' => 'x', 'created_at' => now()]);
        $go('/allez/vrbo?campaign=rome_en', $rome, ['visitor_id' => 'robot']);

        $analytics = new \App\Services\Analytics(7);
        $this->assertSame(['activity' => 0, 'hotel' => 4, 'other' => 5], $analytics->clickTypes());
        $this->assertSame(['Booking.com' => 2, 'Airbnb' => 1, 'Stay22 (site seçilmemiş)' => 1], $analytics->hotelClicks()['sites']->pluck('total', 'label')->all());
        $this->assertSame(['Rome' => 3, 'La Spezia' => 1], $analytics->hotelClicks()['cities']->pluck('total', 'label')->all());

        \App\Models\Visit::create(['visitor_id' => 'a', 'session_id' => 's', 'path' => '/en/hotels', 'interacted' => 1, 'duration' => 60, 'created_at' => now()]);
        $this->get(route('analytics.index'))->assertOk()->assertSeeInOrder(['Trafik kaynakları', 'Otel tıklamaları: siteler', 'Booking.com', 'Airbnb', 'Otel tıklamaları: şehirler', 'Rome', 'La Spezia']);
        $this->get(route('reports.daily', ['tarih' => now()->toDateString()]))->assertOk()->assertSee('Otelde en çok: Rome (3) · Booking.com (2)');
        $this->get(route('reports.daily'))->assertOk()->assertDontSee('Otelde en çok');
        $this->assertSame(3, (int) $this->get(route('hotels.index'))->viewData('clicks')[$rome->id]);
    }

    public function test_booking_site_is_read_from_the_address(): void
    {
        foreach ([
            'https://www.stay22.com/allez/hotelscom?aid=x' => 'Hotels.com',
            'https://www.stay22.com/allez/roam?aid=x&address=Rome' => null,
            'https://www.stay22.com/allez/x?link=https%3A%2F%2Fwww.booking.com%2Fhotel%2Fit%2Fa.html' => 'Booking.com',
            'https://www.hotels.com/ho1' => 'Hotels.com',
            'https://besthotels.com/x' => null,
            'https://www.stay22.com' => null,
        ] as $url => $site) {
            $this->assertSame($site, HotelFirms::site($url), $url);
        }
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
}
