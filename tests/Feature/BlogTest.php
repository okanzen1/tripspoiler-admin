<?php

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\Blog;
use App\Models\City;
use App\Models\Country;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class BlogTest extends TestCase
{
    use RefreshDatabase;

    private User $editor;
    private City $city;
    private Activity $activity;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('media');
        $this->editor = User::factory()->create(); // blogu herkes yönetir
        $country = Country::create(['code' => 'TR', 'name' => 'Türkiye', 'slug' => 'turkiye', 'active' => true]);
        $this->city = City::create(['country_id' => $country->id, 'name' => 'Istanbul', 'slug' => 'istanbul', 'active' => true]);
        $this->activity = Activity::create(['city_id' => $this->city->id, 'name' => ['en' => 'Hagia Sophia Tour'], 'slug' => 'hagia-sophia', 'type' => 'product']);
    }

    public function test_blog_list_drag_reorder_within_city(): void
    {
        $admin = \App\Models\User::factory()->admin()->create();
        $make = fn ($t, $days) => \App\Models\Blog::create(['slug' => \Illuminate\Support\Str::slug($t), 'title' => ['en' => $t], 'active' => true, 'published_at' => now()->subDays($days)]);
        $a = $make('A', 1); $b = $make('B', 2); $c = $make('C', 3); // şehirsiz, sıralanmamış: en yeni başta

        $this->actingAs($admin)->get(route('blogs.index'))->assertOk()->assertSee('data-order-url', false);
        $this->actingAs($admin)->patchJson(route('blogs.reorder'), ['order' => [$c->id, $a->id]])->assertOk();
        $this->assertSame(['C', 'B', 'A'], \App\Models\Blog::orderBy('sort_order')->get()->pluck('title')->all());
    }

    public function test_publish_all_drafts_with_or_without_cover(): void
    {
        $make = fn ($t, $active, $cover) => Blog::create(['slug' => \Illuminate\Support\Str::slug($t), 'title' => ['en' => $t], 'active' => $active, 'cover_path' => $cover]);
        $make('With cover', false, 'blog/a.jpg'); $make('No cover', false, null); $make('Live', true, 'blog/b.jpg');

        $this->actingAs($this->editor)->get(route('blogs.index'))->assertOk()->assertSee('Tüm taslakları yayına aç');
        $this->actingAs($this->editor)->patch(route('blogs.publish-all'))->assertRedirect();
        $this->assertSame(0, Blog::where('active', false)->count());
        $this->assertNotNull(Blog::where('slug', 'no-cover')->value('published_at'));
        $this->actingAs($this->editor)->get(route('blogs.index'))->assertDontSee('Tümünü yayına aç');
    }

    public function test_editor_can_create_blog_with_cover_tags_and_activities(): void
    {
        $this->actingAs($this->editor)->post(route('blogs.store'), [
            'title' => 'Hagia Sophia Guide',
            'city_scope' => 'cities',
            'city_ids' => [$this->city->id],
            'excerpt' => 'Everything you need to know.',
            'content' => '<h2>History</h2><p>Built in 537.</p><script>x</script>',
            'tags' => 'History, Istanbul, history, ',
            'cover' => UploadedFile::fake()->image('cover.jpg', 2000, 1000),
            'activity_ids' => [$this->activity->id],
            'active' => '1',
        ])->assertRedirect(route('blogs.edit', 1));

        $blog = Blog::first();
        $this->assertSame('hagia-sophia-guide', $blog->slug);
        $this->assertSame('<h2>History</h2><p>Built in 537.</p>', $blog->content);
        $this->assertSame(['History', 'Istanbul'], $blog->tags); // tekrar eden etiket tek kalır
        $this->assertNotNull($blog->published_at); // yayına alınınca tarih yazılır
        $this->assertTrue($blog->activities->first()->is($this->activity));
        Storage::disk('media')->assertExists($blog->cover_path);
    }

    public function test_blog_can_be_general_or_in_several_cities(): void
    {
        $other = \App\Models\City::create(['country_id' => $this->city->country_id, 'name' => 'Athens', 'slug' => 'athens']);
        $blog = Blog::create(['title' => ['en' => 'Passes'], 'slug' => 'passes']);
        $send = fn (array $data) => $this->actingAs($this->editor)->put(route('blogs.update', $blog), ['title' => 'Passes', 'slug' => 'passes', 'active' => '0', ...$data]);

        // iki şehirde: ilk seçilen ana şehir olur
        $send(['city_scope' => 'cities', 'city_ids' => [$other->id, $this->city->id]])->assertSessionHasNoErrors();
        $this->assertEqualsCanonicalizing([$other->id, $this->city->id], $blog->cities()->pluck('cities.id')->all());
        $this->assertSame($other->id, $blog->fresh()->city_id);

        // şehir seçmeden "Seçtiğim şehirler" olmaz
        $send(['city_scope' => 'cities'])->assertSessionHasErrors('city_ids');

        // genel: şehir bağlantıları kalkar
        $send(['city_scope' => 'general', 'city_ids' => [$other->id]])->assertSessionHasNoErrors();
        $this->assertSame(0, $blog->cities()->count());
        $this->assertNull($blog->fresh()->city_id);
    }

    public function test_update_keeps_translations_and_can_remove_cover(): void
    {
        Storage::disk('media')->put('blogs/old.webp', 'x');
        $blog = Blog::create(['title' => ['en' => 'Old', 'tr' => 'Eski'], 'slug' => 'old', 'cover_path' => 'blogs/old.webp']);

        $this->actingAs($this->editor)->put(route('blogs.update', $blog), [
            'title' => 'New', 'slug' => 'new', 'remove_cover' => '1', 'active' => '0',
        ])->assertRedirect(route('blogs.edit', $blog));

        $blog->refresh();
        $this->assertSame('New', $blog->getTranslation('title', 'en'));
        $this->assertSame('Eski', $blog->getTranslation('title', 'tr'));
        $this->assertNull($blog->cover_path);
        Storage::disk('media')->assertMissing('blogs/old.webp');
    }

    public function test_list_search_toggle_and_delete(): void
    {
        $blog = Blog::create(['title' => ['en' => 'Bosphorus Guide'], 'slug' => 'bosphorus']);
        Blog::create(['title' => ['en' => 'Topkapi Guide'], 'slug' => 'topkapi']);

        $this->actingAs($this->editor)->get(route('blogs.index', ['search' => 'bosphorus']))
            ->assertOk()->assertSee('Bosphorus Guide')->assertDontSee('Topkapi Guide');

        $this->actingAs($this->editor)->patchJson(route('blogs.toggle', $blog))->assertJson(['active' => true]);

        $this->actingAs($this->editor)->delete(route('blogs.destroy', $blog))->assertRedirect(route('blogs.index'));
        $this->assertModelMissing($blog);
    }

    public function test_wizard_pages_render(): void
    {
        $blog = Blog::create(['title' => ['en' => 'X', 'de' => 'Y'], 'slug' => 'x']);

        $this->actingAs($this->editor)->get(route('blogs.create'))->assertOk()->assertSee('data-free="0"', false)->assertSee('Hagia Sophia Tour');
        $this->actingAs($this->editor)->get(route('blogs.edit', $blog))->assertOk()->assertSee('data-free="1"', false)->assertSee(__('Çeviriler'));
    }

    public function test_blog_kind_guide_or_news_from_form_list_and_paste(): void
    {
        $this->actingAs($this->editor)->post(route('blogs.store'), [
            'title' => 'Greece visa rules change in 2027', 'kind' => 'news', 'city_scope' => 'general', 'content' => '<p>x</p>',
        ]);
        $this->actingAs($this->editor)->post(route('blogs.store'), [
            'title' => 'Hagia Sophia Guide', 'city_scope' => 'cities', 'city_ids' => [$this->city->id], 'content' => '<p>x</p>',
        ]);
        $this->assertSame('news', Blog::where('slug', 'greece-visa-rules-change-in-2027')->value('kind'));
        $this->assertSame('guide', Blog::where('slug', 'hagia-sophia-guide')->value('kind')); // seçilmezse rehber

        $this->actingAs($this->editor)->get(route('blogs.index', ['kind' => 'news']))->assertOk()
            ->assertViewHas('blogs', fn ($page) => collect($page->items())->pluck('slug')->all() === ['greece-visa-rules-change-in-2027']);

        $parsed = \App\Support\ContentImport::blogs('<post><title>Strike in Athens</title><meta name="kind" content="news"><article><p>Metro closed.</p></article></post>');
        $this->assertSame('news', $parsed[0]['kind']);
    }

    public function test_quick_cover_from_list(): void
    {
        $blog = Blog::create(['title' => ['en' => 'Munich tips'], 'slug' => 'munich-tips']);
        $this->actingAs($this->editor)->get(route('blogs.index'))->assertOk()->assertSee(route('blogs.cover', $blog), false);

        $this->post(route('blogs.cover', $blog), ['image' => UploadedFile::fake()->image('c.jpg', 1600, 900)], ['Accept' => 'application/json'])
            ->assertOk()->assertJsonStructure(['message', 'url']);
        $this->assertNotNull($blog->fresh()->cover_path);
    }

    public function test_tall_cover_keeps_original_and_settings_and_shows_whole(): void
    {
        $blog = Blog::create(['title' => ['en' => 'Dress'], 'slug' => 'dress']);
        $send = fn (array $data) => $this->actingAs($this->editor)->put(route('blogs.update', $blog), ['title' => 'Dress', 'slug' => 'dress', 'active' => '0', ...$data]);

        // dik resim, "Tamamı": orijinal saklanır, sitede tamamı gösterilir
        $send(['cover' => UploadedFile::fake()->image('d.jpg', 900, 1600), 'cover_focus' => 50, 'cover_focus_y' => 50, 'cover_zoom' => 0, 'cover_crop_changed' => 1]);
        $blog->refresh();
        $this->assertTrue($blog->cover_contain);
        $this->assertSame(['x' => 50, 'y' => 50, 'zoom' => 0], $blog->cover_crop);
        $this->assertNotNull(\App\Services\ImageUploader::originalOf($blog->cover_path));
        [$w, $h] = getimagesize(Storage::disk('media')->path($blog->cover_path));
        $this->assertSame([1600, 900], [$w, $h]);

        // ayara dokunmadan kaydet: hiçbir şey değişmez
        $path = $blog->cover_path;
        $send(['cover_focus' => 50, 'cover_focus_y' => 50, 'cover_zoom' => 0]);
        $this->assertSame($path, $blog->fresh()->cover_path);
        $this->assertTrue($blog->fresh()->cover_contain);

        // "Yakın"a çekip kaydet: orijinalden yeniden yapılır, alanı doldurur
        $send(['cover_focus' => 50, 'cover_focus_y' => 20, 'cover_zoom' => 100, 'cover_crop_changed' => 1]);
        $blog->refresh();
        $this->assertNotSame($path, $blog->cover_path);
        $this->assertFalse($blog->cover_contain);
        $this->assertSame(['x' => 50, 'y' => 20, 'zoom' => 100], $blog->cover_crop);
        $this->assertNotNull(\App\Services\ImageUploader::originalOf($blog->cover_path));
        Storage::disk('media')->assertMissing($path);

        // düzenleme sayfası orijinali ve ayarları gösterir
        $this->get(route('blogs.edit', $blog))->assertOk()->assertSee('-orig.webp', false)->assertSee('name="cover_focus_y" min="0" max="100" step="5" value="20"', false);
    }

    public function test_gallery_images_can_be_added_and_removed(): void
    {
        $blog = Blog::create(['title' => ['en' => 'Gallery'], 'slug' => 'gallery']);
        $send = fn (array $data) => $this->actingAs($this->editor)->put(route('blogs.update', $blog), ['title' => 'Gallery', 'slug' => 'gallery', 'active' => '0', ...$data]);

        $send(['gallery' => [UploadedFile::fake()->image('a.jpg', 1200, 800), UploadedFile::fake()->image('b.jpg', 800, 1200)]])->assertSessionHasNoErrors();
        $images = $blog->images()->get();
        $this->assertCount(2, $images);
        Storage::disk('media')->assertExists($images[0]->path);

        $send(['remove_gallery' => [$images[0]->id], 'gallery' => [UploadedFile::fake()->image('c.jpg', 1000, 1000)]]);
        $left = $blog->images()->get();
        $this->assertCount(2, $left);
        $this->assertSame($images[1]->id, $left[0]->id); // sıra korunur, yeni sona
        Storage::disk('media')->assertMissing($images[0]->path);

        $this->delete(route('blogs.destroy', $blog));
        Storage::disk('media')->assertMissing($left[0]->path);
    }

    public function test_shop_products_can_be_linked_in_order(): void
    {
        $seller = \App\Models\ShopSeller::create(['name' => 'Atelier', 'contact_email' => 'a@b.test', 'active' => true]);
        $a = \App\Models\ShopProduct::create(['shop_seller_id' => $seller->id, 'name' => ['en' => 'Dress A'], 'slug' => 'dress-a']);
        $b = \App\Models\ShopProduct::create(['shop_seller_id' => $seller->id, 'name' => ['en' => 'Dress B'], 'slug' => 'dress-b']);
        $blog = Blog::create(['title' => ['en' => 'Shops'], 'slug' => 'shops']);

        $this->actingAs($this->editor)->get(route('blogs.edit', $blog))->assertOk()->assertSee('Dress A');
        $this->put(route('blogs.update', $blog), ['title' => 'Shops', 'slug' => 'shops', 'active' => '0', 'shop_product_ids' => [$b->id, $a->id]])->assertSessionHasNoErrors();
        $this->assertSame([$b->id, $a->id], $blog->shopProducts()->pluck('shop_products.id')->all());

        $this->put(route('blogs.update', $blog), ['title' => 'Shops', 'slug' => 'shops', 'active' => '0']);
        $this->assertSame(0, $blog->shopProducts()->count());
    }
}
