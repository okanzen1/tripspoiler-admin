<?php

namespace Tests\Feature;

use App\Models\Page;
use App\Models\Setting;
use App\Models\User;
use App\Support\PageSections;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Şehir sayfasındaki Kısa bilgiler ve Gezilecek yerler panelde sıralanabilir / kapatılabilir */
class CityBlocksSectionsTest extends TestCase
{
    use RefreshDatabase;

    public function test_city_blocks_start_on_top_and_can_be_moved_and_hidden(): void
    {
        // eski kayıt (bloklar yokken kaydedilmiş): bloklar yine en üstte ve açık başlar
        Setting::put('page_sections_cities', json_encode(['order' => ['weather', 'reviews'], 'on' => ['weather', 'reviews']]));
        $config = PageSections::config('cities');
        $this->assertSame(['city_facts', 'city_places'], array_slice($config['order'], 0, 2));
        $this->assertContains('city_facts', $config['on']);
        $this->assertContains('city_places', $config['on']);

        // panelde aşağı taşınıp biri kapatılınca öyle kalır
        PageSections::save('cities', ['weather', 'city_places', 'reviews', 'city_facts'], ['weather', 'reviews', 'city_facts']);
        $config = PageSections::config('cities');
        $this->assertSame(['weather', 'city_places', 'reviews', 'city_facts'], array_slice($config['order'], 0, 4));
        $this->assertNotContains('city_places', $config['on']);

        $page = Page::firstOrCreate(['key' => 'cities'], ['name' => 'Şehirler', 'path' => '/cities']);
        $this->actingAs(User::factory()->admin()->create())
            ->get(route('pages.sections', $page))->assertOk()
            ->assertSee('Kısaca şehir (kısa bilgiler)')
            ->assertSee('Gezilecek yerler ve pass karşılaştırması');
    }

    public function test_hotels_section_is_listed_and_starts_in_a_sensible_place(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $page = fn (string $key) => Page::firstOrCreate(['key' => $key], ['name' => $key, 'path' => "/$key"]);
        foreach (['post' => true, 'cities' => true, 'activity' => true, 'hotels' => false] as $key => $listed) {
            $html = $this->get(route('pages.sections', $page($key)))->assertOk()->getContent();
            $this->assertSame($listed, str_contains($html, 'data-section="hotels"'), $key);
        }

        // eski kayıt: rehberde "Nerede kalınır"ın hemen altında, açık
        $stay = \App\Models\CityGuideTopic::where('key', 'stay')->value('id') ?? \App\Models\CityGuideTopic::forceCreate(['key' => 'stay', 'name' => 'Where to stay'])->id;
        Setting::put('page_sections_cities', json_encode(['order' => ["guide:{$stay}", 'weather', 'reviews'], 'on' => ['weather']]));
        $config = PageSections::config('cities');
        $this->assertSame('hotels', $config['order'][array_search("guide:{$stay}", $config['order'], true) + 1]);
        $this->assertContains('hotels', $config['on']);

        // yorumlar ana içeriğin üstüne taşınmışsa oteller ana içeriğin üstüne çıkmaz
        Setting::put('page_sections_activity', json_encode(['order' => ['reviews', 'main', 'faq'], 'on' => ['reviews', 'faq']]));
        $this->assertSame(['reviews', 'main', 'hotels', 'faq'], array_slice(PageSections::config('activity')['order'], 0, 4));

        // panelde kapatılınca ve taşınınca öyle kalır
        PageSections::save('activity', ['main', 'reviews', 'hotels'], ['reviews']);
        $config = PageSections::config('activity');
        $this->assertSame(['main', 'reviews', 'hotels'], array_slice($config['order'], 0, 3));
        $this->assertNotContains('hotels', $config['on']);
        $this->get(route('pages.sections', $page('activity')))->assertOk(); // istek bitince işlem kaydı yazılır (sonraki testlere kalmasın)
    }
}
