<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Jobs\TranslateModel;
use App\Models\Activity;
use App\Models\City;
use App\Models\Country;
use App\Models\Language;
use App\Models\Redirect;
use App\Models\TranslationState;
use App\Models\User;
use App\Services\Translation\GoogleTranslator;
use App\Services\Translation\ModelTranslator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\Fakes\FakeGoogleTranslator;
use Tests\TestCase;

class TranslationTest extends TestCase
{
    use RefreshDatabase;

    private Activity $activity;

    private FakeGoogleTranslator $google;

    protected function setUp(): void
    {
        parent::setUp();

        $this->google = new FakeGoogleTranslator();
        $this->app->instance(GoogleTranslator::class, $this->google);

        foreach ([['en', 'English'], ['de', 'German'], ['tr', 'Turkish'], ['ja', 'Japanese']] as $i => [$code, $name]) {
            Language::create(['code' => $code, 'name' => $name, 'native_name' => $name, 'sort_order' => $i, 'active' => $code !== 'ja']);
        }
        $country = Country::create(['code' => 'TR', 'name' => 'Türkiye', 'slug' => 'turkiye', 'active' => true]);
        $city = City::create(['country_id' => $country->id, 'name' => 'Istanbul', 'slug' => 'istanbul', 'active' => true]);
        $this->activity = Activity::create([
            'city_id' => $city->id, 'slug' => 'hagia-sophia', 'type' => 'product',
            'name' => ['en' => 'Hagia Sophia', 'de' => 'Alte Übersetzung'],
            'description' => ['en' => '<h2>About</h2><p>Great <strong>tour</strong> &amp; <a href="https://x.com/a?b=1&amp;c=2">more</a></p><p><img src="/m.webp" alt=""></p>'],
        ]);
    }

    public function test_translating_activity_also_translates_its_faqs_and_todo_lists_them(): void
    {
        $translator = app(ModelTranslator::class);
        $translator->translate($this->activity); // aktivite güncel
        $faq = \App\Models\Faq::create(['activity_id' => $this->activity->id, 'question' => ['en' => 'Open?'], 'answer' => ['en' => 'Yes.']]);
        \App\Support\TranslationTodo::forget();

        // aktivite kendisi güncel ama SSS'si değil: çubuk eksik gösterir, panelde sayılır
        $this->assertSame([], $translator->pending($this->activity));
        $this->assertSame(['de', 'tr'], $translator->fullPending($this->activity));
        $this->assertTrue(\App\Support\TranslationTodo::has('activity', $this->activity->id));
        $this->assertSame(1, \App\Support\TranslationTodo::area('faqs'));

        $before = $this->activity->fresh()->getTranslation('name', 'de');
        $translator->translate($this->activity->fresh());

        $this->assertSame('[tr] Open?', $faq->fresh()->getTranslation('question', 'tr'));
        $this->assertSame([], $translator->fullPending($this->activity->fresh()));
        $this->assertSame($before, $this->activity->fresh()->getTranslation('name', 'de')); // aktivite yeniden çevrilmedi
        $this->assertFalse(\App\Support\TranslationTodo::has('activity', $this->activity->id));
        $this->assertSame(0, \App\Support\TranslationTodo::count("activity", "faq"));
    }

