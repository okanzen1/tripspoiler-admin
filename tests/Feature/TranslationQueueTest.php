<?php

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\Blog;
use App\Models\City;
use App\Models\Country;
use App\Models\Faq;
use App\Models\Language;
use App\Models\User;
use App\Services\Translation\GoogleTranslator;
use App\Services\Translation\ModelTranslator;
use App\Support\GoogleThrottled;
use App\Support\TranslationQueue;
use App\Support\TranslationThrottle;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Once;
use Tests\Fakes\FakeGoogleTranslator;
use Tests\TestCase;

/**
 * Çeviri sırası (App\Support\TranslationQueue + translations:work): kayıt başına tek satır, sınırlı iş, Google engelinde
 * devre kesici, sitenin kuralıyla aynı "tamam" kararı ve panel durumu.
 */
class TranslationQueueTest extends TestCase
{
    use RefreshDatabase;

    private FakeGoogleTranslator $google;

    private Activity $activity;

    protected function setUp(): void
    {
        parent::setUp();
        $this->google = new FakeGoogleTranslator();
        $this->app->instance(GoogleTranslator::class, $this->google);
        foreach ([['en', 'English'], ['de', 'German'], ['tr', 'Turkish'], ['fr', 'French']] as $i => [$code, $name]) {
            Language::create(['code' => $code, 'name' => $name, 'native_name' => $name, 'sort_order' => $i, 'active' => true]);
        }
        $country = Country::create(['code' => 'IT', 'name' => 'Italy', 'slug' => 'italy', 'active' => true]);
        $city = City::create(['country_id' => $country->id, 'name' => 'Rome', 'slug' => 'rome', 'active' => true]);
        $this->activity = Activity::create(['city_id' => $city->id, 'slug' => 'colosseum', 'type' => 'product',
            'name' => ['en' => 'Colosseum tour'], 'description' => ['en' => '<p>See the <strong>arena</strong> floor.</p>']]);
        TranslationThrottle::reset();
    }

    private function rows(string $type, int $id): int
    {
        return DB::table('translation_queue')->where('type', $type)->where('record_id', $id)->count();
    }

    /** Bir kayıt için jobs tablosundaki çeviri işi sayısı (eski sistem buraya yazıyordu) */
    private function legacyJobs(): int
    {
        return DB::table('jobs')->where('payload', 'like', '%Translate%')->count();
    }

    public function test_pressing_bulk_translate_five_times_queues_each_record_once(): void
    {
        $admin = User::factory()->admin()->create();
        $faqs = collect(range(1, 3))->map(fn ($i) => Faq::create(['activity_id' => $this->activity->id, 'question' => ['en' => "Q{$i}?"], 'answer' => ['en' => 'A.']]));
        $blog = Blog::create(['slug' => 'rome-tips', 'title' => ['en' => 'Rome tips']]);

        foreach (range(1, 5) as $_) {
            $this->actingAs($admin)->post(route('translations.list'))->assertSessionHas('success');
            $this->actingAs($admin)->post(route('translations.all'))->assertSessionHas('success');
            $this->actingAs($admin)->post(route('translations.list'), ['types' => ['faq']]);
            Once::flush();
        }

        $this->assertSame(1, $this->rows('activity', $this->activity->id));
        $this->assertSame(1, $this->rows('blog', $blog->id));
        $this->assertSame(0, DB::table('translation_queue')->where('type', 'faq')->count()); // SSS'ler aktivitesiyle
        $this->assertSame(0, $this->legacyJobs());
        $this->assertSame(DB::table('translation_queue')->count(), DB::table('translation_queue')->distinct()->count(DB::raw("type || ':' || record_id")));
    }

