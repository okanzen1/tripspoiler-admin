<?php

namespace App\Services\Translation;

use App\Models\Activity;
use App\Models\Announcement;
use App\Models\Blog;
use App\Models\Faq;
use App\Models\Feature;
use App\Models\HeroText;
use App\Models\Language;
use App\Models\Page;
use App\Models\SectionText;
use App\Models\Step;
use App\Models\TranslationState;
use App\Support\SiteCompleteness;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * Bir kaydın çok dilli alanlarını İngilizceden diğer dillere çevirir ve hangi İngilizce metinden
 * çevrildiğini (translation_states) kaydeder. Slug çevrilmez: her dilde aynı adres kullanılır.
 *
 * Durumlar: ok = güncel, stale = İngilizce sonradan değişti ya da kaynağı bilinmiyor (eski sistem), missing = çeviri yok.
 */
class ModelTranslator
{
    /** Paneldeki tür adı → model */
    public const TYPES = [
        'activity' => Activity::class,
        'blog' => Blog::class,
        'faq' => Faq::class,
        'page' => Page::class,
        'announcement' => Announcement::class,
        'campaign' => \App\Models\Campaign::class,
        'hero' => HeroText::class,
        'feature' => Feature::class,
        'section' => SectionText::class,
        'step' => Step::class,
        'city-guide' => \App\Models\CityGuide::class,
        'city-guide-section' => \App\Models\CityGuideSection::class,
        'city-guide-topic' => \App\Models\CityGuideTopic::class,
        'attraction' => \App\Models\Attraction::class,
        'shop-product' => \App\Models\ShopProduct::class,
        'shop-category' => \App\Models\ShopCategory::class,
        'shop-seller' => \App\Models\ShopSeller::class,
    ];

    /**
     * Birlikte tek cümle olarak çevrilen alanlar (satırlara bölünmüş başlık). Ayrı ayrı çevrilince kelime kelime
     * anlamsız olur ("KNOW BEFORE / YOU / GO" → "ÖNCE BİLİN / SEN / GİTMEK"); son alan kırmızı vurgu.
     */
    private const GROUPS = [
        HeroText::class => ['title_1', 'title_2', 'title_3', 'title_highlight'],
        SectionText::class => ['title', 'title_highlight'], // "Plan your trip in" + "three steps."
    ];

    /** Kırmızı alanı başlığın devamı olmayan bölümler (ayrı çevrilir): Hakkımızda "Hikâyemiz" alıntısı */
    private const UNGROUPED_SECTIONS = ['about_story'];

    /** @return list<string> */
    private function group(Model $model): array
    {
        if ($model instanceof SectionText && in_array($model->key, self::UNGROUPED_SECTIONS, true)) {
            return [];
        }

        return self::GROUPS[$model::class] ?? [];
    }

    /** HTML olarak çevrilen alanlar (etiketler korunur) */
    private const HTML_FIELDS = ['description', 'content'];

    public function __construct(private GoogleTranslator $google) {}

    /** Arka plandaki çeviri her Google isteğinde "hâlâ çalışıyorum" desin (App\Support\TranslationJobs::touch) */
    public function heartbeat(?\Closure $beat): static
    {
        $this->google->heartbeat = $beat;

        return $this;
    }

    /**
     * Kaydın içinde düzenlenen ve onunla birlikte çevrilen alt kayıtlar (ör. aktivitenin / blog yazısının SSS'leri).
     *
     * @return Collection<int, Model>
     */
    public function children(Model $model): Collection
    {
        return match (true) {
            $model instanceof Activity, $model instanceof Blog, $model instanceof \App\Models\Attraction, $model instanceof \App\Models\ShopProduct => $model->faqs()->get(),
            default => collect(),
        };
    }

    /** Kaydın ve alt kayıtlarının birlikte durumu: bir dilde biri bile eksikse o dil eksik sayılır */
    public function fullStatus(Model $model): array
    {
        $status = $this->status($model);
        foreach ($this->children($model) as $child) {
            foreach ($this->status($child) as $locale => $state) {
                if ($state !== 'ok' && ($status[$locale] ?? 'ok') === 'ok') {
                    $status[$locale] = $state;
                }
            }
        }

        return $status;
    }