    public function test_queued_job_skips_languages_already_translated_by_another_job(): void
    {
        $faq = \App\Models\Faq::create(['activity_id' => $this->activity->id, 'question' => ['en' => 'Open?'], 'answer' => ['en' => 'Yes.']]);
        // toplu çeviri: aktivite ve sorusu ayrı ayrı sıraya alınsa da soru aktivitenin satırına katlanır (tek satır)
        \App\Support\TranslationQueue::push($faq);
        \App\Support\TranslationQueue::push($this->activity);
        $this->assertSame(1, \Illuminate\Support\Facades\DB::table('translation_queue')->count());

        $this->artisan('translations:work')->assertSuccessful();
        $sent = collect($this->google->requests)->pluck('text')->implode("\n");
        $this->assertSame(2, substr_count($sent, 'Open?')); // de + tr, birer kez (iki kez çevrilmedi)
        $this->assertSame('[tr] Open?', $faq->fresh()->getTranslation('question', 'tr'));
        $this->assertSame(0, \Illuminate\Support\Facades\DB::table('translation_queue')->count());
    }
    public function test_bulk_job_translates_one_record_language_by_language_before_the_next(): void
    {
        \Illuminate\Support\Facades\Queue::fake();
        \App\Support\TranslationQueue::push($this->activity);
        $this->artisan('translations:work')->assertSuccessful();

        // iki dil de bu turda çevrildi, jobs tablosuna iş eklenmedi; her dilde kaydın bütün alanları TEK istekte
        $this->assertSame(['de', 'tr'], array_values(array_unique(array_column($this->google->requests, 'locale'))));
        $this->assertCount(2, $this->google->requests);
        \Illuminate\Support\Facades\Queue::assertNothingPushed();
        $this->assertSame([], app(ModelTranslator::class)->fullPending($this->activity->fresh()));
    }
    public function test_finished_queue_translation_shows_on_background_jobs_page(): void
    {
        \App\Support\TranslationQueue::push($this->activity);
        $this->artisan('translations:work')->assertSuccessful();

        $this->assertSame('TR', \App\Support\RecentTranslations::all()[0]['locales']);
        $this->actingAs(\App\Models\User::factory()->admin()->create())
            ->get(route('queue.index'))->assertOk()
            ->assertSee('Son çevrilenler')
            ->assertSee('Çeviri sırası')
            ->assertSee(\App\Support\ActivityLogger::label($this->activity));
    }
    public function test_stuck_running_job_is_marked_and_can_be_removed(): void
    {
        $id = \Illuminate\Support\Facades\DB::table('jobs')->insertGetId(['queue' => 'default', 'payload' => '{}', 'attempts' => 2,
            'reserved_at' => now()->subHours(7)->timestamp, 'available_at' => now()->subHours(7)->timestamp, 'created_at' => now()->subHours(7)->timestamp]);
        $admin = \App\Models\User::factory()->admin()->create();

        $this->actingAs($admin)->get(route('queue.index'))->assertSee('Takıldı')->assertSee(route('queue.destroy', $id));
        $this->actingAs($admin)->delete(route('queue.destroy', $id));
        $this->assertDatabaseMissing('jobs', ['id' => $id]);
    }

    public function test_pending_only_job_does_not_force_retranslation(): void
    {
        app(ModelTranslator::class)->translate($this->activity, ['tr']);
        $this->google->requests = [];
        // "eksikleri çevir" (dil verilmeden): güncel olan tr tekrar çevrilmez, sadece eskimiş de
        \App\Support\TranslationQueue::push($this->activity->fresh());
        $this->artisan('translations:work')->assertSuccessful();
        $this->assertSame(['de'], array_values(array_unique(array_column($this->google->requests, 'locale'))));
    }
    public function test_panel_translation_runs_language_by_language_in_the_queue_when_cron_is_alive(): void
    {
        $admin = \App\Models\User::factory()->admin()->create();
        \App\Models\Faq::create(['activity_id' => $this->activity->id, 'question' => ['en' => 'Open?'], 'answer' => ['en' => 'Yes.']]);
        \Illuminate\Support\Facades\Cache::forever('scheduler:last_run', time()); // zamanlayıcı çalışıyor

        // sync kuyruk: zincir hemen işlenir; diller sırayla (de, sonra tr), SSS'ler de
        $this->actingAs($admin)
            ->postJson(route('translations.translate', ['activity', $this->activity->id]), ['all' => 1])
            ->assertOk()->assertJsonPath('job.key', 'activity:' . $this->activity->id);

        $locales = array_values(array_unique(array_column($this->google->requests, 'locale')));
        $this->assertSame(['de', 'tr'], $locales);
        $this->assertSame('[tr] Open?', $this->activity->faqs()->first()->getTranslation('question', 'tr'));
        $job = \App\Support\TranslationJobs::get('activity:' . $this->activity->id);
        $this->assertSame('done', $job['status']);
        $this->assertSame(2, $job['done']);
    }

