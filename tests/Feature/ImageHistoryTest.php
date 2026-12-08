<?php

namespace Tests\Feature;

use App\Models\City;
use App\Models\Country;
use App\Models\ImageHistory;
use App\Models\Page;
use App\Models\PageBanner;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Banner resim geçmişi: değiştirilen / kaldırılan resim silinmez, "Bunu kullan" ile geri seçilir */
class ImageHistoryTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('media');
        $this->admin = User::factory()->admin()->create();
    }

    private function heroForm(array $extra = []): array
    {
        return $extra + ['hero_focus' => 50, 'hero_focus_mobile' => 50, 'hero_overlay' => 'medium', 'text' => ['title_1' => 'Explore']];
    }

    public function test_home_hero_keeps_old_images_and_switches_back(): void
    {
        $this->actingAs($this->admin);

        $this->put(route('site-settings.hero.update'), $this->heroForm(['hero_image' => UploadedFile::fake()->image('a.jpg', 1700, 900)]))->assertSessionHasNoErrors();
        $first = Setting::get('hero_image');
        $this->put(route('site-settings.hero.update'), $this->heroForm(['hero_image' => UploadedFile::fake()->image('b.jpg', 1700, 900)]))->assertSessionHasNoErrors();
        $second = Setting::get('hero_image');

        // eski resim ve kopyaları yerinde duruyor (çöp kutusuna gitmedi)
        $this->assertNotSame($first, $second);
        foreach ([$first, $second] as $path) {
            Storage::disk('media')->assertExists([$path, str_replace('.webp', '-sm.webp', $path), str_replace('.webp', '-md.webp', $path)]);
        }
        $this->assertSame([], Storage::disk('media')->allFiles('_trash'));

        // panelde "Önceki resimler" + "Bunu kullan"
        $old = ImageHistory::where('slot', 'hero')->where('path', $first)->firstOrFail();
        $this->get(route('site-settings.hero'))->assertOk()->assertSee(['Önceki resimler (1)', 'Bunu kullan', 'id="image-history-form"'], false)
            ->assertSee('name="id" value="' . $old->id . '"', false);

        // geri seç: eski resim kullanılır, yenisi de geçmişte kalır
        $this->from(route('site-settings.hero'))->post(route('image-history.apply'), ['id' => $old->id])
            ->assertRedirect(route('site-settings.hero'))->assertSessionHas('success');
        $this->assertSame($first, Setting::get('hero_image'));
        $this->assertSame($first, Setting::get('hero_image_xs'));
        Storage::disk('media')->assertExists([$second, str_replace('.webp', '-xs.webp', $first)]);
        $this->assertSame([$second], ImageHistory::previous('hero', $first)->pluck('path')->all());

        // gece temizliği geçmişteki resimlere dokunmaz
        $this->artisan('media:prune')->assertSuccessful();
        Storage::disk('media')->assertExists([$first, $second]);
    }

    public function test_removed_phone_image_is_kept(): void
    {
        $this->actingAs($this->admin);
        $this->put(route('site-settings.hero.update'), $this->heroForm(['hero_image_mobile' => UploadedFile::fake()->image('m.jpg', 800, 1200)]))->assertSessionHasNoErrors();
        $mobile = Setting::get('hero_image_mobile');

        $this->put(route('site-settings.hero.update'), $this->heroForm(['remove_hero_image_mobile' => 1]))->assertSessionHasNoErrors();

        $this->assertNull(Setting::get('hero_image_mobile'));
        Storage::disk('media')->assertExists($mobile);
        $item = ImageHistory::where('slot', 'hero_mobile')->firstOrFail();
        $this->post(route('image-history.apply'), ['id' => $item->id]);
        $this->assertSame($mobile, Setting::get('hero_image_mobile'));
    }

    public function test_page_and_city_banners_keep_old_images(): void
    {
        $this->actingAs($this->admin);
        $this->seed(\Database\Seeders\PageSeeder::class);
        $page = Page::where('key', 'about')->firstOrFail();
        $italy = Country::create(['code' => 'IT', 'name' => 'Italy', 'slug' => 'italy', 'active' => true]);
        $rome = City::create(['country_id' => $italy->id, 'name' => 'Rome', 'slug' => 'rome', 'active' => true]);
        $form = ['focus' => 50, 'overlay' => 'medium'];

        // genel resim iki kez değişti
        $this->put(route('pages.hero-text.update', $page), $form + ['general' => UploadedFile::fake()->image('a.jpg', 1700, 900)])->assertSessionHasNoErrors();
        $first = PageBanner::where('page_key', 'about')->whereNull('city_id')->value('image');
        $this->put(route('pages.hero-text.update', $page), $form + ['general' => UploadedFile::fake()->image('b.jpg', 1700, 900)])->assertSessionHasNoErrors();
        $second = PageBanner::where('page_key', 'about')->whereNull('city_id')->value('image');
        Storage::disk('media')->assertExists([$first, $second]);

        // şehre özel resim yüklendi, sonra kaldırıldı: dosya duruyor
        $this->put(route('pages.hero-text.update', $page), $form + ['city' => [$rome->id => UploadedFile::fake()->image('c.jpg', 1700, 900)]])->assertSessionHasNoErrors();
        $city = PageBanner::where('page_key', 'about')->where('city_id', $rome->id)->value('image');
        $this->put(route('pages.hero-text.update', $page), $form + ['remove' => ['city' => [$rome->id => 1]]])->assertSessionHasNoErrors();
        $this->assertNull(PageBanner::where('page_key', 'about')->where('city_id', $rome->id)->value('image'));
        Storage::disk('media')->assertExists($city);

        $this->get(route('pages.hero-text', $page))->assertOk()->assertSee(['Önceki resimler (1)', 'Bunu kullan']);

        // genel resmi eskisine, şehri kaldırılan resmine döndür
        $this->post(route('image-history.apply'), ['id' => ImageHistory::where('slot', 'banner:about:0')->where('path', $first)->value('id')])->assertSessionHas('success');
        $this->post(route('image-history.apply'), ['id' => ImageHistory::where('slot', "banner:about:{$rome->id}")->value('id')])->assertSessionHas('success');
        $this->assertSame($first, PageBanner::where('page_key', 'about')->whereNull('city_id')->value('image'));
        $this->assertSame($city, PageBanner::where('page_key', 'about')->where('city_id', $rome->id)->value('image'));
        Storage::disk('media')->assertExists([$first, $second, $city]);
        $this->assertSame([], Storage::disk('media')->allFiles('_trash'));
    }

    public function test_only_admins_can_switch_and_ids_are_checked(): void
    {
        ImageHistory::remember('hero', 'hero/2026/12/aaaaaaaaaaaaaaaaaaaa.webp');
        $item = ImageHistory::firstOrFail();

        $this->actingAs(User::factory()->create())->post(route('image-history.apply'), ['id' => $item->id]);
        $this->assertNull(Setting::get('hero_image'));

        $this->actingAs($this->admin)->post(route('image-history.apply'), ['id' => 999])->assertSessionHasErrors('id');
        // dosyası olmayan resim seçilemez
        $this->post(route('image-history.apply'), ['id' => $item->id])->assertSessionHas('error');
        $this->assertNull(Setting::get('hero_image'));
    }
}
