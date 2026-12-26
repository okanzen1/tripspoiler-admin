<?php

namespace Tests\Feature;

use App\Models\AffiliateClick;
use App\Models\Partner;
use App\Models\User;
use App\Services\Analytics;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PartnerTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('media');
        $this->admin = User::factory()->admin()->create();
    }

    private function click(string $partner): void
    {
        AffiliateClick::create([
            'visitor_id' => 'v', 'session_id' => 's', 'partner' => $partner,
            'path' => '/x', 'target_url' => 'https://example.com', 'created_at' => now(),
        ]);
    }

    public function test_partners_can_be_reordered_and_new_ones_go_last(): void
    {
        $a = Partner::create(['name' => 'Alpha', 'slug' => 'alpha', 'sort_order' => 1]);
        $b = Partner::create(['name' => 'Beta', 'slug' => 'beta', 'sort_order' => 2]);
        $c = Partner::create(['name' => 'Gamma', 'slug' => 'gamma', 'sort_order' => 3]);

        $this->actingAs($this->admin)->patchJson(route('partners.reorder'), ['key' => 'partners', 'order' => [$c->id, $a->id, $b->id]])->assertOk();
        $this->assertSame([$c->id, $a->id, $b->id], Partner::orderBy('sort_order')->pluck('id')->all());
        $this->get(route('partners.index'))->assertSeeInOrder(['Gamma', 'Alpha', 'Beta']);

        $this->post(route('partners.store'), ['types' => ['activity'], 'name' => 'Delta']);
        $this->assertSame('delta', Partner::orderByDesc('sort_order')->value('slug'));

        $editor = User::factory()->create();
        $this->actingAs($editor)->patchJson(route('partners.reorder'), ['order' => [$a->id]])->assertForbidden();
    }

    public function test_svg_logo_is_accepted_even_when_server_sees_xml(): void
    {
        $svg = '<?xml version="1.0" encoding="UTF-8"?><svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 10 10"><defs><style>.a{fill:#000}</style></defs><rect class="a" width="10" height="10"/></svg>';
        $file = UploadedFile::fake()->createWithContent('logo.svg', $svg)->mimeType('text/xml');

        $this->actingAs($this->admin)->post(route('partners.store'), ['types' => ['activity'], 'name' => 'Mega', 'logo' => $file])->assertSessionHasNoErrors();

        $partner = Partner::where('slug', 'mega')->firstOrFail();
        $this->assertStringEndsWith('.svg', $partner->logo_path);
        Storage::disk('media')->assertExists($partner->logo_path);
    }

    public function test_svg_logo_with_script_is_rejected(): void
    {
        $file = UploadedFile::fake()->createWithContent('logo.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>');

        $this->actingAs($this->admin)->post(route('partners.store'), ['types' => ['activity'], 'name' => 'Bad', 'logo' => $file])->assertSessionHasErrors('logo');
        $this->assertNull(Partner::where('slug', 'bad')->first());
    }

    public function test_editor_cannot_manage_partners(): void
    {
        $editor = User::factory()->create();

        $this->actingAs($editor)->get(route('partners.index'))->assertRedirect(route("analytics.index"));
        $this->actingAs($editor)->post(route('partners.store'), ['types' => ['activity'], 'name' => 'X'])->assertForbidden();
    }

    public function test_admin_can_create_partner_with_logo_and_auto_code(): void
    {
        $this->actingAs($this->admin)->post(route('partners.store'), [
            'types' => ['activity'],
            'name' => 'Get Your Guide',
            'website' => 'https://www.getyourguide.com',
            'logo' => UploadedFile::fake()->image('logo.png', 1200, 600),
            'active' => '1',
        ])->assertRedirect(route('partners.index'));

        $partner = Partner::first();
        $this->assertSame('getyourguide', $partner->slug);
        $this->assertTrue($partner->active);

        // Logo WebP'ye çevrilip 400 px sınırına küçültülür
        Storage::disk('media')->assertExists($partner->logo_path);
        $this->assertStringEndsWith('.webp', $partner->logo_path);
        [$width, $height] = getimagesizefromstring(Storage::disk('media')->get($partner->logo_path));
        $this->assertSame([400, 200], [$width, $height]);
    }

    public function test_create_validates_input(): void
    {
        Partner::create(['name' => 'Viator', 'slug' => 'viator']);

        $this->actingAs($this->admin)->post(route('partners.store'), [
            'types' => ['activity'],
            'name' => 'Viator',
            'website' => 'viator.com',
            'logo' => UploadedFile::fake()->create('logo.pdf', 100, 'application/pdf'),
        ])->assertSessionHasErrors(['slug', 'website', 'logo']);
    }

    public function test_logo_can_be_replaced_and_removed(): void
    {
        $partner = Partner::create(['name' => 'Viator', 'slug' => 'viator']);
        $update = fn (array $extra) => $this->actingAs($this->admin)
            ->put(route('partners.update', $partner), ['types' => ['activity'], 'name' => 'Viator', 'active' => '1'] + $extra);

        $update(['logo' => UploadedFile::fake()->image('a.png')]);
        $first = $partner->fresh()->logo_path;
        Storage::disk('media')->assertExists($first);

        $update(['logo' => UploadedFile::fake()->image('b.png')]);
        $second = $partner->fresh()->logo_path;
        Storage::disk('media')->assertMissing($first); // eski dosya silinir
        Storage::disk('media')->assertExists($second);

        $update(['remove_logo' => '1']);
        $this->assertNull($partner->fresh()->logo_path);
        Storage::disk('media')->assertMissing($second);
    }

    public function test_code_cannot_change_after_creation(): void
    {
        $partner = Partner::create(['name' => 'Viator', 'slug' => 'viator']);

        $this->actingAs($this->admin)->put(route('partners.update', $partner), [
            'types' => ['activity'],
            'name' => 'Viator Partners', 'slug' => 'baska-kod', 'active' => '1',
        ])->assertRedirect(route('partners.index'));

        $partner->refresh();
        $this->assertSame('Viator Partners', $partner->name);
        $this->assertSame('viator', $partner->slug);
    }

    public function test_partner_with_clicks_cannot_be_deleted(): void
    {
        $used = Partner::create(['name' => 'Viator', 'slug' => 'viator']);
        $unused = Partner::create(['name' => 'Klook', 'slug' => 'klook']);
        $this->click('viator');

        $this->actingAs($this->admin)->delete(route('partners.destroy', $used))->assertSessionHas('error');
        $this->assertModelExists($used);

        $this->actingAs($this->admin)->delete(route('partners.destroy', $unused))->assertRedirect(route('partners.index'));
        $this->assertModelMissing($unused);
    }

    public function test_index_lists_partners_with_click_counts(): void
    {
        $partner = Partner::create(['name' => 'Tiqets', 'slug' => 'tiqets']);
        $this->click('tiqets');
        $this->click('tiqets');

        $this->actingAs($this->admin)->get(route('partners.index'))
            ->assertOk()->assertSee('Tiqets')->assertSee('Tıklama (30 gün)');

        $this->actingAs($this->admin)->patchJson(route('partners.toggle', $partner))->assertJson(['active' => true]);
    }

    public function test_analytics_uses_partner_names(): void
    {
        Partner::create(['name' => 'GetYourGuide', 'slug' => 'getyourguide']);
        $this->click('getyourguide');

        $this->assertSame('GetYourGuide', (new Analytics(7))->partners()->first()->label);
    }

    private const URL = 'https://x.test/{city}?t={campaign}';

    public function test_partner_can_sell_several_things_and_list_filters_by_tag(): void
    {
        $this->actingAs($this->admin);
        $this->get(route('partners.create'))->assertOk()->assertSee('Ne satıyor?')->assertSee('aid=tripspoiler');
        $this->post(route('partners.store'), ['name' => 'Hepsi', 'types' => ['car', 'hotel', 'activity'], 'hotel_url' => self::URL, 'car_url' => self::URL . '&car=1'])->assertSessionHasNoErrors();
        $this->post(route('partners.store'), ['name' => 'Sadece Tur', 'types' => ['activity'], 'hotel_url' => 'bozuk'])->assertSessionHasNoErrors(); // seçilmeyen türün adresi yok sayılır
        $all = Partner::where('slug', 'hepsi')->firstOrFail();
        $this->assertSame([['activity', 'hotel', 'car'], self::URL, self::URL . '&car=1'], [$all->types, $all->hotel_url, $all->car_url]);
        $this->assertNull(Partner::where('slug', 'sadecetur')->value('hotel_url'));

        $this->get(route('partners.index'))->assertSee('Hepsi')->assertSee('Sadece Tur');
        $this->get(route('partners.index', ['tur' => 'hotel']))->assertSee('Hepsi')->assertDontSee('Sadece Tur');

        // etiket kalkınca adres silinmez, sonra yine seçilebilir
        $this->put(route('partners.update', $all), ['name' => 'Hepsi', 'types' => ['activity']])->assertSessionHasNoErrors();
        $this->assertSame([['activity'], self::URL], [$all->refresh()->types, $all->hotel_url]);
        $this->get(route('partners.index', ['tur' => 'car']))->assertSee('Bu etikette partner yok');
    }

    public function test_tag_and_its_address_are_required(): void
    {
        $this->actingAs($this->admin);
        $this->post(route('partners.store'), ['name' => 'X'])->assertSessionHasErrors('types');
        $this->post(route('partners.store'), ['name' => 'X', 'types' => ['ucak']])->assertSessionHasErrors('types.0');
        $this->post(route('partners.store'), ['name' => 'X', 'types' => ['hotel', 'car']])->assertSessionHasErrors(['hotel_url', 'car_url']);
        foreach (['https://x.test/hotels', 'http://x.test/{city}', 'javascript:{city}'] as $url) {
            $this->post(route('partners.store'), ['name' => 'X', 'types' => ['hotel'], 'hotel_url' => $url, 'hotel_key' => 'gizli-9'])->assertSessionHasErrors('hotel_url');
            $this->assertArrayNotHasKey('hotel_key', session()->getOldInput()); // anahtar oturumda da saklanmaz
        }
        $this->assertSame(0, Partner::count());
    }

    public function test_hotel_key_is_encrypted_never_shown_or_logged(): void
    {
        $this->actingAs($this->admin);
        $form = ['name' => 'Stay22', 'types' => ['hotel'], 'hotel_url' => self::URL, 'active' => '1'];
        $keys = [];
        $log = function () use (&$keys): array {
            $this->app->terminate();
            $keys[] = (string) Partner::first()->hotel_key;

            return \App\Models\ActivityLog::where('subject_type', 'partner')->latest('id')->first()->changes ?? [];
        };
        $this->post(route('partners.store'), $form + ['hotel_key' => ' gizli-1 ']);
        $log();
        $partner = Partner::firstOrFail();
        $this->assertSame('gizli-1', Crypt::decryptString($partner->hotel_key));
        $this->assertArrayNotHasKey('hotel_key', $partner->toArray());
        foreach ([route('partners.index'), route('partners.edit', $partner), route('hotels.index')] as $page) {
            $this->get($page)->assertOk()->assertDontSee('gizli-1')->assertDontSee($partner->hotel_key);
        }
        $this->put(route('partners.update', $partner), $form); // boş bırakınca kalır
        $this->assertSame($keys[0], $partner->refresh()->hotel_key);

        $this->put(route('partners.update', $partner), ['types' => ['hotel', 'activity'], 'hotel_key' => 'gizli-2'] + $form);
        $this->assertSame([null, 'anahtar değişti'], $log()['hotel_key']);
        $this->assertSame(['Otel', 'Aktivite, Otel'], \App\Models\ActivityLog::where('subject_type', 'partner')->latest('id')->first()->changes['types']);
        $this->put(route('partners.update', $partner), ['types' => ['hotel', 'activity'], 'remove_hotel_key' => '1'] + $form);
        $this->assertSame([null, 'anahtar silindi'], $log()['hotel_key']);
        $this->assertNull($partner->refresh()->hotel_key);

        $all = \App\Models\ActivityLog::all()->map(fn ($l) => json_encode($l->changes, JSON_UNESCAPED_SLASHES))->implode('');
        foreach (['gizli-', ...array_filter($keys)] as $secret) {
            $this->assertStringNotContainsString($secret, $all);
        }
        $this->get(route('activity-logs.index'))->assertOk()->assertSee('Otel listesi anahtarı')->assertDontSee($keys[0]);
        $this->assertStringNotContainsString('hotel_key', json_encode([\App\Mcp\Support\ContentTypes::fields('partner'), \App\Mcp\Support\ContentTypes::present('partner', $partner, true)]));
    }

    public function test_stay22_address_is_ready_when_empty(): void
    {
        $partner = Partner::create(['name' => 'Oteller', 'slug' => 'oteller', 'website' => 'https://www.stay22.com']);
        $this->actingAs($this->admin)->get(route('partners.edit', $partner))->assertOk()->assertSee('value="' . e(\App\Support\HotelFirms::STAY22_URL) . '"', false);
        $partner->update(['website' => 'https://notstay22.com']);
        $this->get(route('partners.edit', $partner))->assertDontSee('value="' . e(\App\Support\HotelFirms::STAY22_URL) . '"', false);
    }

    public function test_dashboard_button_opens_the_saved_address(): void
    {
        $url = 'https://affiliate.megapass.com/login';
        $this->actingAs($this->admin);
        $this->post(route('partners.store'), ['name' => 'Kazançlı', 'types' => ['activity'], 'dashboard_url' => 'javascript:alert(1)'])->assertSessionHasErrors('dashboard_url');
        $partner = Partner::create(['name' => 'Megapass', 'slug' => 'megapass']);
        $this->get(route('partners.index'))->assertOk()->assertDontSee('Kazanç paneli');

        $this->put(route('partners.update', $partner), ['name' => 'Megapass', 'types' => ['activity'], 'dashboard_url' => $url, 'active' => '1'])->assertSessionHasNoErrors();
        foreach ([route('partners.index'), route('partners.edit', $partner)] as $page) {
            $this->get($page)->assertOk()->assertSee('href="' . $url . '" target="_blank"', false);
        }
    }

    public function test_dashboard_migration_fills_only_empty_addresses(): void
    {
        $gyg = Partner::create(['name' => 'GetYourGuide', 'slug' => 'getyourguide']);
        $own = Partner::create(['name' => 'Stay22', 'slug' => 'stay22', 'dashboard_url' => 'https://example.com/benim']);
        $migration = require database_path('migrations/2026_12_26_030000_add_dashboard_url_to_partners.php');
        $migration->up();
        $migration->up();
        $this->assertSame('https://partner.getyourguide.com/en-us/dashboard/analytics/bookings', $gyg->refresh()->dashboard_url);
        $this->assertSame('https://example.com/benim', $own->refresh()->dashboard_url);
    }

    public function test_activity_forms_offer_only_activity_partners(): void
    {
        Partner::create(['name' => 'Tur Firması', 'slug' => 'tur', 'active' => true]);
        Partner::create(['name' => 'Karma Firma', 'slug' => 'karma', 'active' => true, 'types' => ['activity', 'hotel']]);
        Partner::create(['name' => 'Otelci Firma', 'slug' => 'otelci', 'active' => true, 'types' => ['hotel']]);
        $this->actingAs($this->admin);
        $country = \App\Models\Country::create(['code' => 'IT', 'name' => 'Italy', 'slug' => 'italy', 'active' => true]);
        \App\Models\City::create(['country_id' => $country->id, 'name' => 'Rome', 'slug' => 'rome', 'active' => true]);
        foreach (['activities.create', 'partner-links.create'] as $page) {
            $this->get(route($page))->assertOk()->assertSee('Tur Firması')->assertSee('Karma Firma')->assertDontSee('Otelci Firma');
        }
    }

    public function test_reorder_in_a_filtered_list_keeps_the_others_in_place(): void
    {
        [$a, $b, $c, $d] = array_map(fn ($name) => Partner::create(['name' => $name, 'slug' => $name, 'sort_order' => ord($name)])->id, ['a', 'b', 'c', 'd']);
        $this->actingAs($this->admin)->patchJson(route('partners.reorder'), ['order' => [$d, $b]])->assertOk();
        $this->assertSame([$a, $d, $c, $b], Partner::orderBy('sort_order')->pluck('id')->all());
    }

    public function test_migration_runs_twice_and_moves_old_hotel_firms(): void
    {
        $old = Partner::create(['name' => 'GYG', 'slug' => 'gyg']);
        \Illuminate\Support\Facades\DB::table('partners')->update(['types' => null]);
        $key = Crypt::encryptString('gizli');
        \App\Models\Setting::put('travel_hotel_firms', json_encode([['code' => 'stay-22', 'name' => 'Stay 22', 'url' => self::URL, 'key' => $key, 'active' => true], ['code' => 'gyg', 'name' => 'GYG', 'url' => self::URL, 'key' => null, 'active' => true]]));
        $migration = require database_path('migrations/2026_12_26_010000_add_types_to_partners.php');
        $migration->up();
        $migration->up();
        $this->assertSame(2, Partner::count());
        $this->assertSame(['activity', 'hotel'], $old->refresh()->types);
        $new = Partner::where('slug', 'stay22')->firstOrFail();
        $this->assertSame([['hotel'], self::URL, $key, true], [$new->types, $new->hotel_url, $new->hotel_key, $new->active]);
        $this->assertNull(\App\Models\Setting::get('travel_hotel_firms'));
    }
}