    public function test_todo_box_queues_all_listed_records(): void
    {
        $admin = \App\Models\User::factory()->admin()->create();
        $faq = \App\Models\Faq::create(['question' => ['en' => 'Open?'], 'answer' => ['en' => 'Yes.']]);
        \Illuminate\Support\Facades\Queue::fake();
        $rows = fn () => \Illuminate\Support\Facades\DB::table('translation_queue')->orderBy('id')->get()->map(fn ($r) => $r->type . ':' . $r->record_id)->all();

        $this->actingAs($admin)->get(route('faqs.index'))->assertSee(route('translations.list'), false)->assertSee('Open?');
        // form kayıtları tek tek göndermez (on binlerce olunca istek reddediliyordu), sadece kapsamı
        $this->actingAs($admin)->get(route('faqs.index'))->assertDontSee('name="items[]"', false)->assertSee('name="types[]" value="faq"', false);
        $this->actingAs($admin)->post(route('translations.list'), ['types' => ['faq']])->assertSessionHas('success');
        $this->assertSame(['faq:' . $faq->id], $rows());

        // kapsam verilmezse (Diller ve çeviri sayfası) bütün eksikler
        $this->actingAs($admin)->post(route('translations.list'))->assertSessionHas('success');
        $this->assertContains('activity:' . $this->activity->id, $rows());

        // çok kayıt (canlıda 24.000+): istekte, hızlı; jobs tablosuna iş yazılmaz
        foreach (range(1, 301) as $i) {
            \App\Models\Faq::create(['question' => ['en' => "Q{$i}?"], 'answer' => ['en' => 'A.']]);
        }
        \App\Support\TranslationTodo::refresh(force: true);
        \Illuminate\Support\Once::flush();
        $this->actingAs($admin)->post(route('translations.list'), ['types' => ['faq']])->assertSessionHas('success');
        $this->assertCount(302, array_filter($rows(), fn ($key) => str_starts_with($key, 'faq:'))); // her soru bir kez
        \Illuminate\Support\Facades\Queue::assertNothingPushed();
    }
    public function test_translates_missing_and_stale_languages_keeping_html_and_slug(): void
    {
        $translator = app(ModelTranslator::class);
        $this->assertSame(['de' => 'stale', 'tr' => 'missing'], $translator->status($this->activity)); // ja kapalı

        $this->assertSame(['de', 'tr'], $translator->translate($this->activity));

        $this->activity->refresh();
        $this->assertSame('[de] Hagia Sophia', $this->activity->getTranslation('name', 'de'));
        $this->assertSame(
            '<h2>[tr] About</h2><p>[tr] Great <strong>tour</strong> &amp; <a href="https://x.com/a?b=1&amp;c=2">more</a></p><p><img src="/m.webp" alt=""></p>',
            $this->activity->getTranslation('description', 'tr'),
        );
        $this->assertSame('hagia-sophia', $this->activity->slug);
        $this->assertSame(['de' => 'ok', 'tr' => 'ok'], $translator->status($this->activity));

        // Link adresi ve görsel çeviriye hiç gitmez
        $sent = collect($this->google->requests)->pluck('text')->implode("\n");
        $this->assertStringNotContainsString('x.com', $sent);
        $this->assertStringNotContainsString('m.webp', $sent);

        // İngilizce değişince çeviriler eskir
        $this->activity->setTranslation('name', 'en', 'Hagia Sophia Tour')->save();
        $this->assertSame(['de' => 'stale', 'tr' => 'stale'], $translator->status($this->activity->fresh()));
    }

    public function test_one_language_or_all_languages_from_the_record_page(): void
    {
        $editor = User::factory()->create();
        $url = route('translations.translate', ['activity', $this->activity->id]);

        $this->actingAs($editor)->from(route('activities.edit', $this->activity))->post($url, ['locale' => 'tr'])
            ->assertRedirect(route('activities.edit', $this->activity))->assertSessionHas('success');
        $this->assertSame(['tr'], TranslationState::pluck('locale')->all());
        $this->assertSame('Alte Übersetzung', $this->activity->fresh()->getTranslation('name', 'de')); // diğer dile dokunulmadı

        $this->actingAs($editor)->post($url)->assertSessionHas('success'); // eksikler: sadece de
        $this->assertEqualsCanonicalizing(['tr', 'de'], TranslationState::pluck('locale')->all());

        $this->google->requests = [];
        $this->actingAs($editor)->post($url, ['all' => 1])->assertSessionHas('success'); // hepsi yeniden
        $this->assertEqualsCanonicalizing(['de', 'tr'], collect($this->google->requests)->pluck('locale')->unique()->all());

        $this->actingAs($editor)->post($url, ['locale' => 'ja'])->assertSessionHasErrors('locale'); // kapalı dil
    }

