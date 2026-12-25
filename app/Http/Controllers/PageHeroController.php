<?php

namespace App\Http\Controllers;

use App\Models\City;
use App\Models\ImageHistory;
use App\Models\Page;
use App\Models\PageBanner;
use App\Services\ImageUploader;
use Illuminate\Http\Request;

/**
 * Sayfa banner resimleri (Aktiviteler, Oteller, Şehirler): genel resim + isteğe bağlı her şehre ayrı resim;
 * her biri için ayrıca telefon resmi. Sıra: şehrin resmi → sayfanın genel resmi → anasayfa hero'su.
 */
class PageHeroController extends Controller
{
    /**
     * Sayfaya göre ölçüler ve anlatım. desktop/mobile: [önerilen, en az] (genişlik × yükseklik).
     */
    public const SPECS = [
        'time' => [
            'desktop' => [[2400, 1000], [1600, 600]],
            'mobile' => [[1080, 1350], [720, 900]],
            'ratio' => 'aspect-[12/5]',
            'preview_width' => 'max-w-2xl',
            'mobile_ratio' => 'aspect-[4/5]',
            'layout' => 'Fotoğraf yerel saat sayfasının üstünü kaplar, koyulaştırılır; solda yazılar ve şehir seçici, sağda büyük canlı saat durur. Resim yüklemezsen seçili şehrin kendi banner resmi kullanılır.',
        ],
        'plan' => [
            'desktop' => [[2400, 1100], [1600, 700]],
            'mobile' => [[1080, 1350], [720, 900]],
            'ratio' => 'aspect-[24/11]',
            'preview_width' => 'max-w-2xl',
            'mobile_ratio' => 'aspect-[4/5]',
            'layout' => 'Fotoğraf Gezini planla sayfasının üstünü kaplar ve koyulaştırılır; solda başlık ve güven rozetleri, sağda talep sorgulama kutusu durur. Form kartı resmin alt kısmına biner. Geniş bir şehir ya da yolculuk manzarası iyi gider.',
        ],
        'shop' => [
            'desktop' => [[2400, 1100], [1600, 700]],
            'mobile' => [[1080, 1350], [720, 900]],
            'ratio' => 'aspect-[24/11]',
            'preview_width' => 'max-w-2xl',
            'mobile_ratio' => 'aspect-[4/5]',
            'layout' => 'Fotoğraf Mağaza sayfasının üstünü kaplar ve koyulaştırılır; solda başlık ve güven rozetleri durur. Bir çarşı, atölye ya da yerel ürünlerin olduğu sıcak bir sahne iyi gider.',
        ],
        'weather' => [
            'desktop' => [[2400, 1000], [1600, 600]],
            'mobile' => [[1080, 1350], [720, 900]],
            'ratio' => 'aspect-[12/5]',
            'preview_width' => 'max-w-2xl',
            'mobile_ratio' => 'aspect-[4/5]',
            'layout' => 'Fotoğraf hava durumu sayfasının üstünü kaplar, koyulaştırılır; solda yazılar, sağda şehrin anlık havası durur. Resim yüklemezsen seçili şehrin kendi banner resmi kullanılır.',
        ],
        'activities' => [
            'desktop' => [[2400, 1000], [1600, 600]],
            'mobile' => [[1080, 1350], [720, 900]],
            'ratio' => 'aspect-[12/5]',
            'preview_width' => 'max-w-2xl',
            'mobile_ratio' => 'aspect-[4/5]',
            'layout' => 'Fotoğraf sayfanın üstünü tamamen kaplar; sol tarafa yazılar gelir ve resim biraz koyulaştırılır. Şehri tanıtan, ortası ve sağı dolu bir manzara en iyi sonucu verir.',
        ],
        'hotels' => [
            'desktop' => [[2400, 1000], [1600, 600]],
            'mobile' => [[1080, 1350], [720, 900]],
            'ratio' => 'aspect-[12/5]',
            'preview_width' => 'max-w-2xl',
            'mobile_ratio' => 'aspect-[4/5]',
            'layout' => 'Fotoğraf Oteller sayfasının üstünü tamamen kaplar; sol tarafa yazılar gelir ve resim biraz koyulaştırılır. Şehri tanıtan, ortası ve sağı dolu bir manzara en iyi sonucu verir.',
        ],
        'reviews' => [
            'desktop' => [[2400, 1000], [1600, 600]],
            'mobile' => [[1080, 1350], [720, 900]],
            'ratio' => 'aspect-[12/5]',
            'preview_width' => 'max-w-2xl',
            'mobile_ratio' => 'aspect-[4/5]',
            'layout' => 'Fotoğraf sayfanın üstünü tamamen kaplar; solda yazılar, sağda puan kartı durur ve resim koyulaştırılır. Mutlu gezginler ya da bir şehir manzarası iyi gider.',
        ],
        'about' => [
            'desktop' => [[2400, 1200], [1600, 800]],
            'mobile' => [[1080, 1350], [720, 900]],
            'ratio' => 'aspect-[2/1]',
            'preview_width' => 'max-w-2xl',
            'mobile_ratio' => 'aspect-[4/5]',
            'layout' => 'Fotoğraf köşeleri yuvarlak büyük bir kart olarak sayfanın üstünü kaplar; yazılar sol alta gelir ve alt kısım koyulaştırılır. Ekibi, bir şehri ya da yolculuğu anlatan sıcak bir fotoğraf seç.',
        ],
        'cities' => [
            'desktop' => [[2000, 1600], [1200, 960]],
            'mobile' => [[1200, 900], [800, 600]],
            'ratio' => 'aspect-[5/4]',
            'preview_width' => 'max-w-sm',
            'mobile_ratio' => 'aspect-[4/3]',
            'layout' => 'Fotoğraf sağda, köşeleri yuvarlak büyük bir kart olarak görünür; üstüne rehberden küçük kartlar biner. Şehri tek karede anlatan, net bir manzara seç.',
        ],
    ];