    /** @return list<string> */
    public function fullPending(Model $model): array
    {
        return array_keys(array_filter($this->fullStatus($model), fn ($state) => $state !== 'ok'));
    }

    /**
     * Kaydı ve alt kayıtlarını (SSS'ler) çevirir.
     *
     * @param  list<string>|null  $locales  boşsa kayıt ya da alt kayıtlarından birinin çevirisi eksik/eskimiş olan diller
     * @param  bool  $force  false: kaydın kendisi o dilde güncelse yeniden çevrilmez (yalnızca eksik alt kayıtlar çevrilir)
     * @return list<string>  çevrilen diller
     */
    public function translate(Model $model, ?array $locales = null, ?callable $onLocale = null, bool $force = true): array
    {
        if ($locales === null) {
            $locales = $this->fullPending($model);
            $force = false;
        }
        $children = $this->children($model);
        // SSS'lerin durumu bir kez okunur (dil başına her SSS için ayrı sorgu gitmesin)
        $childStatus = $children->map(fn (Model $child) => $this->hashStatus($child))->all();
        $ownStatus = $this->hashStatus($model);

        foreach ($locales as $locale) {
            $this->translateLocale($model, $children, $locale, $force, $childStatus, $ownStatus);
            if ($onLocale) {
                $onLocale($locale);
            }
        }

        return $locales;
    }

    /**
     * Tek dil: kaydın ve o dilde eksik SSS'lerinin bütün metinleri TEK çeviri turunda (GoogleTranslator::translateMany)
     * gider; her alan ayrı istek değil. Kaydedilir ve "bu İngilizceden çevrildi" işaretlenir.
     *
     * @param  Collection<int, Model>  $children
     */
    private function translateLocale(Model $model, Collection $children, string $locale, bool $force, array $childStatus, array $ownStatus): void
    {
        /** @var list<array{0: Model, 1: true|list<string>}> $work  kayıt → bütün alanlar (true) ya da yalnızca bu alanlar */
        $work = [];
        foreach ($children as $i => $child) {
            if (($fields = $this->fieldsToTranslate($child, $locale, false, $childStatus[$i] ?? null)) !== null) {
                $work[] = [$child, $fields];
            }
        }
        if (($fields = $this->fieldsToTranslate($model, $locale, $force, $ownStatus)) !== null) {
            $work[] = [$model, $fields];
        }
        if ($work === []) {
            return;
        }

        // Bütün metinler tek havuzda: [iş sırası, alan, dizi mi, kaç parça]
        $items = [];
        $slots = [];
        foreach ($work as $w => [$record, $fields]) {
            $source = $this->source($record);
            $group = $this->group($record);
            foreach (array_diff_key($source, array_flip($group)) as $field => $value) {
                if ($fields !== true && !in_array($field, $fields, true)) {
                    continue;
                }
                $texts = is_array($value) ? array_values($value) : [$value];
                // "description" bazı kayıtlarda HTML (aktivite, blog), bazılarında düz metin (bölüm yazıları):
                // içinde etiket yoksa düz metin çevrilir, satır sonları ve "- " maddeleri korunur
                $html = in_array($field, self::HTML_FIELDS, true)
                    && collect($texts)->contains(fn ($text) => preg_match('/<[a-z][^>]*>/i', (string) $text));
                $slots[] = [$w, $field, is_array($value), count($texts)];
                foreach ($texts as $text) {
                    $items[] = ['text' => (string) $text, 'html' => $html];
                }
            }
        }
        $translated = $items === [] ? [] : $this->google->translateMany($items, $locale);

        $offset = 0;
        $values = [];
        foreach ($slots as [$w, $field, $isArray, $count]) {
            $part = array_slice($translated, $offset, $count);
            $offset += $count;
            $values[$w][$field] = $isArray ? $part : ($part[0] ?? '');
        }

        foreach ($work as $w => [$record, $fields]) {
            $hash = $this->hash($record);
            if ($fields === true) {
                $group = $this->group($record);
                if ($group) {
                    foreach ($this->translateGroup($record, $group, $locale) as $field => $value) {
                        filled($value) ? $record->setTranslation($field, $locale, $value) : $record->forgetTranslation($field, $locale);
                    }
                }
                // İngilizcesi boşaltılan alanın eski çevirisi kalmasın (ör. kaldırılan 3. başlık satırı)
                foreach (array_diff($record->getTranslatableAttributes(), array_keys($this->source($record)), $group) as $field) {
                    $record->forgetTranslation($field, $locale);
                }
            }
            foreach ($values[$w] ?? [] as $field => $value) {
                $record->setTranslation($field, $locale, $value);
            }
            $record->saveQuietly();
            // yalnızca sitenin kuralına takılan alanlar düzeltildiyse parmak izi zaten güncel; yine de yazmak zararsız
            $this->markCurrent($record, $locale, $hash);
        }
    }

