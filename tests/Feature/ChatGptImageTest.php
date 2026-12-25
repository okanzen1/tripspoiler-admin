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

    public function test_same_image_posted_twice_is_saved_once(): void
    {
        Storage::fake('media');
        $blog = Blog::create(['title' => ['en' => 'Munich tips'], 'slug' => 'munich-tips']);
        $file = UploadedFile::fake()->image('c.jpg', 1600, 900);
        $copy = tempnam(sys_get_temp_dir(), 'img');
        copy($file->getRealPath(), $copy);

        $first = $this->post(QuickCover::autoUrl('blog', $blog->id), ['image' => $file], ['Accept' => 'application/json'])->assertOk()->json('url');
        $logs = \Illuminate\Support\Facades\DB::table('image_generation_logs')->count();
        // betik cevabı alamayıp aynı resmi yeniden gönderdi: ikinci kez kaydedilmez, aynı cevap döner
        $again = new UploadedFile($copy, 'c.jpg', 'image/jpeg', null, true);
        $this->post(QuickCover::autoUrl('blog', $blog->id), ['image' => $again], ['Accept' => 'application/json'])->assertOk()->assertJsonPath('url', $first);
        $this->assertSame($logs, \Illuminate\Support\Facades\DB::table('image_generation_logs')->count());
        $this->assertSame($first, QuickCover::url($blog->fresh()));
    }

    public function test_alive_ping_is_cheap_and_needs_no_record_lookup(): void
    {
        $this->post(QuickCover::autoUrl('blog', 999999), ['alive' => '1'], ['Accept' => 'application/json'])->assertOk();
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

    public function test_profiles_share_work_per_slot(): void
    {
        Storage::fake('media');
        $blog = Blog::create(['title' => ['en' => 'Rome tips'], 'slug' => 'rome-tips']);
        $this->actingAs(User::factory()->create());
        $status = fn (int $slot, string $claim = '') => $this->getJson(route('chatgpt-image.status', ['blog', $blog->id, 'slot' => $slot] + ($claim ? ['claim' => $claim] : [])))->json();
        $post = fn (int $slot, array $data) => $this->post(QuickCover::autoUrl('blog', $blog->id, $slot), $data, ['Accept' => 'application/json'])->assertOk();

        // ilk soran profil alır, öbürü alamaz; başka resim yeri serbest
        $this->assertTrue($status(3, 'okan')['claimed']);
        $this->assertTrue($status(3, 'okan')['claimed']);
        $this->assertFalse($status(3, 'okan2')['claimed']);
        $this->assertTrue($status(4, 'okan2')['claimed']);

        // 4. yerin hatası / "buradayım"ı 3. yeri etkilemez
        $post(4, ['error' => 'rate limit']);
        $post(4, ['alive' => 'closed']);
        $this->assertNull($status(3)['error_at']);
        $this->assertFalse($status(3)['closed']);
        $this->assertNotNull($status(4)['error_at']);
        $this->assertTrue($status(4, 'okan3')['claimed']); // hata verince başka profil alabilir

        // 3. yere resim gelince sadece o yer "yapıldı" olur
        $this->assertSame('', $status(3)['url']);
        $post(3, ['image' => UploadedFile::fake()->image('c.jpg', 1600, 900)]);
        $this->assertTrue($status(3)['slot_done']);
        $this->assertNotSame('', $status(3)['url']);
        $this->assertFalse($status(5)['slot_done']);
        $this->assertSame('', $status(5)['url']);
        $this->assertNull($status(3, 'okan2')['error_at']);
        $this->assertTrue($status(3, 'okan2')['claimed']); // resim geldi: kilit kalktı (elle yeniden üretim olabilir)
    }
}