    /** Kendi resmi yüklenmemişken sitede resimleri kullanılan sayfa (tripspoiler: HotelController, PageBanner::urls) */
    public const FALLBACK = ['hotels' => 'activities'];

    public function __construct(private ImageUploader $uploader) {}

    /** Eski adres: banner resimleri artık Hero alanı ekranında */
    public function edit(Page $page)
    {
        return redirect()->route('pages.hero-text', $page);
    }

    /**
     * Resimler (Hero alanı formundan çağrılır): genel + şehre özel, masaüstü ve telefon. Doğrulama hatası formda görünür.
     */
    public function saveImages(Request $request, Page $page): void
    {
        $spec = self::SPECS[$page->key];

        $desktop = ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:' . SiteSettingsController::MAX_KB, 'dimensions:min_width=' . $spec['desktop'][1][0] . ',min_height=' . $spec['desktop'][1][1]];
        $mobile = ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:' . SiteSettingsController::MAX_KB, 'dimensions:min_width=' . $spec['mobile'][1][0] . ',min_height=' . $spec['mobile'][1][1]];
        $desktopMessage = __('Masaüstü resmi en az :w × :h piksel olmalı.', ['w' => $spec['desktop'][1][0], 'h' => $spec['desktop'][1][1]]);
        $mobileMessage = __('Telefon resmi en az :w × :h piksel olmalı.', ['w' => $spec['mobile'][1][0], 'h' => $spec['mobile'][1][1]]);

        $request->validate([
            'general' => $desktop,
            'general_mobile' => $mobile,
            'general_focus' => ['nullable', 'integer', 'between:0,100'],
            'city' => ['array'],
            'city.*' => $desktop,
            'city_mobile' => ['array'],
            'city_mobile.*' => $mobile,
            'city_focus' => ['array'],
            'city_focus.*' => ['nullable', 'integer', 'between:0,100'],
            'remove' => ['array'],
        ], [
            'general.dimensions' => $desktopMessage,
            'city.*.dimensions' => $desktopMessage,
            'general_mobile.dimensions' => $mobileMessage,
            'city_mobile.*.dimensions' => $mobileMessage,
            'max' => __('Görsel en fazla :max MB olabilir.', ['max' => SiteSettingsController::MAX_KB / 1024]),
        ]);

        ini_set('memory_limit', '512M');

        $this->save($page->key, null, $request->file('general'), $request->file('general_mobile'),
            $request->boolean('remove.general'), $request->boolean('remove.general_mobile'),
            $request->filled('general_focus') ? (int) $request->input('general_focus') : null);

        $ids = array_unique([
            ...array_keys($request->file('city', [])),
            ...array_keys($request->file('city_mobile', [])),
            ...array_keys((array) $request->input('remove.city', [])),
            ...array_keys((array) $request->input('remove.city_mobile', [])),
            ...array_keys((array) $request->input('city_focus', [])),
        ]);
        // Sayfa kadrajı (aynı istekte değişmiş olabilir): resmi olmayan şehirde bundan farklı kadraj "şehre özel" sayılır
        $pageFocus = (int) ($request->input('focus') ?? \App\Models\Setting::get("banner_{$page->key}_focus") ?? 50);
        foreach (City::whereIn('id', $ids)->pluck('id') as $id) {
            $this->save($page->key, $id, $request->file("city.{$id}"), $request->file("city_mobile.{$id}"),
                $request->boolean("remove.city.{$id}"), $request->boolean("remove.city_mobile.{$id}"),
                $request->filled("city_focus.{$id}") ? (int) $request->input("city_focus.{$id}") : null, $pageFocus);
        }
    }