    /**
     * Bu dilde neyin çevrileceği: true = bütün alanlar (zorla, eksik ya da İngilizce değişmiş), alan listesi = parmak izi
     * güncel ama sitenin kuralına takılan alanlar (İngilizce kalmış, yarım), null = bir şey yapma.
     *
     * @return true|list<string>|null
     */
    private function fieldsToTranslate(Model $record, string $locale, bool $force, ?array $hashStatus = null): true|array|null
    {
        if ($force || (($hashStatus ?? $this->hashStatus($record))[$locale] ?? 'ok') !== 'ok') {
            return true;
        }
        $failing = SiteCompleteness::failingFields($record, $locale);

        return $failing ?: null;
    }

    /**
     * Satırlara bölünmüş başlığı cümle cümle çevirir, sonra İngilizcedeki gibi satırlara ve kırmızı vurguya dağıtır.
     * Nokta/ünlem/soru ile biten satır bir cümleyi kapatır ("See more. / Wait less. / Travel + smarter." = 3 cümle,
     * "KNOW BEFORE / YOU + GO" = 1 cümle). Her cümlenin çevirisi kendi satırlarına uzunluğu dengeli bölünür;
     * vurgu son cümlenin son kelime(ler)i olur. Boşluksuz yazılan dillerde (Japonca, Çince) cümle tek satırda kalır.
     *
     * @param  list<string>  $fields  satır alanları, sonuncusu vurgu
     * @return array<string, string>
     */
    private function translateGroup(Model $model, array $fields, string $locale): array
    {
        $highlightField = array_pop($fields);
        $lines = array_filter(array_combine($fields, array_map(fn ($f) => trim((string) $model->getTranslation($f, Language::SOURCE, false)), $fields)), 'filled');
        $highlight = trim((string) $model->getTranslation($highlightField, Language::SOURCE, false));
        $result = array_fill_keys([...$fields, $highlightField], '');
        if (!$lines && $highlight === '') {
            return $result;
        }

        // Cümlelere ayır: [satır alanları]; vurgu son cümleye eklenir
        $sentences = [[]];
        foreach ($lines as $field => $text) {
            $sentences[array_key_last($sentences)][] = $field;
            if (preg_match('/[.!?…]$/u', $text) && $field !== array_key_last($lines)) {
                $sentences[] = [];
            }
        }

        $texts = array_map(fn ($group) => implode(' ', array_map(fn ($f) => $lines[$f], $group)), $sentences);
        $last = array_key_last($texts);
        $texts[$last] = trim($texts[$last] . ' ' . $highlight);
        $translated = $this->google->translate($texts, $locale);

        foreach ($sentences as $i => $group) {
            $text = trim($translated[$i]);
            // Kaynakta son nokta yoksa Google'ın eklediğini at
            if (!preg_match('/[.!?…]$/u', $texts[$i])) {
                // harf harf (u): rtrim byte byte siler, Korece/Çince harfin yarısını kesip metni bozabiliyordu
                $text = preg_replace('/[.。!?！？…]+$/u', '', $text) ?? $text;
            }
            $result = array_merge($result, $this->distribute($text, $group ?: [$fields[0]], $i === $last && $highlight !== '' ? $highlightField : null, $highlight));
        }

        return $result;
    }

