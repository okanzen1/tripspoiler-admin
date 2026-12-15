<?php

namespace Tests\Feature;

use App\Models\City;
use App\Models\CityGuideSection;
use App\Models\CityGuideTopic;
use App\Models\Country;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CityGuideSectionTest extends TestCase
{
    use RefreshDatabase;

    public function test_first_save_stays_on_page_and_shows_translations(): void
    {
        Storage::fake('media');
        $country = Country::create(['code' => 'TR', 'name' => 'Turkey', 'slug' => 'turkey', 'active' => true]);
        $city = City::create(['country_id' => $country->id, 'name' => 'Istanbul', 'slug' => 'istanbul', 'active' => true]);
        $topic = CityGuideTopic::create(['key' => 'transport', 'name' => 'Şehir içi ulaşım', 'icon' => 'bus', 'sort_order' => 1, 'active' => true]);
        $section = CityGuideSection::create(['city_id' => $city->id, 'topic_id' => $topic->id, 'active' => false, 'sort_order' => 1]);
        $admin = User::factory()->admin()->create();

        $edit = route('city-guides.sections.edit', [$city, $section]);
        $this->actingAs($admin)->get($edit)->assertOk()->assertDontSee('data-live="translations-city-guide-section-' . $section->id . '"', false);

        $this->put(route('city-guides.sections.update', [$city, $section]), [
            'title' => 'Getting around Istanbul', 'content' => '<p>Metro and ferries.</p>', 'active' => '1',
        ])->assertRedirect($edit);

        $this->get($edit)->assertOk()->assertSee('data-live="translations-city-guide-section-' . $section->id . '"', false);
    }

    public function test_quick_cover_from_list_saves_image_and_list_shows_buttons(): void
    {
        Storage::fake('media');
        $country = Country::create(['code' => 'DE', 'name' => 'Germany', 'slug' => 'germany', 'active' => true]);
        $city = City::create(['country_id' => $country->id, 'name' => 'Munich', 'slug' => 'munich', 'active' => true]);
        $topic = CityGuideTopic::create(['key' => 'see', 'name' => 'Görülecek şeyler', 'icon' => 'bus', 'sort_order' => 1, 'active' => true]);
        $section = CityGuideSection::create(['city_id' => $city->id, 'topic_id' => $topic->id, 'active' => true, 'sort_order' => 1,
            'title' => ['en' => 'Best things to see in Munich'], 'content' => ['en' => '<p>Marienplatz.</p>']]);
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->get(route('city-guides.show', $city))->assertOk()
            ->assertSee(route('city-guides.sections.image', [$city, $section]), false);

        $this->post(route('city-guides.sections.image', [$city, $section]), ['image' => \Illuminate\Http\UploadedFile::fake()->image('a.jpg', 1600, 900)], ['Accept' => 'application/json'])
            ->assertOk()->assertJsonStructure(['message', 'url']);
        $this->assertNotNull($section->fresh()->image_path);

        $this->get(route('city-guides.show', $city))->assertDontSee(route('city-guides.sections.image', [$city, $section]), false);
    }
}
