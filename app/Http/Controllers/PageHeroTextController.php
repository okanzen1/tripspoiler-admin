<?php

namespace App\Http\Controllers;

use App\Models\Page;
use App\Models\SectionText;
use App\Models\Setting;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Sayfa hero'su (Aktiviteler, Şehirler, Blog): yazılar (section_texts "hero_{sayfa}", 12 dil) ve görünüm
 * (Setting "banner_{sayfa}_focus" kadraj, "banner_{sayfa}_overlay" karartma). Yazılarda :city seçili şehrin adı olur.
 */
class PageHeroTextController extends Controller
{
    /** Sayfa → alanlar: alan => [etiket, ipucu, örnek, en fazla] */
    public const FIELDS = [
        'activities' => [
            'eyebrow' => ['Üst etiket', 'Başlığın üstündeki küçük kırmızı yazı.', 'Activities', 40],
            'title' => ['Başlık', 'Şehrin geleceği yere :city yaz, orada kırmızıyla görünür (ör. "Things to do in :city"). Yazmazsan şehir başlığın altına gelir.', 'Things to do in :city', 60],
            'description' => ['Açıklama', 'Başlığın altındaki kısa yazı.', 'Hand-picked tickets, tours and city cards…', 260],
        ],
        // örnekler sitedeki varsayılan metinle aynı (tripspoiler: lang/en/hotels.php)
        'hotels' => [
            'eyebrow' => ['Üst etiket', 'Başlığın üstündeki küçük kırmızı yazı.', 'Hotels', 40],
            'title' => ['Başlık', 'Şehrin geleceği yere :city yaz, orada kırmızıyla görünür (ör. "Hotels in :city"). Yazmazsan şehir başlığın altına gelir.', 'Hotels in :city', 60],
            'description' => ['Açıklama', 'Başlığın altındaki kısa yazı. Oda satmıyoruz: rezervasyon ortağımızın sitesinde yapılır.', 'Well-rated hotels and apartments in :city, with guest scores from our booking partner. Pick one you like and book it on their website.', 260],
        ],
        'cities' => [
            'eyebrow' => ['Üst etiket', 'Şehir adının üstündeki küçük kırmızı yazı.', 'City guide', 40],
            'title' => ['Varsayılan başlık', 'Şehrin rehberinde genel giriş başlığı yoksa bu görünür. :city şehrin adı olur.', ':city travel guide', 120],
            'description' => ['Varsayılan açıklama', 'Şehrin rehberinde genel giriş açıklaması yoksa bu görünür.', 'Everything you need for :city…', 400],
        ],
        'privacy' => [
            'eyebrow' => ['Üst etiket', 'Başlığın üstündeki yeşil etiket.', 'Privacy', 40],
            'title' => ['Başlık', 'Büyük başlık.', 'Your privacy, explained simply', 80],
            'description' => ['Açıklama', 'Başlığın altındaki kısa yazı.', 'No legal jungle…', 260],
        ],
        'reviews' => [
            'eyebrow' => ['Üst etiket', 'Başlığın üstündeki sarı etiket.', 'Reviews', 40],
            'title' => ['Başlık', 'Büyük başlığın beyaz kısmı.', 'What travellers', 60],
            'title_highlight' => ['Vurgulu kısım', 'Başlığın kırmızı devamı.', 'say about us', 60],
            'description' => ['Açıklama', 'Başlığın altındaki kısa yazı.', 'Real experiences from people who planned…', 260],
        ],
        'about' => [
            'eyebrow' => ['Üst etiket', 'Başlığın üstündeki küçük kırmızı yazı.', 'About us', 40],
            'title' => ['Başlık', 'Büyük beyaz başlık.', 'We spoil your trip', 60],
            'description' => ['Açıklama', 'Solunda kırmızı çizgi olan kısa yazı.', 'TripSpoiler is an independent travel guide…', 300],
        ],
        'contact' => [
            'eyebrow' => ['Üst etiket', 'Başlığın üstündeki küçük kırmızı yazı.', 'Contact', 40],
            'title' => ['Başlık', 'Büyük beyaz başlık.', 'Let’s talk', 60],
            'title_highlight' => ['Alt satır', 'Büyük başlığın altındaki soluk yazı; başlıkla birlikte bir cümle gibi okunur. Boş bırakırsan görünmez.', 'about your trip', 60],
            'description' => ['Açıklama', 'Solunda kırmızı çizgi olan kısa yazı.', 'A question about a city, an idea…', 260],
        ],
        'plan' => [
            'eyebrow' => ['Üst etiket', 'Başlığın üstündeki küçük kırmızı yazı.', 'Plan your trip', 40],
            'title' => ['Başlık', 'Büyük beyaz başlık.', 'Tell us about', 60],
            'title_highlight' => ['Vurgulu kısım', 'Başlığın kırmızı devamı.', 'your trip', 60],
            'description' => ['Açıklama', 'Başlığın altındaki kısa yazı.', 'Answer a few quick questions and we will help you…', 300],
        ],
        'shop' => [
            'eyebrow' => ['Üst etiket', 'Başlığın üstündeki küçük kırmızı yazı.', 'Shop', 40],
            'title' => ['Başlık', 'Büyük beyaz başlık.', 'Local finds', 60],
            'title_highlight' => ['Vurgulu kısım', 'Başlığın kırmızı devamı.', 'we love', 60],
            'description' => ['Açıklama', 'Başlığın altındaki kısa yazı. "Satış yapmıyoruz, tanıtıyoruz" mesajı burada da geçsin.', 'Hand-picked products from local makers. We don\'t sell them ourselves: send a request and the seller gets back to you through TripSpoiler.', 300],
        ],
        'campaigns' => [
            'eyebrow' => ['Üst etiket', 'Başlığın üstündeki küçük etiket.', 'Deals', 40],
            'title' => ['Başlık', 'Büyük başlık.', 'Travel deals & discount codes', 80],
            'description' => ['Açıklama', 'Başlığın altındaki kısa yazı.', 'Exclusive codes from our partners…', 260],
        ],
        'weather' => [
            'eyebrow' => ['Üst etiket', 'Başlığın üstündeki küçük etiket.', 'Weather', 40],
            'title' => ['Başlık', 'Büyük başlık.', 'Weather in your destinations', 80],
            'description' => ['Açıklama', 'Başlığın altındaki kısa yazı.', 'Today’s weather and the 7-day forecast for every city…', 260],
        ],
        'time' => [
            'eyebrow' => ['Üst etiket', 'Başlığın üstündeki küçük etiket.', 'Local time', 40],
            'title' => ['Başlık (şehir seçili değilken)', 'Büyük başlık; şehir seçiliyse şehrin adı görünür.', 'World clock', 80],
            'description' => ['Açıklama', 'Başlığın altındaki kısa yazı.', 'The exact local time, the time difference with you and the best hours to call…', 260],
        ],
        'rates' => [
            'eyebrow' => ['Üst etiket', 'Başlığın üstündeki küçük kırmızı yazı.', 'Exchange rates', 40],
            'title' => ['Başlık', 'Büyük başlık.', 'Currency converter for your trip', 80],
            'description' => ['Açıklama', 'Başlığın altındaki kısa yazı.', 'Check today’s rates for the cities you visit…', 260],
        ],
        'blog' => [
            'eyebrow' => ['Üst etiket', 'Başlığın üstündeki küçük kırmızı yazı.', 'Travel guides', 40],
            'title' => ['Alt başlık', 'Büyük şehir adının altındaki soluk yazı.', 'guides', 60],
            'description' => ['Açıklama', 'Solunda kırmızı çizgi olan kısa yazı.', 'Practical, honest articles…', 260],
        ],
    ];