    /**
     * Bir cümlenin çevirisini satır alanlarına (ve verilirse sondaki vurgu alanına) dağıtır.
     *
     * @param  list<string>  $lineFields
     * @return array<string, string>
     */
    private function distribute(string $text, array $lineFields, ?string $highlightField, string $highlight): array
    {
        $out = [];
        // bölünemeyen metin (ör. bozuk karakter) çeviriyi düşürmesin: bölmeden olduğu gibi kullanılır
        $words = preg_split('/\s+/u', $text, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        if (count($words) < 2) {
            return [$lineFields[0] => $text];
        }

        // Vurgu: İngilizcedeki kadar kelime (en az 1), satırlara en az bir kelime kalsın
        $tail = 0;
        if ($highlightField) {
            $take = min(max(1, count(preg_split('/\s+/u', $highlight) ?: [$highlight])), count($words) - 1);
            $out[$highlightField] = implode(' ', array_slice($words, -$take));
            $words = array_slice($words, 0, -$take);
            $tail = mb_strlen($out[$highlightField]);
        }

        foreach ($this->balance($words, min(count($lineFields), count($words)), $tail) as $i => $line) {
            $out[$lineFields[$i]] = $line;
        }

        return $out;
    }

    /**
     * Kelimeleri sırayı bozmadan $count satıra böler; en uzun satır (son satıra vurgu da eklenir) en kısa olsun.
     *
     * @param  list<string>  $words
     * @return list<string>
     */
    private function balance(array $words, int $count, int $tailExtra = 0): array
    {
        $n = count($words);
        if ($count <= 1) {
            return [implode(' ', $words)];
        }

        $length = fn (int $from, int $to) => mb_strlen(implode(' ', array_slice($words, $from, $to - $from)));
        // best[k][i]: ilk i kelimeyi k satıra bölmenin en iyi (en uzun satır) değeri
        $best = [];
        $cut = [];
        for ($i = 1; $i <= $n; $i++) {
            $best[1][$i] = $length(0, $i);
        }
        for ($k = 2; $k <= $count; $k++) {
            for ($i = $k; $i <= $n; $i++) {
                $best[$k][$i] = PHP_INT_MAX;
                for ($j = $k - 1; $j < $i; $j++) {
                    $last = $length($j, $i) + ($k === $count && $i === $n ? $tailExtra + 1 : 0);
                    $value = max($best[$k - 1][$j], $last);
                    if ($value < $best[$k][$i]) {
                        $best[$k][$i] = $value;
                        $cut[$k][$i] = $j;
                    }
                }
            }
        }

        $lines = [];
        for ($k = $count, $i = $n; $k >= 1; $k--) {
            $j = $k === 1 ? 0 : $cut[$k][$i];
            array_unshift($lines, implode(' ', array_slice($words, $j, $i - $j)));
            $i = $j;
        }

        return $lines;
    }

    /**
     * Bu dildeki çeviri şu anki İngilizceye göre güncel sayılır (otomatik çeviriden ya da elle düzeltmeden sonra).
     */
    public function markCurrent(Model $model, string $locale, ?string $hash = null): void
    {
        TranslationState::updateOrCreate(
            ['translatable_type' => $model->getMorphClass(), 'translatable_id' => $model->getKey(), 'locale' => $locale],
            ['source_hash' => $hash ?? $this->hash($model), 'translated_at' => now()],
        );
    }

    /**
     * Elle düzenlenecek alanlar: alan → [İngilizcesi, bu dildeki hali, HTML mi]
     *
     * @return array<string, array{source: string|list<string>, value: string|list<string>|null, html: bool}>
     */
    public function fields(Model $model, string $locale): array
    {
        return collect($this->source($model))->map(fn ($value, $field) => [
            'source' => $value,
            'value' => $model->getTranslation($field, $locale, false) ?: null,
            'html' => in_array($field, self::HTML_FIELDS, true),
        ])->all();
    }

    /**
     * Çeviri düzenleme ekranından dönülecek kayıt sayfası ve başlığı.
     *
     * @return array{url: string, title: string}
     */
    public static function owner(string $type, Model $model): array
    {
        return match ($type) {
            'activity' => ['url' => route('activities.edit', $model), 'title' => $model->getTranslation('name', 'en')],
            'blog' => ['url' => route('blogs.edit', $model), 'title' => $model->getTranslation('title', 'en')],
            'faq' => ['url' => route('faqs.edit', $model), 'title' => $model->getTranslation('question', 'en')],
            'page' => ['url' => route('pages.seo', $model), 'title' => $model->name . ' · SEO'],
            'announcement' => ['url' => route('announcements.edit', $model), 'title' => $model->getTranslation('text', 'en')],
            'campaign' => ['url' => route('campaigns.edit', $model), 'title' => $model->getTranslation('title', 'en')],
            'section' => str_starts_with((string) $model->key, 'dock_')
                ? ['url' => route('site-guide.edit', substr($model->key, 5)), 'title' => __('Site kılavuzu') . ': ' . $model->getTranslation('title', 'en')]
                : (($contentKey = collect(\App\Http\Controllers\PageContentController::SECTIONS)->search(fn ($secs) => collect($secs)->contains(fn ($d) => $d[3] === $model->key || in_array($model->key, $d[4], true))))
                    && ($contentPage = Page::where('key', $contentKey)->first())
                ? ['url' => route('pages.content.section', [$contentPage, collect(\App\Http\Controllers\PageContentController::SECTIONS[$contentKey])->search(fn ($d) => $d[3] === $model->key || in_array($model->key, $d[4], true))]), 'title' => $contentPage->name . ' · ' . __('Sayfa içeriği')]
                : (str_starts_with((string) $model->key, 'hero_') && ($heroPage = Page::where('key', substr($model->key, 5))->first())
                ? ['url' => route('pages.hero-text', $heroPage), 'title' => $heroPage->name . ' · ' . __('Hero yazıları')]
                : match ($model->key) {
                'blog' => ['url' => route('blog-section.index'), 'title' => __('Blog bölümü: başlık')],
                'newsletter' => ['url' => route('blog-section.index'), 'title' => __('Blog bölümü: bülten kutusu')],
                'intro', 'social', 'reviews', 'city_entry', 'partners' => ['url' => route('section-texts.edit', $model->key), 'title' => __(\App\Http\Controllers\SectionTextController::SECTIONS[$model->key][0])],
                default => ['url' => route('steps.index'), 'title' => __('Nasıl çalışır: bölüm yazıları')],
            })),
            'step' => ['url' => route('steps.edit', $model), 'title' => $model->getTranslation('title', 'en')],
            'feature' => ['url' => route('features.edit', $model), 'title' => $model->getTranslation('title', 'en')],
            'hero' => ['url' => route('site-settings.hero') . '#adim-yazi', 'title' => __('Hero alanı yazıları')],
            'city-guide' => ['url' => route('city-guides.show', $model->city_id), 'title' => __('Şehir rehberi: :city', ['city' => $model->city?->name])],
            'city-guide-section' => ['url' => route('city-guides.sections.edit', [$model->city_id, $model]), 'title' => $model->city?->name . ' · ' . ($model->getTranslation('title', 'en', false) ?: $model->topic?->getTranslation('name', 'en'))],
            'attraction' => ['url' => route('attractions.edit', $model), 'title' => __('Yer: :name', ['name' => $model->getTranslation('name', 'en')])],
            'shop-product' => ['url' => route('shop-products.edit', $model), 'title' => $model->getTranslation('name', 'en')],
            'shop-category' => ['url' => route('shop-categories.edit', $model), 'title' => $model->getTranslation('name', 'en')],
            'shop-seller' => ['url' => route('shop-sellers.edit', $model), 'title' => $model->name],
            'city-guide-topic' => ['url' => route('city-guide-topics.edit', $model), 'title' => __('Rehber alanı: :name', ['name' => $model->getTranslation('name', 'en')])],
        };
    }

    /**
     * Dil kodu → ok | stale | missing (kaynak dil hariç aktif diller). Parmak izi güncel olsa da sitenin "gerçekten
     * çevrilmiş mi" kuralına (App\Support\SiteCompleteness, sitedeki Translated::isComplete) takılan dil "stale" sayılır:
     * İngilizceden kopya / yarım çeviri panelde güncel görünüp hiç tekrar sıraya girmiyordu.
     *
     * @return array<string, string>
     */
    public function status(Model $model, ?Collection $states = null): array
    {
        $status = $this->hashStatus($model, $states);
        if (SiteCompleteness::applies($model)) {
            foreach ($status as $locale => $state) {
                if ($state === 'ok' && !SiteCompleteness::isComplete($model, $locale)) {
                    $status[$locale] = 'stale';
                }
            }
        }

        return $status;
    }

    /**
     * Yalnızca parmak izine göre: bu dil şu anki İngilizceden mi çevrildi
     *
     * @return array<string, string>
     */
    public function hashStatus(Model $model, ?Collection $states = null): array
    {
        $hash = $this->hash($model);
        $states ??= TranslationState::where('translatable_type', $model->getMorphClass())->where('translatable_id', $model->getKey())->pluck('source_hash', 'locale');
        $main = array_key_first($this->source($model));

        return Language::targets()->mapWithKeys(fn (Language $language) => [$language->code => match (true) {
            $main === null || filled($states[$language->code] ?? null) && $states[$language->code] === $hash => 'ok',
            blank($model->getTranslation($main, $language->code, false)) => 'missing',
            default => 'stale',
        }])->all();
    }

    /**
     * Sitenin kuralına göre tam olmayan diller ve ilk sebepleri (panel durumu, onarım komutu)
     *
     * @return array<string, string>
     */
    public function siteIssues(Model $model): array
    {
        if (!SiteCompleteness::applies($model)) {
            return [];
        }
        $issues = [];
        foreach (Language::targets() as $language) {
            if ($reason = SiteCompleteness::reason($model, $language->code)) {
                $issues[$language->code] = $reason;
            }
        }

        return $issues;
    }

    /**
     * SSS bir kayda aitse ("blog:12"), o kayıtla birlikte çevrilir: sıraya ayrıca girmez.
     */
    public static function parentKey(Model $model): ?string
    {
        if (!$model instanceof Faq) {
            return null;
        }

        return match (true) {
            (bool) $model->activity_id => 'activity:' . $model->activity_id,
            (bool) $model->blog_id => 'blog:' . $model->blog_id,
            (bool) $model->attraction_id => 'attraction:' . $model->attraction_id,
            (bool) ($model->shop_product_id ?? null) => 'shop-product:' . $model->shop_product_id,
            default => null,
        };
    }

    /** Kaydın paneldeki tür adı ("blog") */
    public static function typeOf(Model $model): ?string
    {
        $type = array_search($model::class, self::TYPES, true);

        return $type === false ? null : $type;
    }

    /**
     * Çevirisi eksik ya da eskimiş diller.
     *
     * @return list<string>
     */
    public function pending(Model $model): array
    {
        return array_keys(array_filter($this->status($model), fn ($state) => $state !== 'ok'));
    }

    /**
     * İngilizce (kaynak) değerler: boş olmayan çevrilebilir alanlar.
     *
     * @return array<string, string|list<string>>
     */
    private function source(Model $model): array
    {
        return collect($model->getTranslatableAttributes())
            ->mapWithKeys(fn ($field) => [$field => $model->getTranslation($field, Language::SOURCE, false)])
            ->filter(fn ($value) => is_array($value) ? $value !== [] : filled($value))
            ->all();
    }

    /**
     * İngilizce metnin parmak izi. Yalnızca okunan yazıya bakar: düzenleyicinin değiştirdiği boşluk, satır sonu,
     * HTML etiketi/özelliği ya da &amp;nbsp; gibi biçim farkları çeviriyi "eski" yapmaz; kelime değişince yapar.
     */
    public function hash(Model $model): string
    {
        $normalize = function ($value, bool $html) use (&$normalize) {
            if (is_array($value)) {
                return array_map(fn ($v) => $normalize($v, $html), $value);
            }
            $text = (string) $value;
            if ($html) {
                $text = strip_tags(preg_replace('~<(br|/p|/h[1-6]|/li|/div|/tr|/td|/th|/caption|/blockquote)\b[^>]*>~i', ' ', $text));
            }
            $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');

            return trim(preg_replace('~[\s\x{00A0}\x{200B}]+~u', ' ', $text));
        };
        $source = collect($this->source($model))->map(fn ($value, $field) => $normalize($value, in_array($field, self::HTML_FIELDS, true)))->all();

        return hash('sha256', json_encode($source, JSON_UNESCAPED_UNICODE));
    }

    /** Eski (biçime duyarlı) parmak izi: yalnızca kayıtlı durumları yeni hesaba taşıyan migration için */
    public function legacyHash(Model $model): string
    {
        return hash('sha256', json_encode($this->source($model), JSON_UNESCAPED_UNICODE));
    }
}
