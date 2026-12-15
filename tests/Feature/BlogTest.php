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
}
