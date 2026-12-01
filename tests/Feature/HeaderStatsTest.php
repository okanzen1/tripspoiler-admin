<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HeaderStatsTest extends TestCase
{
    use RefreshDatabase;

    public function test_header_shows_counts_and_endpoint_returns_them_for_live_refresh(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get(route('blogs.index'))->assertOk()
            ->assertSee('data-header-stats', false)->assertSee('data-roll="visitors"', false)->assertSee('data-roll="active"', false)->assertSee('data-roll="blogs"', false);

        $this->actingAs($user)->getJson(route('header-stats'))->assertOk()
            ->assertJsonStructure(['countries', 'cities', 'activities', 'blogs', 'active', 'visitors', 'clicks']);
    }

    public function test_endpoint_needs_login(): void
    {
        $this->getJson(route('header-stats'))->assertUnauthorized();
    }
}
