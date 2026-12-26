<?php

namespace Tests\Feature;

use App\Mcp\Site;
use App\Mcp\Site\SiteServer;
use App\Models\Activity;
use App\Models\Blog;
use App\Models\City;
use App\Models\CityGuideSection;
use App\Models\CityGuideTopic;
use App\Models\Country;
use App\Models\Faq;
use App\Models\Language;
use App\Models\Partner;
use App\Models\Setting;
use App\Support\HotelFirms;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SiteMcpTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['site.url' => 'https://tripspoiler.com']);
        foreach ([['en', 'English'], ['de', 'German']] as $i => [$code, $name]) {
            Language::create(['code' => $code, 'name' => $name, 'native_name' => $name, 'sort_order' => $i, 'active' => true]);
        }
        $italy = Country::create(['code' => 'IT', 'name' => 'Italy', 'slug' => 'italy', 'active' => true]);
        $rome = City::create(['country_id' => $italy->id, 'name' => 'Rome', 'slug' => 'rome', 'active' => true]);
        $colosseum = Activity::create(['city_id' => $rome->id, 'slug' => 'colosseum-tickets', 'type' => 'product', 'active' => true, 'duration' => '3 hours',
            'name' => ['en' => 'Colosseum Skip-the-Line Tickets', 'de' => 'Kolosseum Tickets'], 'description' => ['en' => '<p>Enter <strong>fast</strong>.</p>'],
            'highlights' => ['en' => '<ul><li>Arena floor</li></ul>']]);
        $colosseum->images()->create(['path' => 'activities/2026/11/colosseum.webp', 'sort_order' => 0]);
        // resmi olmayan ürün ve yazı sitede görünmez (MCP de göstermez)
        Activity::create(['city_id' => $rome->id, 'slug' => 'no-photo-tour', 'type' => 'product', 'active' => true, 'name' => ['en' => 'Colosseum photo-less tour']]);
        Blog::create(['title' => ['en' => 'Rome without cover'], 'slug' => 'rome-no-cover', 'content' => ['en' => '<p>x</p>'], 'active' => true, 'published_at' => now()->subDay()]);
        Faq::create(['activity_id' => $colosseum->id, 'question' => ['en' => 'Is it open on Sunday?'], 'answer' => ['en' => 'Yes.'], 'active' => true]);
        Activity::create(['city_id' => $rome->id, 'slug' => 'secret-draft', 'type' => 'product', 'active' => false, 'name' => ['en' => 'Colosseum draft']]);
        Blog::create(['title' => ['en' => '3 days in Rome'], 'slug' => '3-days-in-rome', 'excerpt' => ['en' => 'A plan.'], 'content' => ['en' => '<p>x</p>'], 'active' => true, 'published_at' => now()->subDay(), 'cover_path' => 'blogs/2026/11/rome.webp']);
        Blog::create(['title' => ['en' => 'Rome draft post'], 'slug' => 'rome-draft', 'content' => ['en' => '<p>x</p>'], 'active' => false]);
    }

    public function test_public_tools_show_only_published_content_with_site_links(): void
    {
        SiteServer::tool(Site\SearchActivities::class, ['query' => 'Colosseum'])->assertOk()
            ->assertSee('Colosseum Skip-the-Line Tickets')->assertSee('https://tripspoiler.com/en/activities/colosseum-tickets')
            ->assertDontSee('secret-draft')->assertDontSee('no-photo-tour')->assertDontSee('/yonetim');

        SiteServer::tool(Site\SearchActivities::class, ['city' => 'rome', 'language' => 'de'])->assertOk()
            ->assertSee('Kolosseum Tickets')->assertSee('/de/activities/kolosseum-tickets');

        SiteServer::tool(Site\GetActivity::class, ['slug' => 'colosseum-tickets'])->assertOk()
            ->assertSee('Enter fast.')->assertSee('Arena floor')->assertSee('Is it open on Sunday?');
        SiteServer::tool(Site\GetActivity::class, ['slug' => 'secret-draft'])->assertHasErrors();

        SiteServer::tool(Site\SearchGuides::class, ['query' => 'Rome'])->assertOk()
            ->assertSee('3 days in Rome')->assertSee('/en/blog/3-days-in-rome')->assertDontSee('Rome draft post')->assertDontSee('Rome without cover');

        // Asistanlar küçük harfle ve uzun cümleyle arar: harf duyarsız, sözcük sözcük; hepsi tutmazsa biri yeter
        SiteServer::tool(Site\SearchActivities::class, ['query' => 'best colosseum skip-the-line entry'])->assertOk()
            ->assertSee('Colosseum Skip-the-Line Tickets')->assertDontSee('secret-draft');
        SiteServer::tool(Site\SearchGuides::class, ['query' => 'rome itinerary for 3 days', 'city' => 'rome'])->assertOk()
            ->assertSee('3 days in Rome');
        // ikinci denemede tek ortak sözcük ("rome") tutan değil, en çok sözcüğü tutan öne çıkar; hiç tutmayan gelmez
        SiteServer::tool(Site\SearchGuides::class, ['query' => 'what to see in rome over 3 days walking'])->assertOk()
            ->assertSee('3 days in Rome')->assertDontSee('Rome draft post');

        SiteServer::tool(Site\ListCities::class)->assertOk()->assertSee('Rome')->assertSee('https://tripspoiler.com/en/cities/rome');
    }

    public function test_where_to_stay_gives_the_hotel_page_and_our_advice(): void
    {
        $rome = City::where('slug', 'rome')->firstOrFail();
        City::create(['country_id' => $rome->country_id, 'name' => 'Nice', 'slug' => 'nice', 'active' => true]);
        $topic = CityGuideTopic::firstOrCreate(['key' => 'stay'], ['name' => 'Where to stay', 'active' => true]);
        CityGuideSection::create(['city_id' => $rome->id, 'topic_id' => $topic->id, 'title' => ['en' => 'Where to stay'], 'content' => ['en' => '<p>Trastevere is <b>lively</b>.</p>'], 'active' => true]);
        foreach (['Where to Stay in Rome' => 'where-to-stay-in-rome', 'How Long to Stay in Rome' => 'how-long-rome'] as $title => $slug) {
            Blog::create(['title' => ['en' => $title], 'slug' => $slug, 'city_id' => $rome->id, 'content' => ['en' => '<p>x</p>'], 'active' => true, 'published_at' => now()->subDay(), 'cover_path' => 'blogs/x.webp']);
        }

        // Oteller sitede kapalıyken otel sayfası verilmez
        SiteServer::tool(Site\SearchGuides::class, ['query' => 'hotels in Rome'])->assertOk()->assertDontSee('/hotels/city/');

        Setting::put('travel_hotel_active', '1');
        Partner::create(['name' => 'Stay22', 'slug' => 'stay22', 'types' => ['hotel'], 'hotel_url' => HotelFirms::STAY22_URL, 'active' => true]);
        foreach ([['query' => 'where to stay in rome'], ['query' => 'nice hotels in Rome'], ['query' => 'accommodation', 'city' => 'Rome, Italy']] as $question) {
            SiteServer::tool(Site\SearchGuides::class, $question)->assertOk()
                ->assertSee('https://tripspoiler.com/en/hotels/city/rome')->assertSee('Trastevere is lively.')
                ->assertSee('/en/blog/where-to-stay-in-rome')->assertSee('booking is made')->assertDontSee('stay22')->assertDontSee('/hotels/city/nice');
        }
        SiteServer::tool(Site\SearchGuides::class, ['query' => 'hotels', 'city' => 'rome', 'language' => 'de'])->assertOk()->assertSee('https://tripspoiler.com/de/hotels/city/rome');
        // konaklama sorusu olmayanlar ve kapsamadığımız şehir
        foreach (['how long to stay in Rome', 'Rome airport to hotel', '3 days in Rome', 'hotels in Atlantis'] as $question) {
            SiteServer::tool(Site\SearchGuides::class, ['query' => $question])->assertOk()->assertDontSee('/hotels/city/');
        }
    }

    public function test_public_endpoint_needs_no_login(): void
    {
        $this->postJson('/mcp/site', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'], ['Accept' => 'application/json, text/event-stream'])
            ->assertOk()->assertSee('search_activities')->assertDontSee('save');
    }
}
