<?php

namespace Tests\Feature;

use App\Models\Blog;
use App\Models\Language;
use App\Models\Redirect;
use App\Models\User;
use App\Support\TranslationQueue;
use App\Support\TranslationTodo;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Once;
use Tests\TestCase;

/**
 * "Yönlendirildi / Arşiv": bilerek kaldırılıp adresi yönlendirilen taslaklar toplu yayına alınmaz, çeviri ve eksik
 * listelerine girmez; elle yayına alma onaylıdır ve yönlendirmeyi kaldırır.
 */
class RetiredBlogTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Blog $retired;

    private Blog $retiredLocalized;

    private Blog $draft;

    protected function setUp(): void
    {
        parent::setUp();
        foreach ([['en', 'English'], ['de', 'German']] as $i => [$code, $name]) {
            Language::create(['code' => $code, 'name' => $name, 'native_name' => $name, 'sort_order' => $i, 'active' => true]);
        }
        $this->admin = User::factory()->admin()->create();
        $make = fn ($slug, $active = false) => Blog::create(['slug' => $slug, 'title' => ['en' => ucfirst(str_replace('-', ' ', $slug))],
            'content' => ['en' => '<p>Text</p>'], 'active' => $active, 'cover_path' => 'blog/' . $slug . '.jpg']);

        $this->retired = $make('old-news');
        Redirect::point('/en/blog/old-news', '/en/blog/new-guide');
        // yalnızca Almanca adresi yönlendirilmiş
        $this->retiredLocalized = $make('merged-post');
        $this->retiredLocalized->forceFill(['slugs' => ['de' => 'zusammen-beitrag']])->saveQuietly();
        Redirect::point('/de/blog/zusammen-beitrag', '/de/blog/new-guide');
        $this->draft = $make('fresh-draft');
        $make('new-guide', true);
    }

    public function test_retired_drafts_are_excluded_from_ready_count_and_bulk_publish(): void
    {
        $this->assertEqualsCanonicalizing([$this->retired->id, $this->retiredLocalized->id], array_keys(Blog::retired()));

        $this->actingAs($this->admin)->get(route('blogs.index'))->assertOk()
            ->assertViewHas('draftWithCoverCount', 1)
            ->assertSee('Yönlendirildi')
            ->assertSee('/en/blog/new-guide')
            ->assertSee(route('blogs.unretire', $this->retired), false);

        $this->actingAs($this->admin)->patch(route('blogs.publish-with-cover'))->assertRedirect();
        $this->actingAs($this->admin)->patch(route('blogs.publish-all'))->assertRedirect();

        $this->assertTrue($this->draft->fresh()->active); // normal kapaklı taslak hâlâ yayına alınır
        $this->assertFalse($this->retired->fresh()->active);
        $this->assertFalse($this->retiredLocalized->fresh()->active);
    }

    public function test_toggle_does_not_silently_publish_retired_post(): void
    {
        $this->actingAs($this->admin)->patchJson(route('blogs.toggle', $this->retired))->assertStatus(422);
        $this->assertFalse($this->retired->fresh()->active);
    }

    public function test_manual_publish_with_confirmation_removes_redirect(): void
    {
        $this->actingAs($this->admin)->patch(route('blogs.unretire', $this->retired))->assertRedirect()->assertSessionHas('success');

        $this->assertTrue($this->retired->fresh()->active);
        $this->assertNull(Redirect::where('from_path', '/en/blog/old-news')->first());
        $this->assertNotNull(Redirect::where('from_path', '/de/blog/zusammen-beitrag')->first()); // başka yazınınki kalır
        $this->assertArrayNotHasKey($this->retired->id, Blog::retired());
    }

    public function test_retired_drafts_are_skipped_by_translation_todo_and_bulk_queue(): void
    {
        TranslationTodo::refresh(force: true);
        $ids = TranslationTodo::all()->where('type', 'blog')->pluck('id')->all();
        $this->assertContains($this->draft->id, $ids);
        $this->assertNotContains($this->retired->id, $ids);
        $this->assertNotContains($this->retiredLocalized->id, $ids);

        TranslationQueue::pushKeys(['blog:' . $this->retired->id, 'blog:' . $this->draft->id]);
        $this->assertSame(0, DB::table('translation_queue')->where('type', 'blog')->where('record_id', $this->retired->id)->count());
        $this->assertSame(1, DB::table('translation_queue')->where('type', 'blog')->where('record_id', $this->draft->id)->count());

        $this->artisan('translations:repair --sweep')->assertSuccessful();
        $this->assertSame(0, DB::table('translation_queue')->where('type', 'blog')->whereIn('record_id', [$this->retired->id, $this->retiredLocalized->id])->count());

        // yönlendirme silinince yazı yeniden çeviri listesine girer (artımlı yenileme)
        Redirect::where('from_path', '/en/blog/old-news')->first()->delete();
        $this->travel(5)->minutes();
        Once::flush();
        TranslationTodo::refresh();
        $this->assertContains($this->retired->id, TranslationTodo::all()->where('type', 'blog')->pluck('id')->all());
    }
}
