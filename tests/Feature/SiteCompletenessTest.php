<?php

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\Attraction;
use App\Models\Blog;
use App\Models\CityGuideSection;
use App\Models\Language;
use App\Services\Translation\ModelTranslator;
use App\Support\SiteCompleteness;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Panelin "çevrildi" kararı sitenin kararıyla aynı olmalı (sitedeki App\Support\Translated::isComplete). Aynı örnekler
 * iki tarafta da aynı sonucu vermeli; site deposu yanındaysa (../tripspoiler) onun dosyası da çalıştırılıp karşılaştırılır.
 */
class SiteCompletenessTest extends TestCase
{
    use RefreshDatabase;

    private const LONG_EN = 'This is a long English paragraph about visiting the old town early in the morning before the crowds arrive.';

    private const LONG_DE = 'Dies ist ein langer deutscher Absatz über den Besuch der Altstadt am frühen Morgen, bevor die Massen kommen.';

    /**
     * @return list<array{0: string, 1: Model, 2: string, 3: ?string}>  ad, kayıt, dil, beklenen sebep (null = tam)
     */
    private function fixtures(): array
    {
        $blog = fn (array $de, array $extraEn = []) => (new Blog)->forceFill(['id' => 1])->setRawAttributes(['id' => 1] + array_map('json_encode', $this->merge([
            'title' => ['en' => 'Rome in three days: the complete plan', 'de' => 'Rom in drei Tagen: der komplette Plan'],
            'excerpt' => ['en' => 'Everything you need for a short Rome trip.', 'de' => 'Alles, was Sie für eine kurze Romreise brauchen.'],
            'content' => ['en' => '<p>' . self::LONG_EN . '</p><p>' . self::LONG_EN . ' Second.</p>', 'de' => '<p>' . self::LONG_DE . '</p><p>' . self::LONG_DE . ' Zweite.</p>'],
            'meta_title' => ['en' => 'Rome in 3 days itinerary guide', 'de' => 'Rom in 3 Tagen Reiseplan'],
            'meta_description' => ['en' => 'Plan three perfect days in Rome with this guide.', 'de' => 'Planen Sie drei perfekte Tage in Rom.'],
        ], $de, $extraEn)));

        $japanese = str_repeat('ローマの旧市街は朝早く訪れるのが一番です。', 12);
        $latin = str_repeat('Rome old town early morning visit is best. ', 12);

        return [
            ['tam blog', $blog([]), 'de', null],
            ['başlık eksik', $blog(['title' => ['de' => '']]), 'de', 'title: missing'],
            ['özet İngilizce kopya', $blog(['excerpt' => ['de' => 'Everything you need for a short Rome trip.']]), 'de', 'excerpt: same as English'],
            ['kısa metin aynı olabilir', $blog(['meta_title' => ['en' => 'Colosseum Tickets', 'de' => 'Colosseum Tickets']]), 'de', null],
            ['yarım gövde', $blog(['content' => ['de' => '<p>' . self::LONG_DE . '</p><p>' . self::LONG_EN . ' Second.</p>']]), 'de', 'content: half translated'],
            ['Japonca ama Latin harf', $blog(['content' => ['en' => '<p>' . $latin . '</p>', 'ja' => '<p>' . $latin . 'x</p>'], 'title' => ['ja' => 'ローマ3日間'], 'excerpt' => ['ja' => 'ローマ旅行'], 'meta_title' => ['ja' => 'ローマ'], 'meta_description' => ['ja' => 'ローマ']]), 'ja', 'content: mostly Latin script'],
            ['Japonca tam', $blog(['content' => ['en' => '<p>' . $latin . '</p>', 'ja' => '<p>' . $japanese . '</p>'], 'title' => ['ja' => 'ローマ3日間'], 'excerpt' => ['ja' => 'ローマ旅行'], 'meta_title' => ['ja' => 'ローマ'], 'meta_description' => ['ja' => 'ローマ']]), 'ja', null],
            ['İngilizcesi boş alan zorunlu değil', $blog(['excerpt' => ['en' => '', 'de' => '']]), 'de', null],
            ['aktivite: madde listesi eksik', (new Activity)->setRawAttributes(['id' => 2] + array_map('json_encode', [
                'name' => ['en' => 'Colosseum tour', 'de' => 'Kolosseum-Tour'],
                'description' => ['en' => '<p>' . self::LONG_EN . '</p>', 'de' => '<p>' . self::LONG_DE . '</p>'],
                'highlights' => ['en' => ['Skip the line entrance to the arena floor'], 'de' => []],
            ])), 'de', 'highlights: missing'],
            ['yer: tam', (new Attraction)->setRawAttributes(['id' => 3] + array_map('json_encode', [
                'name' => ['en' => 'Pantheon', 'de' => 'Pantheon'],
                'summary' => ['en' => 'An ancient Roman temple, now a church.', 'de' => 'Ein antiker römischer Tempel, heute eine Kirche.'],
            ])), 'de', null],
            ['rehber bölümü: başlık aynı olabilir, gövde değil', (new CityGuideSection)->setRawAttributes(['id' => 4] + array_map('json_encode', [
                'title' => ['en' => 'Where to stay in Rome tonight', 'de' => 'Where to stay in Rome tonight'],
                'content' => ['en' => '<p>' . self::LONG_EN . '</p>', 'de' => '<p>' . self::LONG_EN . '</p>'],
            ])), 'de', 'content: same as English'],
        ];
    }

