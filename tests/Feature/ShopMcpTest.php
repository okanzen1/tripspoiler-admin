<?php

namespace Tests\Feature;

use App\Mcp\Servers\TripSpoilerServer;
use App\Mcp\Tools;
use App\Models\ShopCategory;
use App\Models\ShopProduct;
use App\Models\ShopSeller;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ShopMcpTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('media');
        ShopSeller::create(['name' => 'Atelier Nur', 'contact_email' => 'secret@atelier.test', 'active' => true]);
        ShopCategory::create(['name' => ['en' => 'Wedding'], 'slug' => 'wedding']);
    }

    public function test_claude_creates_a_draft_product_with_images_faqs_and_form_fields(): void
    {
        Http::fake(['cdn.shop.test/*' => Http::response(UploadedFile::fake()->image('a.jpg', 1400, 1800)->getContent(), 200, ['Content-Type' => 'image/jpeg'])]);

        TripSpoilerServer::tool(Tools\SaveShopProduct::class, [
            'name' => 'Handmade Silk Wedding Dress',
            'seller' => 'Atelier Nur',
            'category' => 'Wedding',
            'description_html' => '<h2>About</h2><p>Made <strong>to measure</strong></p><script>x()</script>',
            'highlights' => "Handmade in Istanbul\nSilk",
            'shipping' => 'Ships worldwide',
            'request_fields' => ['quantity', 'measurements'],
            'image_urls' => ['https://cdn.shop.test/1.jpg'],
            'faqs' => [['question' => 'Do you ship abroad?', 'answer' => 'Yes, worldwide.']],
        ])->assertOk()->assertSee(['created', 'handmade-silk-wedding-dress'])->assertDontSee('secret@atelier.test');

        $product = ShopProduct::where('slug', 'handmade-silk-wedding-dress')->first();
        $this->assertFalse($product->active); // taslak
        $this->assertSame('<h2>About</h2><p>Made <strong>to measure</strong></p>', $product->description);
        $this->assertSame('Wedding', $product->category->getTranslation('name', 'en'));
        $this->assertSame(['quantity', 'measurements'], $product->requestFields());
        $this->assertCount(1, $product->images);
        $this->assertCount(1, $product->faqs);

        TripSpoilerServer::tool(Tools\SaveShopProduct::class, ['product' => $product->slug, 'active' => true])->assertOk();
        $this->assertTrue($product->fresh()->active);
    }

    public function test_unknown_seller_asks_for_details_instead_of_guessing(): void
    {
        TripSpoilerServer::tool(Tools\SaveShopProduct::class, ['name' => 'Coat', 'seller' => 'Unknown Furs'])
            ->assertHasErrors()->assertSee('ask the user for the seller name and their email');
        $this->assertSame(0, ShopProduct::count());
    }

    public function test_seller_email_is_write_only_and_requests_are_not_exposed(): void
    {
        $seller = ShopSeller::first();
        TripSpoilerServer::tool(Tools\GetRecord::class, ['type' => 'shop_seller', 'id' => $seller->id])
            ->assertOk()->assertSee('Atelier Nur')->assertDontSee('secret@atelier.test');

        TripSpoilerServer::tool(Tools\SaveRecord::class, ['type' => 'shop_seller', 'id' => $seller->id, 'fields' => ['contact_email' => 'new@atelier.test']])
            ->assertOk()->assertDontSee('new@atelier.test');
        $this->assertSame('new@atelier.test', $seller->fresh()->contact_email);

        TripSpoilerServer::tool(Tools\ListRecords::class, ['type' => 'shop_request'])->assertHasErrors();
    }
}
