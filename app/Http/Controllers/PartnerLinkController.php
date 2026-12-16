<?php

namespace App\Http\Controllers;

use App\Models\City;
use App\Models\Partner;
use App\Models\PartnerLink;
use App\Services\ImageUploader;
use Illuminate\Http\Request;

/**
 * Aktiviteler › Partner bağlantıları: aktivite listesinin sonunda "Aradığını bulamadın mı?" kartları
 * (detay sayfası yok, partnerin şehir sayfasına doğrudan gider).
 */
class PartnerLinkController extends Controller
{
    public function __construct(private ImageUploader $uploader) {}

    public function index()
    {
        $links = PartnerLink::with(['city.country', 'partner'])->orderBy('sort_order')->orderBy('id')->get();
        $links->each(fn (PartnerLink $link) => $link->setAttribute('ai_title', self::aiTitle($link, $links)));

        return view('admin.partner-links.index', [
            'links' => $links,
            // "Resimsizleri ChatGPT'de üret" kartı: resmi olmayan kartlar sırayla tek tek
            'imageJobs' => $links->whereNull('image_path')->map(fn (PartnerLink $link) => [
                'key' => route('chatgpt-image.status', ['partner_link', $link->id]),
                'title' => $link->ai_title,
                'context' => self::AI_CONTEXT,
                'auto' => \App\Support\QuickCover::autoUrl('partner_link', $link->id),
            ])->values(),
        ]);
    }

    /** ChatGPT tarifi: kartın yazıları resmin üstünde durur */
    public const AI_CONTEXT = 'Vertical background photo of a "Didn\'t find what you\'re looking for? More activities in this city" card on a travel website. '
        . 'Layout of the card on top of the photo: a white box with the partner logo in the top-left corner and a small round arrow icon in the top-right corner, so keep both top corners simple and uncluttered; '
        . 'the main subject (the city\'s signature sight) sits in the upper and middle part of the frame; '
        . 'the lower 40% must be calm and fairly dark (water, shadowed street, plain sky or square) because white text and a white button sit on it; '
        . 'on phones the card is narrower and the sides get cropped, so nothing important near the left or right edges; '
        . 'warm, vibrant golden-hour light preferred; no close-up faces';

    /**
     * Resmin konusu. Aynı şehrin ikinci kartı (ör. Megapass'in yanında GetYourGuide) aynı manzarayı almasın.
     */
    public static function aiTitle(PartnerLink $link, $links): string
    {
        $city = $link->city?->name ?? 'a famous European city';
        $index = $links->where('city_id', $link->city_id)->values()->search(fn ($other) => $other->id === $link->id);

        return match ((int) $index) {
            0 => "{$city}: its most famous landmarks and skyline",
            1 => "{$city}: a different famous view, a lively historic street, square or waterfront typical of the city",
            default => "{$city}: a typical local scene from another part of the city",
        };
    }

    public function create()
    {
        return view('admin.partner-links.form', $this->formData(new PartnerLink(['active' => true])));
    }

    public function store(Request $request)
    {
        $link = PartnerLink::create([...$this->validated($request), 'sort_order' => (int) PartnerLink::max('sort_order') + 1]);
        $this->saveImage($link, $request);

        return redirect()->route('partner-links.index')->with('success', __('":name" bağlantısı eklendi.', ['name' => $link->partner->name]));
    }

    public function edit(PartnerLink $partnerLink)
    {
        return view('admin.partner-links.form', $this->formData($partnerLink));
    }

    public function update(Request $request, PartnerLink $partnerLink)
    {
        $partnerLink->update($this->validated($request));
        $this->saveImage($partnerLink, $request);

        return redirect()->route('partner-links.index')->with('success', __('Değişiklikler kaydedildi.'));
    }

    public function destroy(PartnerLink $partnerLink)
    {
        $this->uploader->delete($partnerLink->image_path);
        $partnerLink->delete();

        return back()->with('success', __('Bağlantı silindi.'));
    }

    public function toggle(Request $request, PartnerLink $partnerLink)
    {
        $partnerLink->update(['active' => !$partnerLink->active]);
        $message = __($partnerLink->active ? 'Bağlantı yayına alındı.' : 'Bağlantı yayından kaldırıldı.');

        return $request->expectsJson()
            ? response()->json(['active' => $partnerLink->active, 'message' => $message])
            : back()->with('success', $message);
    }

    /** Oklarla sıra (yukarı / aşağı) */
    public function move(Request $request, PartnerLink $partnerLink)
    {
        $step = $request->integer('step') < 0 ? -1 : 1;
        $all = PartnerLink::orderBy('sort_order')->orderBy('id')->pluck('id')->values();
        $i = $all->search($partnerLink->id);
        $j = $i + $step;
        if ($j >= 0 && $j < $all->count()) {
            [$all[$i], $all[$j]] = [$all[$j], $all[$i]];
            foreach ($all as $position => $id) {
                PartnerLink::whereKey($id)->update(['sort_order' => $position + 1]);
            }
        }

        return back();
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'city_id' => ['nullable', 'exists:cities,id'],
            'partner_id' => ['required', 'exists:partners,id'],
            // boşsa partnerin kendi sitesi kullanılır; partnerin sitesi de yoksa bağlantı şart
            'url' => ['nullable', 'url:https,http', 'max:1000', \Illuminate\Validation\Rule::requiredIf(fn () => blank(Partner::find($request->input('partner_id'))?->website))],
            'count_label' => ['nullable', 'string', 'max:20'],
            'type' => ['nullable', 'in:' . implode(',', array_keys(PartnerLink::TYPES))],
            'image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'image_focus' => ['nullable', 'integer', 'between:0,100'],
        ], ['url.required' => __('Bu partnerin sitesi kayıtlı değil; bağlantıyı yaz ya da Partnerler\'de partnerin sitesini ekle.')], ['city_id' => __('şehir'), 'partner_id' => __('partner'), 'url' => __('bağlantı'), 'count_label' => __('aktivite sayısı'), 'image' => __('resim')]);
        unset($data['image']);

        $data['image_focus'] = (int) ($data['image_focus'] ?? 50);
        $data['url'] = trim((string) ($data['url'] ?? '')) ?: null;

        return [...$data, 'type' => ($data['type'] ?? null) ?: null, 'city_id' => ($data['city_id'] ?? null) ?: null, 'count_label' => trim((string) ($data['count_label'] ?? '')) ?: null, 'active' => $request->boolean('active')];
    }

    /** Kart resmi: yüklenirse eskisinin yerine geçer, "Kaldır" ile silinir */
    private function saveImage(PartnerLink $link, Request $request): void
    {
        if ($request->hasFile('image')) {
            $link->update(['image_path' => $this->uploader->cover($request->file('image'), replace: $link->image_path)]);
        } elseif ($request->boolean('remove_image') && $link->image_path) {
            $this->uploader->delete($link->image_path);
            $link->update(['image_path' => null]);
        }
    }

    private function formData(PartnerLink $link): array
    {
        return [
            'link' => $link,
            'cities' => City::with('country')->where(fn ($q) => $q->whereHas('country', fn ($c) => $c->where('active', true))->orWhere('id', $link->city_id))
                ->orderByDesc('active')->orderBy('name')->get(),
            'partners' => Partner::orderByDesc('active')->orderBy('name')->get(),
        ];
    }
}