    /**
     * Canlıdaki döngü: kayıt sıradayken (sıra saatler sürüyor) her şey onu yeniden sıraya alıyordu. Eski sistemde aynı
     * senaryo aynı SSS için 2 iş üretiyordu (1 saatlik "zaten sırada" kilidi düştü, liste ilk 5.000 işe bakıyordu).
     * Şimdi kayıt sırada kaldığı sürece ne yapılırsa yapılsın satır bir tane, jobs tablosuna iş yazılmaz.
     */
    public function test_record_waiting_in_a_long_queue_is_never_queued_twice(): void
    {
        $admin = User::factory()->admin()->create();
        $faq = Faq::create(['question' => ['en' => 'Open?'], 'answer' => ['en' => 'Yes.']]);
        // önde 6.000 kayıt bekliyor (canlıda ~25.000 iş vardı)
        $now = now();
        foreach (array_chunk(range(1, 6000), 500) as $chunk) {
            DB::table('translation_queue')->insert(array_map(fn ($i) => ['type' => 'page', 'record_id' => 100000 + $i, 'priority' => 2, 'status' => 'pending',
                'attempts' => 0, 'available_at' => $now, 'created_at' => $now, 'updated_at' => $now], $chunk));
        }

        $this->actingAs($admin)->post(route('translations.list'), ['types' => ['faq']]);
        $this->assertSame(1, $this->rows('faq', $faq->id));

        foreach ([61, 120, 600] as $minutes) {
            $this->travel($minutes)->minutes();
            Once::flush();
            TranslationQueue::forgetKeys();
            \App\Support\TranslationTodo::refresh(force: true);
            $this->assertTrue(\App\Support\TranslationTodo::inQueue('faq', $faq->id)); // liste "sırada" görür (5.000 sınırı yok)
            // düğme, Diller sayfası, 10 dakikalık tarama, Claude'un çeviri aracı, eski iş: hepsi aynı satıra düşer
            $this->actingAs($admin)->post(route('translations.list'), ['types' => ['faq']]);
            $this->actingAs($admin)->post(route('translations.all'));
            $this->artisan('translations:repair --sweep')->assertSuccessful();
            TranslationQueue::push($faq, TranslationQueue::HIGH);
            (new \App\Jobs\TranslateModel($faq))->handle(app(ModelTranslator::class));
            $this->assertSame(1, $this->rows('faq', $faq->id));
            $this->assertSame(0, $this->legacyJobs());
        }
    }

    public function test_worker_step_by_step_creates_no_extra_work_for_one_record(): void
    {
        // her istek 0,6 sn sürsün: --max-time=1 ile her dakika ancak 1–2 dil biter (bütçe dolar, kayıt sonraki dakikaya kalır)
        $this->google = new class extends FakeGoogleTranslator {
            protected function request(string $text, string $locale): string
            {
                usleep(600_000);

                return parent::request($text, $locale);
            }
        };
        $this->app->instance(GoogleTranslator::class, $this->google);
        Faq::create(['activity_id' => $this->activity->id, 'question' => ['en' => 'Open?'], 'answer' => ['en' => 'Yes.']]);
        TranslationQueue::push($this->activity);

        $runs = 0;
        while ($this->rows('activity', $this->activity->id) && $runs < 10) {
            $this->artisan('translations:work --max-time=1')->assertSuccessful();
            $runs++;
            // her adımdan sonra kayıt hâlâ en fazla bir satır, iş tablosu boş
            $this->assertLessThanOrEqual(1, $this->rows('activity', $this->activity->id));
            $this->assertSame(0, DB::table('jobs')->count());
            $this->artisan('translations:repair --sweep');
            $this->assertLessThanOrEqual(1, $this->rows('activity', $this->activity->id));
            DB::table('translation_queue')->where('type', '!=', 'activity')->delete(); // taramanın eklediği başka kayıtlar (rehber konuları)
        }

        $this->assertGreaterThan(1, $runs); // gerçekten parça parça ilerledi
        $this->assertSame(0, $this->rows('activity', $this->activity->id));
        $this->assertSame([], app(ModelTranslator::class)->fullPending($this->activity->fresh()));
        // her dil tam bir kez çevrildi (aynı dile ikinci kez gidilmedi)
        $this->assertSame(['de', 'tr', 'fr'], array_values(array_unique(array_column($this->google->requests, 'locale'))));
        $this->assertCount(3, $this->google->requests);
    }

    public function test_forced_retranslate_still_forces_and_jumps_ahead(): void
    {
        $translator = app(ModelTranslator::class);
        $translator->translate($this->activity);
        $this->assertSame([], $translator->fullPending($this->activity->fresh()));
        // elle bozulmuş ama "güncel" görünen çeviri
        $this->activity->fresh()->setTranslation('name', 'tr', 'Bozuk çeviri')->saveQuietly();

        // toplu sırada bekleyen başka kayıt + bu kayıt (önce toplu, sonra "yeniden çevir tr")
        $blog = Blog::create(['slug' => 'b', 'title' => ['en' => 'Blog']]);
        TranslationQueue::push($blog);
        TranslationQueue::push($this->activity);
        TranslationQueue::push($this->activity, TranslationQueue::HIGH, ['tr']);
        $row = DB::table('translation_queue')->where('type', 'activity')->first();
        $this->assertSame(TranslationQueue::HIGH, (int) $row->priority);
        $this->assertSame(['tr'], json_decode($row->forced_locales, true));

        $this->google->requests = [];
        $this->artisan('translations:work --limit=1')->assertSuccessful();

        // önce bu kayıt (öncelikli) ve yalnızca zorlanan dil; güncel de / fr'ye dokunulmadı
        $this->assertSame('[tr] Colosseum tour', $this->activity->fresh()->getTranslation('name', 'tr'));
        $this->assertSame(['tr'], array_values(array_unique(array_column($this->google->requests, 'locale'))));
        $this->assertSame(1, $this->rows('blog', $blog->id));
        $this->assertSame(0, $this->rows('activity', $this->activity->id));
    }

