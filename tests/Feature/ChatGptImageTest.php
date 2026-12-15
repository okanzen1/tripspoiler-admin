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
}
