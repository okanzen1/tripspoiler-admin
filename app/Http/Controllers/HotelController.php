<?php

namespace App\Http\Controllers;

use App\Models\AffiliateClick;
use App\Models\City;
use App\Models\HotelChoice;
use App\Models\Setting;
use App\Services\ImageUploader;
use App\Support\HotelFirms;
use App\Support\MissingImages;
use App\Support\Stays;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** Oteller (sol menü, Aktiviteler'in altında): sitede aç/kapat, şehir şehir firma bağlantıları ve tıklamalar */
class HotelController extends Controller
{
    /** Türkçe yazınca da bulunsun: şehrin (slug) Türkçe adı; kayıtta yalnızca İngilizcesi var */
    private const TURKISH = [
        'athens' => 'Atina', 'shanghai' => 'Şanghay', 'beijing' => 'Pekin', 'tokyo' => 'Tokyo', 'cairo' => 'Kahire', 'london' => 'Londra', 'seoul' => 'Seul',
        'singapore' => 'Singapur', 'rome' => 'Roma', 'bucharest' => 'Bükreş', 'warsaw' => 'Varşova', 'vienna' => 'Viyana', 'munich' => 'Münih', 'milan' => 'Milano',
        'prague' => 'Prag', 'copenhagen' => 'Kopenhag', 'brussels' => 'Brüksel', 'marrakesh' => 'Marakeş', 'naples' => 'Napoli', 'marseille' => 'Marsilya',
        'krakow' => 'Krakov', 'muscat' => 'Maskat', 'lisbon' => 'Lizbon', 'florence' => 'Floransa', 'venice' => 'Venedik', 'cappadocia' => 'Kapadokya',
        'crete' => 'Girit', 'rhodes' => 'Rodos', 'corfu' => 'Korfu', 'mykonos' => 'Mikonos', 'male' => 'Maldivler', 'new-york' => 'New York', 'cape-town' => 'Kap',
        'mexico-city' => 'Meksiko', 'sevilla' => 'Seville', 'zurich' => 'Zürih', 'lucerne' => 'Luzern', 'luxor' => 'Luksor', 'kyoto' => 'Kyoto',
    ];

    public function index(Request $request)
    {
        $clicks = AffiliateClick::human()->where('type', 'hotel')->where('created_at', '>=', now()->subDays(30))
            ->selectRaw('city_id, COUNT(*) as total')->groupBy('city_id')->pluck('total', 'city_id');
        $missing = MissingImages::hotelCardsByCity();
        // alfabetik; aksanlı ad da yerinde (Málaga, Zürich)
        $all = City::visible()->with('country')->get()->sortBy(fn ($city) => Str::lower(Str::ascii($city->name)))->values();

        // Arama harf ve aksan ayırmaz (şanghay, Sanghay); şehrin ve ülkenin İngilizce ve Türkçe adında arar
        $plain = fn (?string $text) => Str::lower(Str::ascii(trim((string) $text)));
        $search = trim((string) $request->query('search'));
        $status = in_array($request->query('status'), ['missing', 'done'], true) ? $request->query('status') : '';
        $country = $request->integer('country') ?: null;
        // şehir seçenekleri seçili ülkeninkiler; ülke değişince başka ülkenin şehri seçili kalmaz
        $cityOptions = $all->when($country, fn ($rows) => $rows->where('country_id', $country));
        $city = $cityOptions->firstWhere('id', $request->integer('city'))?->id;
        $found = $all
            ->when($city, fn ($rows) => $rows->where('id', $city))
            ->when($search !== '', fn ($rows) => $rows->filter(fn ($city) => str_contains($plain(implode(' | ', [$city->name, self::TURKISH[$city->slug] ?? '', $city->country?->name, $city->country?->name_tr])), $plain($search))))
            ->when($country, fn ($rows) => $rows->where('country_id', $country))
            ->when($status === 'missing', fn ($rows) => $rows->filter(fn ($city) => isset($missing[$city->id])))
            ->when($status === 'done', fn ($rows) => $rows->reject(fn ($city) => isset($missing[$city->id])))
            ->values();
        $page = LengthAwarePaginator::resolveCurrentPage();

        $rows = $found->forPage($page, 10);

        return view('admin.hotels.index', [
            'active' => Setting::get('travel_hotel_active') === '1',
            'firms' => HotelFirms::active(),
            'clicks' => $clicks,
            'cards' => HotelFirms::hasCards() ? count(HotelFirms::CARDS) : 0,
            'missing' => $missing,
            // genel kart resimleri: eksik sayısı (kart yalnızca site sahibinde; resim üretimi onda)
            'generalMissing' => HotelFirms::hasCards() && ImageCenterController::allowed() ? count(HotelFirms::CARDS) - HotelChoice::general()->whereNotNull('image')->count() : null,
            'cities' => (new LengthAwarePaginator($rows, $found->count(), 10, $page, ['path' => $request->url()]))->withQueryString(),
            'search' => $search,
            'status' => $status,
            'country' => $country,
            'city' => $city,
            'cityOptions' => $cityOptions->mapWithKeys(fn ($row) => [$row->id => trim($row->country?->flag . ' ' . $row->name)])->all(),
            'countries' => $all->pluck('country')->filter()->unique('id')->sortBy(fn ($row) => Str::ascii($row->name_tr))->mapWithKeys(fn ($row) => [$row->id => trim($row->flag . ' ' . $row->name_tr)])->all(),
            'total' => $all->count(),
        ]);
    }

    /** Genel kart resimleri: şehrin kendi resmi yoksa sitede bunlar görünür */
    public function general()
    {
        abort_unless(ImageCenterController::allowed() && HotelFirms::hasCards(), 404);

        HotelChoice::openCards(null);

        return view('admin.hotels.general', ['city' => null, 'cards' => HotelFirms::CARDS, 'choices' => HotelChoice::general(), 'general' => collect(), 'canMakeImages' => true]);
    }

    /**
     * Bir şehrin otelleri: Stay22'nin canlı listesi + bizim seçimlerimiz (HotelChoice). Listeden hiçbir şey saklanmaz;
     * sayfa tarayıcı önbelleğine de yazılmaz.
     */
    public function show(Request $request, City $city)
    {
        // Menü sayılarını tazeleyen arka plan isteği (live-refresh.js) Stay22'ye sormaz; ekrandaki liste yerinde kalır
        $background = $request->hasHeader('X-Live-Refresh');
        $ready = Stays::ready();
        if (!$background && HotelFirms::hasCards() && ImageCenterController::allowed()) {
            HotelChoice::openCards($city);
        }
        $choices = HotelChoice::where('city_id', $city->id)->orderBy('id')->get()->keyBy('hotel_id');
        $chosen = $choices->filter(fn (HotelChoice $choice) => $choice->featured || $choice->hidden)->pluck('hotel_id')->values();
        $stays = $ready && !$background ? Stays::forCity($city, $chosen->all()) : null;
        $order = $choices->where('featured', true)->pluck('hotel_id')->values()->flip();
        $listed = array_filter(array_column($stays ?? [], 'id'));

        return response()->view('admin.hotels.show', [
            'city' => $city->load('country'),
            'active' => Setting::get('travel_hotel_active') === '1',
            'ready' => $ready,
            'firms' => HotelFirms::active(),
            'cards' => HotelFirms::hasCards() ? HotelFirms::CARDS : [],
            'background' => $background,
            // öne alınanlar seçildikleri sırayla üstte, gerisi Stay22'nin sırasıyla (sitedeki gibi)
            'stays' => $stays === null ? null : collect($stays)->sortBy(fn ($stay) => $order[$stay['id'] ?? ''] ?? PHP_INT_MAX)->values(),
            'choices' => $choices,
            'general' => HotelChoice::general(),
            'gone' => $stays === null ? collect() : $choices->filter(fn (HotelChoice $choice) => $choice->hidden && !in_array($choice->hotel_id, $listed, true))->values(),
            'canMakeImages' => ImageCenterController::allowed(),
        ])->withHeaders(['Cache-Control' => 'no-store, private']);
    }

    /** Gizle / Göster */
    public function hide(Request $request, City $city)
    {
        $choice = $this->choice($request, $city);
        $choice->hidden = !$choice->hidden;
        $choice->save();

        return $this->answer($request, !$choice->hidden, $choice->hidden ? __('Otel gizlendi, sitede görünmez.') : __('Otel yeniden gösteriliyor.'));
    }

    /** Öne al */
    public function feature(Request $request, City $city)
    {
        $choice = $this->choice($request, $city);
        $choice->featured = !$choice->featured;
        $choice->save();

        return $this->answer($request, $choice->featured, $choice->featured ? __('Otel öne alındı.') : __('Otel öne alınanlardan çıkarıldı.'));
    }

    /** "Fotoğrafı değiştir": resim düğmeleri (resources/js/hotel-photo.js satıra koyar). Resim üretimi site sahibinde */
    public function photo(Request $request, ?City $city = null)
    {
        abort_unless(ImageCenterController::allowed(), 403);
        $choice = $this->choice($request, $city);
        $choice->save(); // resim bu kaydın numarasına gelir

        return response()->json(['html' => view('admin.hotels._photo', ['choice' => $choice])->render()]);
    }

    /** Kendi resmimizi kaldır: otelin Stay22'deki fotoğrafı görünür */
    public function removePhoto(Request $request, ImageUploader $uploader, ?City $city = null)
    {
        abort_unless(ImageCenterController::allowed(), 403);
        $choice = $this->choice($request, $city);
        abort_unless($choice->exists, 404);
        $uploader->delete($choice->image);
        $choice->update(['image' => null]);

        return response()->json(['message' => $choice->isCard() ? __('Resim kaldırıldı.') : __('Resim kaldırıldı, otelin kendi fotoğrafı görünür.'), 'html' => view('admin.hotels._photo', ['choice' => $choice])->render()]);
    }

    /** Şehir yoksa genel kart resmi: yalnızca kartlar (kart-booking…) */
    private function choice(Request $request, ?City $city): HotelChoice
    {
        $cards = array_map(fn ($code) => HotelChoice::CARD_PREFIX . $code, array_keys(HotelFirms::CARDS));
        $data = $request->validate(['otel' => ['required', 'string', 'max:191', ...($city?->exists ? [] : [Rule::in($cards)])]]);
        $city = $city?->exists ? $city : null;

        return HotelChoice::firstOrNew(['city_id' => $city?->id, 'hotel_id' => $data['otel']])->setRelation('city', $city);
    }

    private function answer(Request $request, bool $active, string $message)
    {
        return $request->expectsJson() ? response()->json(['active' => $active, 'message' => $message]) : back()->with('success', $message);
    }

    /** Sadece admin (route) */
    public function toggle(Request $request)
    {
        $active = Setting::get('travel_hotel_active') !== '1';
        if ($active && HotelFirms::active()->isEmpty()) {
            $message = __('Önce Yönetim › Partnerler\'de bir partnere Otel etiketi ve otel adresi ekle.');

            return $request->expectsJson() ? response()->json(['active' => false, 'message' => $message], 422) : back()->with('error', $message);
        }
        Setting::put('travel_hotel_active', $active ? '1' : '0');
        $message = $active ? __('Oteller sitede açıldı.') : __('Oteller siteden kaldırıldı.');

        return $request->expectsJson() ? response()->json(['active' => $active, 'message' => $message]) : back()->with('success', $message);
    }
}