    /** Fotoğraflı hero'su olan sayfalar (kadraj + karartma) */
    // Blog, İletişim ve Gizlilik'te fotoğraflı banner yok: kadraj/karartma ayarı orada bir şeyi değiştirmez, gösterilmez
    public const VISUAL = ['activities', 'hotels', 'cities', 'about', 'reviews', 'weather', 'time', 'plan', 'shop'];

    public const OVERLAYS = ['soft', 'medium', 'strong'];

    public function edit(Page $page)
    {
        abort_unless(isset(self::FIELDS[$page->key]), 404);

        // Resimler (Aktiviteler, Oteller, Şehirler): genel + şehre özel; liste satırlarında
        $spec = PageHeroController::SPECS[$page->key] ?? null;
        $banners = $spec ? \App\Models\PageBanner::where('page_key', $page->key)->get() : collect();
        $rowCities = self::rowCities($page->key);
        // Oteller: kendi resmi / görünüm ayarı yokken sitede Aktiviteler'inki kullanılır; burada da o görünsün
        $fallbackKey = PageHeroController::FALLBACK[$page->key] ?? null;
        $fallback = $fallbackKey && !$banners->firstWhere('city_id', null)?->image ? \App\Models\PageBanner::where('page_key', $fallbackKey)->get() : collect();
        $lookKey = $fallbackKey && Setting::get("banner_{$page->key}_focus") === null && Setting::get("banner_{$page->key}_overlay") === null ? $fallbackKey : $page->key;

        return view('admin.pages.hero-text', [
            'page' => $page,
            'fields' => self::FIELDS[$page->key],
            'model' => SectionText::for("hero_{$page->key}"),
            'visual' => in_array($page->key, self::VISUAL, true),
            'focus' => (int) (Setting::get("banner_{$lookKey}_focus") ?? 50),
            'overlay' => in_array(Setting::get("banner_{$lookKey}_overlay"), self::OVERLAYS, true) ? Setting::get("banner_{$lookKey}_overlay") : 'medium',
            // Blog: şehir başına kemerler (Setting "blog_hero_{şehir}" = "orta,sol,sağ" yazı id'leri; boş = sıralamaya göre)
            'archCities' => $page->key === 'blog'
                ? \App\Models\City::with(['country', 'blogs' => fn ($q) => $q->orderByRaw('sort_order = 0 desc')->orderBy('sort_order')->orderByDesc('published_at')])->whereHas('blogs')->orderBy('name')->get()
                    ->map(fn ($city) => ['city' => $city, 'values' => array_pad(explode(',', (string) Setting::get("blog_hero_{$city->id}")), 3, '')])
                : collect(),
            // Şehirler: şehir başına fotoğraf üstündeki iki kart (city_guides.hero_cards "sol,sağ"; boş = otomatik, 0 = gösterme)
            'cardCities' => $page->key === 'cities'
                ? \App\Models\City::with(['country', 'guide', 'guideSections.topic'])->whereHas('guideSections')->orderBy('name')->get()
                    ->map(fn ($city) => ['city' => $city, 'values' => array_pad(explode(',', (string) $city->guide?->hero_cards), 2, ''), 'sections' => $city->guideSections->filter->isWritten()])
                    ->filter(fn ($row) => $row['sections']->isNotEmpty())->values()
                : collect(),
            'spec' => $spec,
            'general' => $banners->firstWhere('city_id', null),
            'cityBanners' => $banners->whereNotNull('city_id')->keyBy('city_id'),
            'fallbackBanners' => $fallback->whereNotNull('city_id')->keyBy('city_id'),
            'rowCities' => $rowCities,
            'maxMb' => SiteSettingsController::MAX_KB / 1024,
            // Yorumlar: banner'daki üç yorum kartı (Setting "reviews_hero_cards": boş = otomatik, "0" = gösterme, "1,5,3" = seçilenler)
            'reviewCards' => $page->key === 'reviews' ? \App\Models\Review::approved()->latest()->get() : collect(),
            'reviewCardsValue' => (string) Setting::get('reviews_hero_cards'),
            'preview' => \App\Services\ImageUploader::url(\App\Models\PageBanner::where('page_key', $page->key)->whereNull('city_id')->value('image') ?: $fallback->firstWhere('city_id', null)?->image ?: Setting::get('hero_image'), 'md'),
        ]);
    }

