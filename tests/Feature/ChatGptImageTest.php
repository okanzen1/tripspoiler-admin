<?php

namespace Tests\Feature;

use App\Models\Blog;
use App\Models\User;
use App\Support\QuickCover;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ChatGptImageTest extends TestCase
{
    use RefreshDatabase;

    public function test_script_saves_image_with_signed_url_only(): void
    {
        Storage::fake('media');
        $blog = Blog::create(['title' => ['en' => 'Munich tips'], 'slug' => 'munich-tips']);
        $image = fn () => ['image' => UploadedFile::fake()->image('c.jpg', 1600, 900)];

        // imzasız / bozuk imza: olmaz
        $this->post(route('chatgpt-image.store', ['blog', $blog->id]), $image(), ['Accept' => 'application/json'])->assertForbidden();
        $this->post(QuickCover::autoUrl('blog', $blog->id) . 'x', $image(), ['Accept' => 'application/json'])->assertForbidden();
        $this->assertNull($blog->fresh()->cover_path);

        // imzalı: giriş ve form anahtarı olmadan kaydeder
        $this->post(QuickCover::autoUrl('blog', $blog->id), $image(), ['Accept' => 'application/json'])->assertOk();
        $this->assertNotNull($blog->fresh()->cover_path);

        // panel durumu görür (giriş gerekir)
        $this->getJson(route('chatgpt-image.status', ['blog', $blog->id]))->assertUnauthorized();
        $this->actingAs(User::factory()->create())->getJson(route('chatgpt-image.status', ['blog', $blog->id]))
            ->assertOk()->assertJsonPath('url', QuickCover::url($blog->fresh()));
        $this->get(route('blogs.index'))->assertSee('data-auto-url', false);
    }

    public function test_attraction_quick_cover_and_all_missing_list(): void
    {
        Storage::fake('media');
        $country = \App\Models\Country::create(['name' => 'Turkey', 'slug' => 'turkey', 'code' => 'TR']);
        $istanbul = \App\Models\City::create(['country_id' => $country->id, 'name' => 'Istanbul', 'slug' => 'istanbul']);
        $athens = \App\Models\City::create(['country_id' => $country->id, 'name' => 'Athens', 'slug' => 'athens']);
        $topkapi = \App\Models\Attraction::create(['city_id' => $istanbul->id, 'slug' => 'topkapi', 'name' => ['en' => 'Topkapi Palace']]);
        \App\Models\Attraction::create(['city_id' => $athens->id, 'slug' => 'acropolis', 'name' => ['en' => 'Acropolis']]);
        $admin = User::factory()->admin()->create();

        // liste: satırda düğme yeri + kartta bütün şehirlerin resimsizleri (seçili şehir tek olsa da)
        $this->actingAs($admin)->get(route('attractions.index', ['city' => $istanbul->id]))->assertOk()
            ->assertSee('data-ai-row-slot', false)->assertSee('Topkapi Palace')->assertSee('Acropolis');

        // panelden yapıştır (giriş gerekir) ve betik (imzalı)
        $this->post(route('quick-cover.store', ['attraction', $topkapi->id]), ['image' => UploadedFile::fake()->image('c.jpg', 1600, 900)], ['Accept' => 'application/json'])
            ->assertOk()->assertJsonStructure(['url']);
        $this->assertNotNull($topkapi->fresh()->image_path);
        auth()->logout();
        $this->post(route('quick-cover.store', ['attraction', $topkapi->id]), ['image' => UploadedFile::fake()->image('c.jpg', 1600, 900)], ['Accept' => 'application/json'])->assertUnauthorized();
        $this->post(QuickCover::autoUrl('attraction', $topkapi->id), ['image' => UploadedFile::fake()->image('c.jpg', 1600, 900)], ['Accept' => 'application/json'])->assertOk();
    }

    public function test_saved_slot_is_marked_done_for_other_profiles(): void
    {
        Storage::fake('media');
        $blog = Blog::create(['title' => ['en' => 'Rome tips'], 'slug' => 'rome-tips']);
        $this->actingAs(User::factory()->create());
        $status = fn (int $slot) => $this->getJson(route('chatgpt-image.status', ['blog', $blog->id, 'slot' => $slot]))->json('slot_done');

        $this->assertFalse($status(3));
        $this->post(QuickCover::autoUrl('blog', $blog->id, 3), ['image' => UploadedFile::fake()->image('c.jpg', 1600, 900)], ['Accept' => 'application/json'])->assertOk();
        $this->assertTrue($status(3));
        $this->assertFalse($status(4));
        $this->assertNull($this->getJson(route('chatgpt-image.status', ['blog', $blog->id]))->json('slot_done'));
    }
}