    private function merge(array $base, array $de, array $extraEn): array
    {
        foreach ($de as $field => $values) {
            $base[$field] = array_merge($base[$field] ?? [], $values);
        }

        return $base;
    }

    public function test_fixtures_give_the_same_answer_as_the_site_rule(): void
    {
        foreach ($this->fixtures() as [$name, $model, $locale, $expected]) {
            $this->assertSame($expected, SiteCompleteness::reason($model, $locale), $name);
        }
    }

    public function test_same_result_as_the_site_code_itself(): void
    {
        $file = base_path('../tripspoiler/app/Support/Translated.php');
        if (!is_file($file)) {
            $this->markTestSkipped('Site deposu yanında değil');
        }
        // sitenin sınıfı başka bir ad alanında yüklenir (panelde aynı adlı modeller var: App\Models\Blog…)
        if (!class_exists(\SiteParity\Translated::class, false)) {
            $code = str_replace(['<?php', 'namespace App\Support;'], ['', 'namespace SiteParity;'], file_get_contents($file));
            eval($code);
        }
        foreach ($this->fixtures() as [$name, $model, $locale, $expected]) {
            $this->assertSame(\SiteParity\Translated::reason($model, $locale), SiteCompleteness::reason($model, $locale), $name);
        }
        // kurallar da aynı
        $this->assertSame((new \ReflectionClassConstant(\SiteParity\Translated::class, 'RULES'))->getValue(), SiteCompleteness::RULES);
    }

    public function test_english_copy_counts_as_pending_and_only_failing_fields_are_retranslated(): void
    {
        $google = new \Tests\Fakes\FakeGoogleTranslator();
        $this->app->instance(\App\Services\Translation\GoogleTranslator::class, $google);
        foreach ([['en', 'English'], ['de', 'German']] as $i => [$code, $n]) {
            Language::create(['code' => $code, 'name' => $n, 'native_name' => $n, 'sort_order' => $i, 'active' => true]);
        }
        $blog = Blog::create(['slug' => 'rome', 'title' => ['en' => 'Rome in three days: the complete plan'], 'excerpt' => ['en' => 'Everything you need for a short Rome trip.'],
            'content' => ['en' => '<p>' . self::LONG_EN . '</p>']]);
        $translator = app(ModelTranslator::class);
        $translator->translate($blog);
        $this->assertSame(['de' => 'ok'], $translator->status($blog->fresh()));

        // eski sistemden kalan: parmak izi "güncel" ama özet İngilizce kopya → site tam saymaz, panel de eksik sayar
        $blog = $blog->fresh();
        $blog->setTranslation('excerpt', 'de', 'Everything you need for a short Rome trip.')->saveQuietly();
        $this->assertSame(['de' => 'stale'], $translator->status($blog));
        $this->assertSame(['de'], $translator->fullPending($blog));

        $google->requests = [];
        $title = $blog->getTranslation('title', 'de');
        $translator->translate($blog);
        $this->assertSame('[de] Everything you need for a short Rome trip.', $blog->fresh()->getTranslation('excerpt', 'de'));
        $this->assertSame($title, $blog->fresh()->getTranslation('title', 'de')); // sağlam alanlara dokunulmadı
        $this->assertSame(['Everything you need for a short Rome trip.'], array_column($google->requests, 'text'));
        $this->assertSame([], $translator->fullPending($blog->fresh()));
    }
}