    public function test_failed_translation_notifies_the_person_who_started_it(): void
    {
        $editor = User::factory()->create();
        $other = User::factory()->create();
        $this->actingAs($editor);
        \App\Support\TranslationJobs::start('activity:' . $this->activity->id, 'Hagia', '/x', ['de']);

        (new \App\Jobs\TranslateLocale('activity', $this->activity->id, 'de', 'activity:' . $this->activity->id, false))->failed(new \RuntimeException('Google yok'));

        $this->assertSame('failed', \App\Support\TranslationJobs::get('activity:' . $this->activity->id)['status']);
        $this->assertSame(1, $editor->unreadNotifications()->count());
        $this->assertSame('translation_failed', $editor->notifications()->first()->data['kind']);
        $this->assertSame(0, $other->notifications()->count()); // sadece başlatana
        $this->assertSame(0, TranslationState::count());
    }

    public function test_changing_slug_redirects_old_address_in_every_active_language(): void
    {
        $this->activity->update(['slug' => 'hagia-sophia-tickets']);
        $this->activity->update(['slug' => 'hagia-sophia-skip-the-line']);

        $this->assertSame('/de/activities/hagia-sophia-skip-the-line', Redirect::where('from_path', '/de/activities/hagia-sophia')->value('to_path')); // zincir yok
        $this->assertSame('/en/activities/hagia-sophia-skip-the-line', Redirect::where('from_path', '/en/activities/hagia-sophia-tickets')->value('to_path'));
        $this->assertFalse(Redirect::where('from_path', 'like', '/ja/%')->exists()); // kapalı dil

        // Eski slug'a geri dönülürse o adrese giden yönlendirme kalkar
        $this->activity->update(['slug' => 'hagia-sophia']);
        $this->assertFalse(Redirect::where('from_path', '/de/activities/hagia-sophia')->exists());

        // Çok baytlı (eski çevrilmiş) adresler bozulmaz
        Redirect::point('https://tripspoiler.com/zh/activities/%E5%AF%BC%E6%B8%B8?x=1', '/zh/activities/hagia-sophia');
        $this->assertTrue(Redirect::where('from_path', '/zh/activities/导游')->exists());
    }

    public function test_settings_page_bulk_by_language_and_toggle(): void
    {
        Queue::fake();
        $admin = User::factory()->create(['role' => Role::Admin]);

        $this->actingAs($admin)->get(route('translations.index'))->assertOk()->assertSee('German')
            ->assertSee(__(':count kayıt bekliyor', ['count' => 1]))->assertSee('Çeviri sırası');

        // tek dil seçilse de kayıt sıraya bir kez girer (eksik bütün dilleri çevrilir)
        $this->actingAs($admin)->post(route('translations.all'), ['locale' => 'tr'])->assertSessionHas('success');
        $this->actingAs($admin)->post(route('translations.all'))->assertSessionHas('success');
        $this->assertSame(1, \Illuminate\Support\Facades\DB::table('translation_queue')->where('type', 'activity')->where('record_id', $this->activity->id)->count());
        Queue::assertNothingPushed();

        $de = Language::where('code', 'de')->first();
        $this->actingAs($admin)->patchJson(route('languages.toggle', $de))->assertJson(['active' => false]);
        $this->actingAs($admin)->patchJson(route('languages.toggle', Language::where('code', 'en')->first()))->assertStatus(422);

        $this->actingAs(User::factory()->create())->get(route('translations.index'))->assertRedirect(route("analytics.index"));
    }
    public function test_translation_can_be_viewed_and_corrected_by_hand(): void
    {
        $editor = User::factory()->create();
        $url = route('translations.edit', ['activity', $this->activity->id, 'de']);

        $this->actingAs($editor)->get($url)->assertOk()
            ->assertSee('Alte Übersetzung')       // Almancası
            ->assertSee('Hagia Sophia')           // yanında İngilizcesi
            ->assertSee(route('activities.edit', $this->activity), false);

        $this->actingAs($editor)->from($url)->put($url, ['fields' => [
            'name' => ' Hagia Sophia Ticket ',
            'description' => '<p>Tolle <strong>Tour</strong></p><script>x()</script>',
        ]])->assertRedirect($url)->assertSessionHas('success');

        $this->activity->refresh();
        $this->assertSame('Hagia Sophia Ticket', $this->activity->getTranslation('name', 'de'));
        $this->assertSame('<p>Tolle <strong>Tour</strong></p>', $this->activity->getTranslation('description', 'de'));
        $this->assertSame('Hagia Sophia', $this->activity->getTranslation('name', 'en')); // İngilizceye dokunulmaz
        $this->assertSame('ok', app(ModelTranslator::class)->status($this->activity)['de']); // elle düzeltilen güncel sayılır
        $this->assertSame([], $this->google->requests);

        $this->actingAs($editor)->get(route('translations.edit', ['activity', $this->activity->id, 'ja']))->assertNotFound(); // kapalı dil
        $this->actingAs($editor)->get(route('translations.edit', ['activity', $this->activity->id, 'en']))->assertNotFound(); // kaynak dil
    }