    /**
     * Tek resim alanı (genel ya da bir şehir): yeni dosya yüklenir ya da kaldırılır; ikisi de boşalırsa kayıt silinir.
     */
    private function save(string $pageKey, ?int $cityId, $desktop, $mobile, bool $removeDesktop, bool $removeMobile, ?int $focus = null, ?int $pageFocus = null): void
    {
        if (!$desktop && !$mobile && !$removeDesktop && !$removeMobile && $focus === null) {
            return;
        }

        $banner = PageBanner::firstOrNew(['page_key' => $pageKey, 'city_id' => $cityId]);
        // değiştirilen ya da kaldırılan resim silinmez: resim geçmişinde kalır, "Önceki resimler"den geri seçilir
        $slot = ImageHistory::bannerSlot($pageKey, $cityId);
        $mobileSlot = ImageHistory::bannerSlot($pageKey, $cityId, true);

        if ($desktop) {
            ImageHistory::remember($slot, $banner->image);
            $banner->image = $this->uploader->hero($desktop);
            ImageHistory::remember($slot, $banner->image);
        } elseif ($removeDesktop && $banner->image) {
            ImageHistory::remember($slot, $banner->image);
            $banner->image = null;
        }

        if ($mobile) {
            ImageHistory::remember($mobileSlot, $banner->image_mobile);
            $banner->image_mobile = $this->uploader->heroMobile($mobile);
            ImageHistory::remember($mobileSlot, $banner->image_mobile);
        } elseif ($removeMobile && $banner->image_mobile) {
            ImageHistory::remember($mobileSlot, $banner->image_mobile);
            $banner->image_mobile = null;
        }

        if ($focus !== null) {
            $banner->focus = $focus;
        } elseif (!$banner->focus) {
            $banner->focus = 50;
        }

        // Resmi olmayan şehir de kendi kadrajını saklayabilir: genel resim o şehirde böyle kırpılır (site: PageBanner::urls).
        // Sayfa kadrajıyla aynıysa saklanmaz; şehir sayfa kadrajını izlemeye devam eder.
        $customFocus = $cityId && $pageFocus !== null && $banner->focus !== null && (int) $banner->focus !== $pageFocus;

        if ($banner->image || $banner->image_mobile || $customFocus) {
            $banner->save();
        } elseif ($banner->exists) {
            $banner->delete();
        }
    }
}
