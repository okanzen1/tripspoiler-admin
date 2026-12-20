<?php

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\AffiliateClick;
use App\Models\Blog;
use App\Models\City;
use App\Models\Country;
use App\Models\User;
use App\Models\Visit;
use App\Services\ContentStats;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Date;
use Tests\TestCase;

class ContentStatsTest extends TestCase
{
    use RefreshDatabase;

    private Blog $blog;

    private Activity $activity;

    protected function setUp(): void
    {
        parent::setUp();
        Date::setTestNow('2026-12-20 15:00:00');

        $country = Country::create(['name' => 'Turkey', 'slug' => 'turkey', 'code' => 'TR']);
        $city = City::create(['country_id' => $country->id, 'name' => 'Istanbul', 'slug' => 'istanbul']);
        $this->blog = Blog::create(['city_id' => $city->id, 'slug' => 'istanbul-in-2-days', 'title' => ['en' => 'Istanbul in 2 Days']]);
        $this->blog->forceFill(['slugs' => ['tr' => 'istanbulda-2-gun']])->saveQuietly();
        $this->activity = Activity::create(['city_id' => $city->id, 'name' => ['en' => 'Bosphorus Cruise'], 'slug' => 'bosphorus-cruise', 'type' => 'product']);

        // blog: İngilizce + Türkçe adres (tek satırda toplanmalı), süre ve kaydırma
        $this->visit('a', '/en/blog/istanbul-in-2-days', '2026-12-19 10:00:00', ['duration' => 120, 'scroll' => 80]);
        $this->visit('b', '/tr/blog/istanbulda-2-gun', '2026-12-20 09:00:00', ['duration' => 60, 'scroll' => 40]);
        $this->visit('a', '/en/cities/istanbul', '2026-12-19 10:05:00', ['duration' => 30]);
        $this->visit('c', '/en/activities/bosphorus-cruise', '2026-12-20 11:00:00', ['duration' => 20]);
        // blog listesi içerik değil
        $this->visit('a', '/en/blog', '2026-12-19 09:59:00', ['duration' => 10]);

        // aktiviteye blogdan tıklama → hem blogun tıklaması hem aktivitenin
        $this->click('a', '/en/blog/istanbul-in-2-days', $this->activity->id, '2026-12-19 10:01:00');
        $this->click('c', '/en/activities/bosphorus-cruise', $this->activity->id, '2026-12-20 11:01:00');
    }

    private function visit(string $who, string $path, string $at, array $extra = []): void
    {
        Visit::create(['visitor_id' => $who, 'session_id' => $who, 'path' => $path, 'created_at' => $at, 'device' => 'mobile'] + $extra);
    }

    private function click(string $who, string $path, int $activity, string $at): void
    {
        AffiliateClick::create(['visitor_id' => $who, 'session_id' => $who, 'partner' => 'getyourguide', 'activity_id' => $activity,
            'path' => $path, 'target_url' => 'https://example.com', 'created_at' => $at]);
    }

    private function stats(): ContentStats
    {
        $end = CarbonImmutable::now()->endOfDay();

        return new ContentStats($end->subDays(29)->startOfDay(), $end);
    }

    public function test_rows_group_languages_and_count_clicks(): void
    {
        $rows = $this->stats()->rows()->keyBy(fn ($r) => $r->type . ':' . $r->id);

        $blog = $rows['blog:' . $this->blog->id];
        $this->assertSame(2, $blog->views);
        $this->assertSame(90, $blog->duration);
        $this->assertSame(60, $blog->scroll);
        $this->assertSame(1, $blog->clicks);

        $activity = $rows['activity:' . $this->activity->id];
        $this->assertSame(1, $activity->views);
        $this->assertSame(2, $activity->clicks); // blogdan + kendi sayfasından

        $this->assertCount(3, $rows); // blog listesi sayılmaz
    }

    public function test_parse_paths(): void
    {
        $this->assertSame(['type' => 'blog', 'slug' => 'x-y', 'locale' => 'tr'], ContentStats::parse('/tr/blog/x-y'));
        $this->assertSame('activity', ContentStats::parse('/activities/a?b=1')['type']);
        $this->assertNull(ContentStats::parse('/en/blog'));
        $this->assertNull(ContentStats::parse('/en/blog/feed'));
        $this->assertNull(ContentStats::parse('/en/weather'));
    }

    public function test_pages_render(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->get(route('content-stats.index'))->assertOk()
            ->assertSee('Istanbul in 2 Days')->assertSee('Bosphorus Cruise')->assertSee('En çok okunan bloglar');
        // tablo: en çok görüntülenen üstte (blog 2 > aktivite 1); tıklamaya göre sıralanınca aktivite (2) üstte; yanında sitede görüntüle
        $this->get(route('content-stats.index', ['type' => 'blog']))->assertSee('en/blog/istanbul-in-2-days', false);
        $this->get(route('content-stats.index', ['sort' => 'clicks']))->assertSeeInOrder(['Bütün içerikler', 'Bosphorus Cruise', 'Istanbul in 2 Days']);
        $this->get(route('content-stats.index', ['q' => 'bosphorus', 'type' => 'activity', 'sort' => 'clicks']))->assertOk()
            ->assertSee('Bosphorus Cruise')->assertDontSee('Istanbul · /istanbul-in-2-days');

        $this->get(route('content-stats.show', ['blog', $this->blog->id]))->assertOk()
            ->assertSee('Istanbul in 2 Days')->assertSee('Bosphorus Cruise')->assertSee('Ne kadar okundu?');
        $this->get(route('content-stats.show', ['activity', $this->activity->id, 'range' => 7]))->assertOk()
            ->assertSee('Tıklamalar hangi sayfadan geldi?')->assertSee('Istanbul in 2 Days');
        $this->get(route('content-stats.show', ['blog', 999]))->assertNotFound();

        // arama listesi: yazdıkça eşleşenler (dönemde verisi olmasa da), görüntüleme sayısıyla
        $this->getJson(route('content-stats.search', ['q' => 'istan']))->assertOk()
            ->assertJsonPath('0.title', 'Istanbul')->assertJsonFragment(['title' => 'Istanbul in 2 Days', 'views' => '2']);
        $this->getJson(route('content-stats.search', ['q' => 'cruise']))->assertJsonCount(1)->assertJsonPath('0.type', 'activity');
    }
}
