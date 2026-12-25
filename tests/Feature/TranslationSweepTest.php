<?php

namespace Tests\Feature;

use App\Console\Commands\TranslationsRepair;
use App\Models\Blog;
use App\Models\Language;
use App\Services\Translation\GoogleTranslator;
use App\Support\TranslationTodo;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\Fakes\FakeGoogleTranslator;
use Tests\TestCase;

/**
 * Çeviri taraması artımlı (2026-12-25): zamanlayıcının taraması yalnızca son taramadan sonra değişen kayıtlara bakar,
 * günde bir (gece 04:xx) baştan tarar. "Çevirisi eksik" listesi de artımlı yenilenir.
 */
class TranslationSweepTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->app->instance(GoogleTranslator::class, new FakeGoogleTranslator());
        foreach ([['en', 'English'], ['de', 'German'], ['tr', 'Turkish']] as $i => [$code, $name]) {
            Language::create(['code' => $code, 'name' => $name, 'native_name' => $name, 'sort_order' => $i, 'active' => true]);
        }
        // göçlerin eklediği hazır kayıtlar (ana sayfa yazıları…) gerçek saatle yazılır: test saati onlardan sonra
        Carbon::setTestNow('2030-01-10 10:00:00');
    }

    private function queued(): array
    {
        // yalnızca bu testin blogları (göçlerin eklediği hazır kayıtlar da ilk tam taramada sıraya girer)
        return DB::table('translation_queue')->where('type', 'blog')->orderBy('id')->get()->map(fn ($r) => $r->type . ':' . $r->record_id)->all();
    }

    public function test_sweep_is_full_once_then_only_looks_at_changed_records(): void
    {
        $a = Blog::create(['slug' => 'rome', 'title' => ['en' => 'Rome tips']]);
        $b = Blog::create(['slug' => 'paris', 'title' => ['en' => 'Paris tips']]);
        $this->travel(10)->minutes();

        // ilk tarama: daha önce tam tarama yok → baştan, ikisi de sıraya
        $this->artisan('translations:repair --sweep')->expectsOutputToContain('Tam tarama')->assertSuccessful();
        $this->assertEqualsCanonicalizing(["blog:{$a->id}", "blog:{$b->id}"], $this->queued());

        // sıra boşaltıldı (ör. elle silindi); hiçbir şey değişmedi → artımlı tarama kimseyi geri koymaz
        DB::table('translation_queue')->delete();
        $this->travel(1)->hours();
        $this->artisan('translations:repair --sweep')->expectsOutputToContain('Artımlı tarama: değişen 0 kayıt')->assertSuccessful();
        $this->assertSame([], $this->queued());

        // bir blog değişti → yalnızca o
        $this->travel(1)->hours();
        $a->update(['title' => ['en' => 'Rome travel tips']]);
        $this->travel(5)->minutes();
        $this->artisan('translations:repair --sweep')->expectsOutputToContain('Artımlı tarama')->assertSuccessful();
        $this->assertSame(["blog:{$a->id}"], $this->queued());
    }

    public function test_full_sweep_runs_daily_at_quiet_hour_and_on_demand(): void
    {
        $a = Blog::create(['slug' => 'rome', 'title' => ['en' => 'Rome tips']]);
        $this->artisan('translations:repair --sweep')->assertSuccessful(); // tam
        DB::table('translation_queue')->delete();

        // --full: hemen baştan
        $this->travel(1)->hours();
        $this->artisan('translations:repair --sweep --full')->expectsOutputToContain('Tam tarama')->assertSuccessful();
        $this->assertSame(["blog:{$a->id}"], $this->queued());
        DB::table('translation_queue')->delete();

        // ertesi gece 04:20: son tam tarama 12 saatten eski → baştan
        Carbon::setTestNow('2030-01-11 04:20:00');
        $this->artisan('translations:repair --sweep')->expectsOutputToContain('Tam tarama')->assertSuccessful();
        $this->assertSame(["blog:{$a->id}"], $this->queued());
        $this->assertSame(now()->getTimestamp(), Cache::get(TranslationsRepair::LAST_FULL));
    }

    public function test_manual_repair_still_does_everything(): void
    {
        $a = Blog::create(['slug' => 'rome', 'title' => ['en' => 'Rome tips']]);
        $this->artisan('translations:repair --sweep')->assertSuccessful();
        DB::table('translation_queue')->delete();
        $this->travel(10)->minutes();

        $this->artisan('translations:repair')->expectsOutputToContain('Çevirisi eksik / yarım kayıt:')->assertSuccessful();
        $this->assertSame(["blog:{$a->id}"], $this->queued());
    }

    public function test_todo_list_refreshes_only_changed_records(): void
    {
        $a = Blog::create(['slug' => 'rome', 'title' => ['en' => 'Rome tips']]);
        $b = Blog::create(['slug' => 'paris', 'title' => ['en' => 'Paris tips']]);
        $current = [
            ['type' => 'blog', 'id' => $a->id, 'url' => 'x', 'title' => 'eski başlık', 'locales' => 2, 'missing' => ['de', 'tr'], 'parent' => null],
            ['type' => 'blog', 'id' => $b->id, 'url' => 'x', 'title' => 'dokunulmaz', 'locales' => 2, 'missing' => ['de', 'tr'], 'parent' => null],
            ['type' => 'blog', 'id' => 999, 'url' => 'x', 'title' => 'silinmiş', 'locales' => 2, 'missing' => ['de', 'tr'], 'parent' => null],
        ];
        $this->travel(1)->hours();
        $since = now()->getTimestamp();
        $this->travel(5)->minutes();
        $a->update(['title' => ['en' => 'Rome travel tips']]);

        $items = collect(TranslationTodo::incremental($current, $since))->keyBy('id');

        $this->assertSame('dokunulmaz', $items[$b->id]['title']); // değişmeyen kayıt yeniden hesaplanmadı
        $this->assertNotSame('eski başlık', $items[$a->id]['title']); // değişen yeniden hesaplandı
        $this->assertFalse($items->has(999)); // silinen listeden çıktı
        $this->assertCount(2, $items);
    }
}
