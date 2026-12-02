<?php

namespace Tests\Feature;

use App\Models\Campaign;
use App\Models\Partner;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CampaignTest extends TestCase
{
    use RefreshDatabase;

    public function test_campaign_saves_product_types_and_discount(): void
    {
        $admin = User::factory()->admin()->create();
        $partner = Partner::create(['name' => 'Megapass', 'slug' => 'megapass']);

        $this->actingAs($admin)->get(route('campaigns.create'))->assertOk()->assertSee('Ürün düğmelerinde kullan');
        $this->actingAs($admin)->post(route('campaigns.store'), [
            'title' => '5% off city passes', 'partner_id' => $partner->id, 'code' => 'trippass',
            'activity_types' => ['pass'], 'discount_percent' => 5, 'ends_at' => '2026-12-31', 'active' => 1,
        ])->assertRedirect();

        $campaign = Campaign::first();
        $this->assertSame('TRIPPASS', $campaign->code);
        $this->assertSame(['pass'], $campaign->activity_types);
        $this->assertSame(5, $campaign->discount_percent);

        $this->actingAs($admin)->put(route('campaigns.update', $campaign), ['title' => 'x', 'code' => 'TRIPPASS', 'active' => 1, 'activity_types' => ['bogus']])
            ->assertSessionHasErrors('activity_types.0');
    }
}
