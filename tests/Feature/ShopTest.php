<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\Faq;
use App\Models\Review;
use App\Models\ShopCategory;
use App\Models\ShopProduct;
use App\Models\ShopSeller;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ShopTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $editor;
    private ShopSeller $seller;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('media');
        $this->admin = User::factory()->admin()->create();
        $this->editor = User::factory()->create();
        $this->seller = ShopSeller::create(['name' => 'Atelier Nur', 'contact_email' => 'orders@atelier.test', 'active' => true]);
    }

    private function payload(array $overrides = []): array
    {
        return $overrides + [
            'name' => 'Silk Wedding Dress',
            'shop_seller_id' => $this->seller->id,
            'description' => '<p onclick="x()">Hand <strong>made</strong></p><script>alert(1)</script>',
            'highlights' => "- Handmade\n\n• Made to measure",
            'shipping' => 'Ships worldwide',
            'request_fields' => ['quantity', 'measurements', 'bogus'],
            'meta_title' => 'Silk Wedding Dress',
            'active' => '1',
            'faqs' => [['question' => 'Do you ship?', 'answer' => 'Yes, worldwide.']],
            'reviews' => [['name' => 'Ayşe', 'rating' => 5, 'comment' => 'Beautiful', 'approved' => '1']],
        ];
    }

    public function test_editor_can_create_product_with_images_faqs_and_reviews(): void
    {
        $this->actingAs($this->editor)->post(route('shop-products.store'), $this->payload([
            'request_fields' => ['quantity', 'measurements'],
            'images' => [UploadedFile::fake()->image('a.jpg', 2400, 1600)],
        ]))->assertRedirect(route('shop-products.edit', ShopProduct::first()));

        $product = ShopProduct::first();
        $this->assertSame('silk-wedding-dress', $product->slug);
        $this->assertSame('<p>Hand <strong>made</strong></p>', $product->description);
        $this->assertSame("Handmade\nMade to measure", $product->highlights);
        $this->assertSame(['quantity', 'measurements'], $product->requestFields());
        $this->assertCount(1, $product->images);
        $this->assertStringStartsWith('shop/', $product->cover->path);
        $this->assertSame(1, $product->faqs()->count());
        $this->assertSame(1, $product->reviews()->count());
        $this->assertTrue(ShopProduct::visible()->whereKey($product->id)->exists());

        // ürünün SSS'i ve yorumu "genel" sayılmaz (anasayfada / yorumlar sayfasında çıkmaz)
        $this->assertSame(0, Faq::general()->count());
        $this->assertSame(0, Review::general()->count());
    }

    public function test_unknown_request_field_is_rejected(): void
    {
        $this->actingAs($this->editor)->post(route('shop-products.store'), $this->payload())
            ->assertSessionHasErrors('request_fields.2');
    }

    public function test_product_without_image_or_with_passive_seller_is_not_visible(): void
    {
        $product = ShopProduct::create(['shop_seller_id' => $this->seller->id, 'name' => ['en' => 'Coat'], 'slug' => 'coat', 'active' => true]);
        $this->assertFalse(ShopProduct::visible()->exists());

        $product->images()->create(['path' => 'shop/x.webp']);
        $this->assertTrue(ShopProduct::visible()->exists());

        $this->seller->update(['active' => false]);
        $this->assertFalse(ShopProduct::visible()->exists());
    }

    public function test_seller_email_is_encrypted_masked_and_not_logged(): void
    {
        $this->actingAs($this->admin)->post(route('shop-sellers.store'), [
            'name' => 'Kürk Evi', 'contact_email' => 'Secret@Furs.test', 'active' => '1',
        ])->assertRedirect(route('shop-sellers.index'));

        $seller = ShopSeller::where('name', 'Kürk Evi')->first();
        $this->assertSame('secret@furs.test', $seller->contact_email);
        $raw = DB::table('shop_sellers')->where('id', $seller->id)->value('contact_email');
        $this->assertStringNotContainsString('furs.test', $raw);
        $this->assertArrayNotHasKey('contact_email', $seller->toArray());

        $this->actingAs($this->admin)->get(route('shop-sellers.index'))
            ->assertOk()->assertSee('se***@furs.test')->assertDontSee('secret@furs.test');

        $this->assertStringNotContainsString('furs.test', ActivityLog::all()->toJson());
    }

    /** Mağazalar Yönetim'de ve sadece admin'de; editör ürün ve kategoriyle çalışır */
    public function test_stores_are_admin_only_and_products_stay_open_to_editor(): void
    {
        $this->actingAs($this->editor);
        $this->get(route('shop-products.index'))->assertOk()->assertSee('Yeni ürün')->assertSee(route('shop-categories.index'))
            ->assertDontSee(route('shop-sellers.index'));
        $this->get(route('shop-products.create'))->assertOk()->assertSee($this->seller->name);
        $this->get(route('shop-sellers.index'))->assertRedirect(route('analytics.index'));
        $this->get(route('shop-sellers.create'))->assertRedirect(route('analytics.index'));
        $this->get(route('shop-sellers.edit', $this->seller))->assertRedirect(route('analytics.index'));
        $this->post(route('shop-sellers.store'), ['name' => 'New', 'contact_email' => 'new@seller.test'])->assertForbidden();
        $this->put(route('shop-sellers.update', $this->seller), ['name' => 'X', 'contact_email' => 'x@seller.test'])->assertForbidden();
        $this->patch(route('shop-sellers.toggle', $this->seller))->assertForbidden();
        $this->delete(route('shop-sellers.destroy', $this->seller))->assertForbidden();

        $this->actingAs($this->admin)->get(route('management.index'))->assertOk()->assertSee('Mağazalar')->assertSee(route('shop-sellers.index'));
    }

    public function test_without_a_store_only_admin_gets_the_add_store_button(): void
    {
        $this->seller->delete();

        $this->actingAs($this->editor)->get(route('shop-products.index'))->assertOk()
            ->assertSee('Mağazayı yönetici ekler.')->assertDontSee(route('shop-sellers.create'));
        $this->actingAs($this->admin)->get(route('shop-products.index'))->assertOk()->assertSee(route('shop-sellers.create'));
    }

    public function test_seller_with_products_cannot_be_deleted(): void
    {
        ShopProduct::create(['shop_seller_id' => $this->seller->id, 'name' => ['en' => 'Coat'], 'slug' => 'coat']);

        $this->actingAs($this->admin)->delete(route('shop-sellers.destroy', $this->seller))->assertSessionHas('error');
        $this->assertModelExists($this->seller);
    }

    public function test_category_crud_and_deleting_keeps_products(): void
    {
        $this->actingAs($this->editor)->post(route('shop-categories.store'), ['name' => 'Wedding', 'active' => '1'])->assertRedirect();
        $category = ShopCategory::first();
        $this->assertSame('wedding', $category->slug);

        $product = ShopProduct::create(['shop_seller_id' => $this->seller->id, 'shop_category_id' => $category->id, 'name' => ['en' => 'Dress'], 'slug' => 'dress']);
        $this->actingAs($this->editor)->delete(route('shop-categories.destroy', $category))->assertRedirect();
        $this->assertNull($product->fresh()->shop_category_id);
    }

    public function test_slug_change_creates_redirect(): void
    {
        \App\Models\Language::create(['code' => 'en', 'name' => 'English', 'native_name' => 'English', 'active' => true]);
        $product = ShopProduct::create(['shop_seller_id' => $this->seller->id, 'name' => ['en' => 'Dress'], 'slug' => 'dress']);
        $product->update(['slug' => 'silk-dress']);

        $this->assertDatabaseHas('redirects', ['from_path' => '/en/shop/dress', 'to_path' => '/en/shop/silk-dress']);
    }

    public function test_pages_render(): void
    {
        $product = ShopProduct::create(['shop_seller_id' => $this->seller->id, 'name' => ['en' => 'Dress'], 'slug' => 'dress']);
        ShopCategory::create(['name' => ['en' => 'Wedding'], 'slug' => 'wedding']);

        $this->actingAs($this->admin);
        $this->get(route('shop-products.index'))->assertOk()->assertSee('Dress');
        $this->get(route('shop-products.create'))->assertOk();
        $this->get(route('shop-products.edit', $product))->assertOk();
        $this->get(route('shop-categories.index'))->assertOk()->assertSee('Wedding');
        $this->get(route('shop-sellers.edit', $this->seller))->assertOk()->assertSee('orders@atelier.test');

        // Sayfalar › Mağaza: üst fotoğraf ve yazılar, bölümler
        $page = \App\Models\Page::where('key', 'shop')->firstOrFail();
        $this->get(route('pages.hero-text', $page))->assertOk()->assertSee('Local finds');
        $this->get(route('pages.sections', $page))->assertOk()->assertSee('Ürün listesi');
    }

    public function test_shop_faq_and_review_open_in_product_wizard(): void
    {
        $product = ShopProduct::create(['shop_seller_id' => $this->seller->id, 'name' => ['en' => 'Dress'], 'slug' => 'dress']);
        $faq = $product->faqs()->create(['question' => ['en' => 'Q'], 'answer' => ['en' => 'A'], 'active' => true]);
        $review = $product->reviews()->create(['name' => 'X', 'rating' => 5, 'comment' => 'Good', 'approved' => true]);

        $this->actingAs($this->editor)->get(route('faqs.edit', $faq))->assertRedirect(route('shop-products.edit', $product));
        $this->actingAs($this->editor)->get(route('reviews.edit', $review))->assertRedirect(route('shop-products.edit', $product));
        $this->actingAs($this->editor)->get(route('faqs.index', ['scope' => 'shop']))->assertOk()->assertSee('Q');
    }

    private function shopRequest(array $overrides = []): \App\Models\ShopRequest
    {
        $product = ShopProduct::create(['shop_seller_id' => $this->seller->id, 'name' => ['en' => 'Dress'], 'slug' => 'dress-' . uniqid()]);

        return \App\Models\ShopRequest::create($overrides + [
            'shop_product_id' => $product->id, 'shop_seller_id' => $this->seller->id, 'product_name' => 'Dress',
            'name' => 'Ayşe Test', 'email' => 'ayse@example.test', 'phone' => '+49 151 2345678',
            'details' => ['country' => 'Germany', 'quantity' => 1, 'message' => 'Ready in March?'], 'status' => 'new', 'consented_at' => now(),
        ]);
    }

    public function test_requests_are_encrypted_listed_and_managed(): void
    {
        $item = $this->shopRequest();
        $this->assertMatchesRegularExpression('/^MG-\d{5}$/', $item->reference);
        $row = DB::table('shop_requests')->find($item->id);
        foreach (['name', 'email', 'phone', 'details'] as $column) {
            $this->assertStringNotContainsString('Ayşe', (string) $row->{$column});
            $this->assertStringNotContainsString('example.test', (string) $row->{$column});
        }

        $this->actingAs($this->editor);
        $this->get(route('shop-requests.index'))->assertOk()->assertSee($item->reference)->assertSee('Ayşe Test');
        $this->get(route('shop-requests.index', ['q' => substr($item->reference, 3)]))->assertOk()->assertSee($item->reference);
        $this->get(route('shop-requests.show', $item))->assertOk()->assertSee('Ready in March?')->assertSee('Germany');

        $this->patch(route('shop-requests.update', $item), ['status' => 'replied'])->assertSessionHas('success');
        $this->assertSame('replied', $item->fresh()->status);
        $this->assertNotNull($item->fresh()->seller_replied_at);

        $this->patch(route('shop-requests.update', $item), ['admin_note' => 'Called the seller'])->assertSessionHas('success');
        $this->assertSame('Called the seller', $item->fresh()->admin_note);
        $this->assertStringNotContainsString('Called', (string) DB::table('shop_requests')->value('admin_note'));
    }

    public function test_late_requests_are_flagged_and_notified_once(): void
    {
        $item = $this->shopRequest();
        $item->forceFill(['created_at' => now()->subHours(50)])->save();

        $this->assertTrue($item->fresh()->isLate());
        $this->actingAs($this->editor)->get(route('shop-requests.index', ['status' => 'late']))->assertOk()->assertSee($item->reference)->assertSee('Cevap gecikti');

        $this->artisan('notify:scan');
        $this->artisan('notify:scan');
        $late = \Illuminate\Notifications\DatabaseNotification::all()->filter(fn ($n) => str_contains(\App\Support\Notify::present($n)['title'], $item->reference))->count();
        // bildirim metni şifreli: misafirin adı ve talep numarası açıkta yok
        $this->assertSame(0, DB::table('notifications')->where('data', 'like', '%' . $item->reference . '%')->count());
        $this->assertSame(User::count(), $late); // her kullanıcıya bir kez
    }

    public function test_new_request_creates_notification(): void
    {
        $this->artisan('notify:scan'); // ilk çalışma: başlangıç noktası
        $this->shopRequest();
        $this->artisan('notify:scan');
        $this->assertTrue(DB::table('notifications')->where('data', 'like', '%"kind":"shop"%')->exists());
    }
}
