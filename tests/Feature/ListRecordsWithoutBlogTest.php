<?php

namespace Tests\Feature;

use App\Mcp\Servers\TripSpoilerServer;
use App\Mcp\Tools;
use App\Models\Activity;
use App\Models\Blog;
use App\Models\City;
use App\Models\Country;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ListRecordsWithoutBlogTest extends TestCase
{
    use RefreshDatabase;

    public function test_lists_only_activities_without_a_blog(): void
    {
        $country = Country::create(['code' => 'IT', 'name' => 'Italy', 'slug' => 'italy', 'active' => true]);
        $rome = City::create(['country_id' => $country->id, 'name' => 'Rome', 'slug' => 'rome', 'active' => true]);
        $linked = Activity::create(['city_id' => $rome->id, 'name' => ['en' => 'Colosseum'], 'slug' => 'colosseum', 'type' => 'product']);
        Activity::create(['city_id' => $rome->id, 'name' => ['en' => 'Vatican'], 'slug' => 'vatican', 'type' => 'product']);
        Blog::create(['title' => ['en' => 'Rome guide'], 'slug' => 'rome-guide', 'content' => ['en' => '<p>x</p>']])->activities()->attach($linked);

        TripSpoilerServer::tool(Tools\ListRecords::class, ['type' => 'activity', 'without_blog' => true])
            ->assertOk()->assertSee('Vatican')->assertDontSee('Colosseum');
        TripSpoilerServer::tool(Tools\ListRecords::class, ['type' => 'activity', 'where' => ['without_blog' => true]])
            ->assertOk()->assertSee('Vatican')->assertDontSee('Colosseum');
        TripSpoilerServer::tool(Tools\ListRecords::class, ['type' => 'blog', 'without_blog' => true])->assertHasErrors();
    }
}
