<?php

namespace Tests\Feature;

use App\Jobs\TranslateModel;
use App\Models\Activity;
use App\Models\City;
use App\Models\Country;
use App\Models\Faq;
use App\Models\Language;
use App\Services\Translation\GoogleTranslator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Fakes\FakeGoogleTranslator;
use Tests\TestCase;

/**
 * translations:repair (eski adı translations:requeue): jobs tablosundaki tekrarlı eski çeviri işleri yeni sıraya
 * (kayıt başına tek satır) taşınır, çevirisi eksik her kayıt bir kez sıraya girer; kaç kez çalışırsa çalışsın aynı sonuç.
 */
class RequeueTranslationsTest extends TestCase
{
    use RefreshDatabase;

    public function test_duplicate_legacy_jobs_become_one_row_per_record_and_repair_is_idempotent(): void
    {
        $this->app->instance(GoogleTranslator::class, new FakeGoogleTranslator());
        foreach ([['en', 'English'], ['de', 'German']] as $i => [$code, $name]) {
            Language::create(['code' => $code, 'name' => $name, 'native_name' => $name, 'sort_order' => $i, 'active' => true]);
        }
        $country = Country::create(['code' => 'TR', 'name' => 'Türkiye', 'slug' => 'turkiye', 'active' => true]);
        $city = City::create(['country_id' => $country->id, 'name' => 'Istanbul', 'slug' => 'istanbul', 'active' => true]);
        $activity = Activity::create(['city_id' => $city->id, 'slug' => 'tour', 'type' => 'product', 'name' => ['en' => 'Tour']]);
        $faq = Faq::create(['activity_id' => $activity->id, 'question' => ['en' => 'Open?'], 'answer' => ['en' => 'Yes.']]);
        $general = Faq::create(['question' => ['en' => 'Refund?'], 'answer' => ['en' => 'Yes.']]);

        // canlıdaki durum: aynı kayıtlar için onlarca eski iş (toplu + devam sırası), bir de "yeniden çevir" isteği
        $legacy = function (TranslateModel $job, string $queue) {
            DB::table('jobs')->insert(['queue' => $queue, 'attempts' => 0, 'available_at' => time(), 'created_at' => time(),
                'payload' => json_encode(['displayName' => TranslateModel::class, 'data' => ['commandName' => TranslateModel::class, 'command' => serialize($job)]])]);
        };
        foreach (range(1, 20) as $_) {
            $legacy(new TranslateModel($activity), 'bulk');
            $legacy(new TranslateModel($faq), 'bulk');
            $legacy(new TranslateModel($activity, ['de']), 'bulk-next');
        }
        $forced = new TranslateModel($general, ['de']);
        $forced->force = true;
        $legacy($forced, 'high');
        DB::table('jobs')->insert(['queue' => 'default', 'payload' => '{"displayName":"App\\\\Mail\\\\Welcome"}', 'attempts' => 0, 'available_at' => time(), 'created_at' => time()]);

        $this->artisan('translations:repair')->assertSuccessful()->expectsOutputToContain('Silinen eski / tekrarlı çeviri işi: 61');

        $this->assertSame(1, DB::table('jobs')->count()); // çeviri dışı iş dokunulmadı
        // (migration'ın eklediği rehber konuları da çevirisi eksik olduğu için sıraya girer; burada bizim kayıtlara bakılır)
        $rows = DB::table('translation_queue')->whereIn('type', ['activity', 'faq'])->orderBy('type')->get();
        $this->assertSame(['activity:' . $activity->id, 'faq:' . $general->id], $rows->map(fn ($r) => $r->type . ':' . $r->record_id)->all());
        $this->assertSame(['de'], json_decode($rows[1]->forced_locales, true)); // "yeniden çevir" korunur
        $this->assertSame(0, $rows[1]->priority); // öncelikli kalır

        // tekrar tekrar çalıştırmak bir şey değiştirmez
        $this->artisan('translations:repair')->assertSuccessful();
        $this->artisan('translations:requeue')->assertSuccessful();
        $before = DB::table('translation_queue')->count();
        $this->artisan('translations:repair')->assertSuccessful();
        $this->assertSame($before, DB::table('translation_queue')->count());
        $this->assertSame(2, DB::table('translation_queue')->whereIn('type', ['activity', 'faq'])->count());

        // işlenince sıra boşalır
        $this->artisan('translations:work --max-time=60')->assertSuccessful();
        $this->assertSame(0, DB::table('translation_queue')->count());
        $this->assertSame('[de] Open?', $faq->fresh()->getTranslation('question', 'de'));
    }
}