    public function test_up_to_date_record_costs_no_google_request(): void
    {
        app(ModelTranslator::class)->translate($this->activity);
        $this->google->requests = [];
        TranslationQueue::push($this->activity->fresh());
        $this->artisan('translations:work')->assertSuccessful();

        $this->assertSame([], $this->google->requests);
        $this->assertSame(0, DB::table('translation_queue')->count());
    }

    public function test_all_fields_and_faqs_of_a_record_go_in_one_request_per_language(): void
    {
        $blog = Blog::create(['slug' => 'rome', 'title' => ['en' => 'Rome guide'], 'excerpt' => ['en' => 'Short intro.'],
            'content' => ['en' => '<h2>Plan</h2><p>Go <a href="/en/rome">early</a>.</p><ul><li>Tickets</li><li>Shoes</li></ul>'],
            'meta_title' => ['en' => 'Rome guide | TripSpoiler'], 'meta_description' => ['en' => 'Plan Rome.']]);
        foreach (range(1, 8) as $i) {
            Faq::create(['blog_id' => $blog->id, 'question' => ['en' => "Question {$i}?"], 'answer' => ['en' => "Answer {$i}."]]);
        }
        TranslationQueue::push($blog);
        $this->artisan('translations:work')->assertSuccessful();

        // eskiden dil başına 5 alan + 8 SSS × 2 alan = 21 istek; şimdi 1
        $this->assertCount(3, $this->google->requests);
        $de = $blog->fresh();
        $this->assertSame('<h2>[de] Plan</h2><p>[de] Go <a href="/de/rome">early</a>.</p><ul><li>[de] Tickets</li><li>[de] Shoes</li></ul>', $de->getTranslation('content', 'de'));
        $this->assertSame('[de] Rome guide | TripSpoiler', $de->getTranslation('meta_title', 'de'));
        $this->assertSame('[fr] Answer 8.', Faq::where('blog_id', $blog->id)->orderByDesc('id')->first()->getTranslation('answer', 'fr'));
        $this->assertSame([], app(ModelTranslator::class)->fullPending($de));
    }

    public function test_google_429_opens_circuit_breaker_without_burning_retries(): void
    {
        // gerçek GoogleTranslator, sahte HTTP: her istek 429
        $mock = new MockHandler(array_fill(0, 10, new Response(429, [], 'Too Many Requests')));
        $google = new GoogleTranslator();
        $google->httpOptions = ['handler' => HandlerStack::create($mock)];
        $this->app->instance(GoogleTranslator::class, $google);

        try {
            $google->translate(['Hello'], 'de');
            $this->fail('GoogleThrottled bekleniyordu');
        } catch (GoogleThrottled) {
        }
        $this->assertSame(9, $mock->count()); // tek istek gitti, tekrar tekrar denenmedi
        $this->assertTrue(TranslationThrottle::open());
        $this->assertSame(5 * 60, TranslationThrottle::remaining());

        // devre açıkken işçi hiç istek göndermez, satır sırada kalır (hata sayılmaz)
        TranslationThrottle::reset();
        TranslationQueue::push($this->activity);
        $this->artisan('translations:work')->assertSuccessful()->expectsOutputToContain('Google yavaşlattı');
        $row = DB::table('translation_queue')->first();
        $this->assertSame(0, (int) $row->attempts);
        $this->assertSame('pending', $row->status);
        $this->assertNull($row->reserved_at);
        $left = $mock->count();
        $this->artisan('translations:work')->assertSuccessful()->expectsOutputToContain('Google bekletiyor');
        $this->assertSame($left, $mock->count());

        // 2 saat içinde yine engel: bekleme büyür (5 → 10 dk)
        $this->travel(6)->minutes();
        $this->artisan('translations:work')->assertSuccessful();
        $this->assertSame(10 * 60, TranslationThrottle::remaining());
        $this->assertSame(2, (int) DB::table('translation_stats')->sum('throttled') - 1); // ilk doğrudan çağrı + 2 işçi turu = 3

        // engel kalkınca devam eder
        $this->travel(11)->minutes();
        $this->app->instance(GoogleTranslator::class, $this->google);
        $this->artisan('translations:work')->assertSuccessful();
        $this->assertSame(0, DB::table('translation_queue')->count());
    }