    public function test_multiline_text_keeps_line_breaks_and_bullets(): void
    {
        $text = "We only collect:\n- Contact form: your name.\n\n- Reviews: your rating.\nThat is all.";
        $out = $this->google->translate([$text], 'tr')[0];

        $this->assertSame("[tr] We only collect:\n- [tr] Contact form: your name.\n\n- [tr] Reviews: your rating.\n[tr] That is all.", $out);
        $this->assertCount(1, $this->google->requests); // satırlar tek istekte
    }

    public function test_page_content_can_be_retranslated_when_up_to_date(): void
    {
        $this->seed(\Database\Seeders\PageSeeder::class);
        $page = \App\Models\Page::where('key', 'privacy')->firstOrFail();
        $record = \App\Models\SectionText::for('privacy_summary');
        $record->setTranslation('title', 'en', 'In short');
        $record->setTranslation('description', 'en', "One.\nTwo.");
        $record->save();
        $admin = \App\Models\User::factory()->admin()->create();

        $this->actingAs($admin)->post(route('pages.content.translate', [$page, 'privacy_summary']))->assertRedirect();
        $this->assertSame("[tr] One.\n[tr] Two.", $record->fresh()->getTranslation('description', 'tr'));

        // Elle bozulmuş ama "güncel" görünen çeviri: all=1 baştan çevirir
        $record->refresh()->setTranslation('description', 'tr', 'Tek paragraf')->saveQuietly();
        $this->actingAs($admin)->post(route('pages.content.translate', [$page, 'privacy_summary']))->assertSessionHas('success', 'Tüm çeviriler zaten güncel.');
        $this->actingAs($admin)->post(route('pages.content.translate', [$page, 'privacy_summary']), ['all' => 1])->assertRedirect();
        $this->assertSame("[tr] One.\n[tr] Two.", $record->fresh()->getTranslation('description', 'tr'));
    }

    public function test_queued_records_are_not_listed_as_missing_but_as_in_queue(): void
    {
        \App\Support\TranslationTodo::forget();
        $this->assertTrue(\App\Support\TranslationTodo::has('activity', $this->activity->id));

        // toplu çeviri sırasında (henüz işlenmedi): listede "eksik" değil "sırada"
        \App\Support\TranslationQueue::push($this->activity);
        \Illuminate\Support\Once::flush();
        \App\Support\TranslationTodo::forget();

        $this->assertFalse(\App\Support\TranslationTodo::has('activity', $this->activity->id));
        $this->assertTrue(\App\Support\TranslationTodo::inQueue('activity', $this->activity->id));
        $this->assertSame(0, \App\Support\TranslationTodo::area('activities'));

        $this->actingAs(User::factory()->create(['role' => Role::Admin]))
            ->get(route('activities.index'))->assertOk()
            ->assertSee('kayıt çeviri sırasında')->assertDontSee('Tümünü sırayla çevir');
    }
}
