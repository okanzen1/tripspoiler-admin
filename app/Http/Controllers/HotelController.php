<?php

namespace App\Http\Controllers;

use App\Models\AffiliateClick;
use App\Models\City;
use App\Models\CityGuideSection;
use App\Models\HotelChoice;
use App\Models\Setting;
use App\Services\ImageUploader;
use App\Support\HotelFirms;
use App\Support\MissingImages;
use App\Support\Stays;
use Illuminate\Http\Request;

/** Oteller (sol menü, Aktiviteler'in altında): sitede aç/kapat; şehir seçilir, kart resimleri, rehber yazısı ve oteller açılır */
class HotelController extends Controller
{
    /** Üstte şehir seçilir (?sehir=), altında o şehir açılır; seçim oturumda kalır. Şehir ya da otel partneri yoksa boş ekran */
    public function index(Request $request)
    {
        $cities = City::visible()->orderByDesc('population')->get();
        $wanted = $request->integer('sehir') ?: (int) $request->session()->get('hotel_city');
        $city = $cities->firstWhere('id', $wanted) ?? $cities->first();
        if (!$city || HotelFirms::active()->isEmpty()) {
            return view('admin.hotels.empty', ['active' => Setting::get('travel_hotel_active') === '1']);
        }

        return $this->show($request, $city);
    }

    /**
     * Bir şehrin otelleri: Stay22'nin canlı listesi + bizim seçimlerimiz (HotelChoice). Listeden hiçbir şey saklanmaz;
     * sayfa tarayıcı önbelleğine de yazılmaz.
     */
    public function show(Request $request, City $city)
    {
        // Menü sayılarını tazeleyen arka plan isteği (live-refresh.js) Stay22'ye sormaz; ekrandaki liste yerinde kalır
        $background = $request->hasHeader('X-Live-Refresh');
        $request->session()->put('hotel_city', $city->id);
        $cards = HotelFirms::hasCards() ? HotelFirms::CARDS : [];
        if ($cards && !$background && ImageCenterController::allowed()) {
            HotelChoice::ensureCards($city); // resim düğmeleri kaydın numarasını ister
        }
        $cities = City::visible()->with('country')->orderByDesc('population')->get();
        $missing = MissingImages::hotelCardsByCity($cities->pluck('id')->all());
        $ready = Stays::ready();
        $choices = HotelChoice::where('city_id', $city->id)->orderBy('id')->get()->keyBy('hotel_id');
        $chosen = $choices->filter(fn (HotelChoice $choice) => $choice->featured || $choice->hidden)->pluck('hotel_id')->values();
        $stays = $ready && !$background ? Stays::forCity($city, $chosen->all()) : null;
        $order = $choices->where('featured', true)->pluck('hotel_id')->values()->flip();
        $listed = array_filter(array_column($stays ?? [], 'id'));

        return response()->view('admin.hotels.show', [
            'city' => $city->load('country'),
            'active' => Setting::get('travel_hotel_active') === '1',
            'ready' => $ready,
            'cards' => $cards,
            'cities' => $cities->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)->values(),
            'missing' => $missing,
            // sıradaki resmi eksik şehir (kalabalık şehirler önce)
            'nextCity' => $cities->first(fn ($row) => $row->id !== $city->id && ($missing[$row->id] ?? 0) > 0),
            'firms' => HotelFirms::active(),
            'clicks' => AffiliateClick::human()->where('type', 'hotel')->where('city_id', $city->id)->where('created_at', '>=', now()->subDays(30))->count(),
            'staySection' => CityGuideSection::where('city_id', $city->id)->whereHas('topic', fn ($q) => $q->where('key', 'stay'))->first(),
            'background' => $background,
            // öne alınanlar seçildikleri sırayla üstte, gerisi Stay22'nin sırasıyla (sitedeki gibi)
            'stays' => $stays === null ? null : collect($stays)->sortBy(fn ($stay) => $order[$stay['id'] ?? ''] ?? PHP_INT_MAX)->values(),
            'choices' => $choices,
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
    public function photo(Request $request, City $city)
    {
        abort_unless(ImageCenterController::allowed(), 403);
        $choice = $this->choice($request, $city);
        $choice->save(); // resim bu kaydın numarasına gelir

        return response()->json(['html' => view('admin.hotels._photo', ['choice' => $choice])->render()]);
    }

    /** Kendi resmimizi kaldır: otelin Stay22'deki fotoğrafı görünür */
    public function removePhoto(Request $request, City $city, ImageUploader $uploader)
    {
        abort_unless(ImageCenterController::allowed(), 403);
        $choice = $this->choice($request, $city);
        abort_unless($choice->exists, 404);
        $uploader->delete($choice->image);
        $choice->update(['image' => null]);

        return response()->json(['message' => $choice->isCard() ? __('Resim kaldırıldı.') : __('Resim kaldırıldı, otelin kendi fotoğrafı görünür.'), 'html' => view('admin.hotels._photo', ['choice' => $choice])->render()]);
    }

    private function choice(Request $request, City $city): HotelChoice
    {
        $data = $request->validate(['otel' => ['required', 'string', 'max:191']]);

        return HotelChoice::firstOrNew(['city_id' => $city->id, 'hotel_id' => $data['otel']])->setRelation('city', $city);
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