    public function test_other_google_errors_back_off_and_give_up_with_reason(): void
    {
        $this->google->fail = true;
        TranslationQueue::push($this->activity);

        foreach (range(1, TranslationQueue::MAX_ATTEMPTS) as $i) {
            $this->artisan('translations:work')->assertSuccessful();
            $this->travel(3)->hours(); // bekleme süresi geçsin
        }
        $row = DB::table('translation_queue')->first();
        $this->assertSame('failed', $row->status);
        $this->assertStringContainsString('de: Google Çeviri şu an yanıt vermiyor', $row->last_error);

        // otomatik tarama "olmadı" satırını hemen döndürmez; elle basılınca tekrar denenir
        $this->artisan('translations:repair --sweep');
        $this->assertSame('failed', DB::table('translation_queue')->value('status'));
        $this->actingAs(User::factory()->admin()->create())->post(route('translations.list'));
        $this->assertSame('pending', DB::table('translation_queue')->value('status'));
    }

    public function test_record_still_incomplete_after_translation_is_not_retried_forever(): void
    {
        // Google metni İngilizce bırakıyor: site "tam değil" der
        $this->app->instance(GoogleTranslator::class, $echo = new class extends FakeGoogleTranslator {
            protected function request(string $text, string $locale): string
            {
                $this->requests[] = ['text' => $text, 'locale' => $locale];

                return $text;
            }
        });
        $blog = Blog::create(['slug' => 'x', 'title' => ['en' => 'A long English title that cannot stay the same']]);
        TranslationQueue::push($blog);
        $this->artisan('translations:work')->assertSuccessful();

        $row = DB::table('translation_queue')->first();
        $this->assertSame('failed', $row->status);
        $this->assertStringContainsString('title: same as English', $row->last_error);

        // tarama tekrar tekrar sıraya almaz (sonsuz döngü yok)…
        $echo->requests = [];
        foreach (range(1, 3) as $_) {
            $this->artisan('translations:repair --sweep');
            $this->artisan('translations:work');
        }
        $this->assertSame([], array_filter(array_column($echo->requests, 'text'), fn ($t) => str_contains($t, 'cannot stay')));
        // …ama İngilizce değişince yeniden dener
        $blog->setTranslation('title', 'en', 'Another long English title for the same post')->save();
        $this->artisan('translations:repair --sweep');
        $this->assertSame('pending', DB::table('translation_queue')->value('status'));
    }

    public function test_status_numbers_stall_alert_and_daily_report(): void
    {
        $admin = User::factory()->admin()->create();
        $blogs = collect(range(1, 3))->map(fn ($i) => Blog::create(['slug' => "b{$i}", 'title' => ['en' => "Blog {$i}"]]));
        $blogs->each(fn ($b) => TranslationQueue::push($b));
        TranslationQueue::push($this->activity);
        DB::table('translation_queue')->where('type', 'activity')->update(['status' => 'failed', 'last_error' => 'de: test hatası']);

        $this->artisan('translations:work --limit=2')->assertSuccessful();
        $s = TranslationQueue::status();
        $this->assertSame(1, $s['pending']);
        $this->assertSame(1, $s['failed']);
        $this->assertSame(2, $s['last24']);
        $this->assertSame(6, $s['locales24']); // 2 kayıt × 3 dil
        $this->assertSame(2, $s['perHour'][23]['records']);
        $this->assertGreaterThan(0, $s['rate']);
        $this->assertNotNull($s['eta_hours']);
        $this->assertFalse($s['stalled']);
        $this->assertSame('de: test hatası', $s['failures']->first()->last_error);

        $this->actingAs($admin)->get(route('translations.index'))->assertOk()
            ->assertSee('Çeviri sırası')->assertSee('test hatası');
        $this->actingAs($admin)->get(route('reports.daily', ['tarih' => now()->toDateString()]))->assertOk()
            ->assertSee('kayıt çevrildi');

        // 3 saat hiçbir şey çevrilmezse: durdu uyarısı (bir kez)
        $this->travel(3)->hours();
        \Illuminate\Support\Facades\Cache::forever('scheduler:last_run', time());
        $this->assertTrue(TranslationQueue::status()['stalled']);
        $this->artisan('notify:scan');
        $this->artisan('notify:scan');
        $this->assertSame(1, DB::table('notifications')->where('notifiable_id', $admin->id)->where('data', 'like', '%translation_failed%')->count());
        $this->actingAs($admin)->get(route('translations.index'))->assertSee('Durdu: 2 saattir çeviri yok');
    }
}