    public function update(Request $request, Page $page)
    {
        abort_unless(isset(self::FIELDS[$page->key]), 404);
        $fields = self::FIELDS[$page->key];

        $rules = collect($fields)->mapWithKeys(fn ($f, $name) => [$name => ['nullable', 'string', 'max:' . $f[3]]])->all();
        if (in_array($page->key, self::VISUAL, true)) {
            $rules['focus'] = ['required', 'integer', 'between:0,100'];
            $rules['overlay'] = ['required', Rule::in(self::OVERLAYS)];
        }
        if ($page->key === 'cities') {
            $rules['cards'] = ['array'];
            $rules['cards.*'] = ['array', 'max:2'];
            $rules['cards.*.*'] = ['nullable', 'string', 'max:10'];
        }
        if ($page->key === 'reviews') {
            $rules['review_cards_mode'] = ['nullable', Rule::in(['auto', 'hide', 'pick'])];
            $rules['review_cards'] = ['array', 'max:3'];
            $rules['review_cards.*'] = ['nullable', 'integer'];
        }
        if ($page->key === 'blog') {
            $rules['arches'] = ['array'];
            $rules['arches.*'] = ['array', 'max:3'];
            $rules['arches.*.*'] = ['nullable', 'integer'];
        }
        $data = $request->validate($rules);

        if (isset(PageHeroController::SPECS[$page->key])) {
            app(PageHeroController::class)->saveImages($request, $page);
        }

        if ($page->key === 'reviews') {
            $ids = array_values(array_filter(array_map('intval', $data['review_cards'] ?? []), fn ($id) => \App\Models\Review::approved()->whereKey($id)->exists()));
            Setting::put('reviews_hero_cards', match ($data['review_cards_mode'] ?? 'auto') {
                'hide' => '0',
                'pick' => $ids ? implode(',', array_unique($ids)) : null,
                default => null,
            });
        }

        foreach ($data['cards'] ?? [] as $cityId => $values) {
            $city = \App\Models\City::find((int) $cityId);
            if (!$city) {
                continue;
            }
            $values = array_map(fn ($v) => $v === '0' ? '0' : ($city->guideSections()->whereKey((int) $v)->exists() ? (string) (int) $v : ''), array_pad(array_values($values), 2, ''));
            \App\Models\CityGuide::firstOrNew(['city_id' => $city->id])->fill(['hero_cards' => array_filter($values, 'strlen') ? implode(',', $values) : null])->save();
        }

        foreach ($data['arches'] ?? [] as $cityId => $ids) {
            $ids = array_map(fn ($id) => \App\Models\Blog::whereHas('cities', fn ($q) => $q->whereKey((int) $cityId))->whereKey((int) $id)->exists() ? (string) (int) $id : '', array_pad(array_values($ids), 3, ''));
            Setting::put('blog_hero_' . (int) $cityId, array_filter($ids, 'strlen') ? implode(',', $ids) : null);
        }

        $record = SectionText::for("hero_{$page->key}");
        foreach (array_keys($fields) as $field) {
            filled($data[$field] ?? null) ? $record->setTranslation($field, 'en', trim($data[$field])) : $record->forgetTranslation($field, 'en');
        }
        $record->save();

        if (isset($data['focus'])) {
            Setting::put("banner_{$page->key}_focus", (string) $data['focus']);
            Setting::put("banner_{$page->key}_overlay", $data['overlay']);
        }

        return back()->with('success', __(':page hero ayarları kaydedildi. Boş bıraktığın yazıda varsayılan metin görünür.', ['page' => $page->name]));
    }

    /** Hero sayfasında şehre özel resim satırları olan şehirler (Aktiviteler, Oteller, Şehirler) */
    public static function rowCities(string $pageKey, bool $idsOnly = false): \Illuminate\Support\Collection
    {
        if ($idsOnly) {
            return match ($pageKey) {
                'activities' => \App\Models\City::has('activities')->pluck('id'),
                'hotels' => \App\Models\City::visible()->pluck('id'),
                'cities' => \App\Models\City::where(fn ($q) => $q->where('active', true)->orHas('activities'))->pluck('id'),
                default => collect(),
            };
        }

        return match ($pageKey) {
            'activities' => \App\Models\City::with('country')->withCount('activities')->has('activities')->orderByDesc('activities_count')->orderBy('name')->get(),
            // oteller bütün yayındaki şehirlerde var
            'hotels' => \App\Models\City::visible()->with('country')->withCount('activities')->orderByDesc('activities_count')->orderBy('name')->get(),
            'cities' => \App\Models\City::with(['country', 'guide', 'guideSections.topic'])->withCount('activities')->where(fn ($q) => $q->where('active', true)->orHas('activities'))->orderByDesc('activities_count')->orderBy('name')->get(),
            default => collect(),
        };
    }
}
