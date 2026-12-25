<?php

namespace App\Http\Controllers;

use App\Http\Requests\PartnerRequest;
use App\Models\AffiliateClick;
use App\Models\Partner;
use App\Services\ImageUploader;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;

class PartnerController extends Controller
{
    public function __construct(private ImageUploader $uploader) {}

    public function index(Request $request)
    {
        // Son 30 günün tıklamaları, partner koduna göre
        $clicks = AffiliateClick::human()->where('created_at', '>=', now()->subDays(30)->startOfDay())
            ->selectRaw('partner, COUNT(*) as total')
            ->groupBy('partner')
            ->pluck('total', 'partner');

        $partners = Partner::orderBy('sort_order')->orderBy('name')->get();
        $type = array_key_exists((string) $request->query('tur'), Partner::TYPES) ? (string) $request->query('tur') : '';

        return view('admin.partners.index', [
            'partners' => $type === '' ? $partners : $partners->filter(fn (Partner $partner) => $partner->sells($type))->values(),
            'type' => $type,
            'typeTabs' => ['' => ['Tümü', $partners->count()]] + collect(Partner::TYPES)
                ->map(fn ($label, $key) => [$label, $partners->filter(fn (Partner $partner) => $partner->sells($key))->count()])->all(),
            'clicks' => $clicks,
        ]);
    }

    public function create()
    {
        return view('admin.partners.create');
    }

    public function store(PartnerRequest $request)
    {
        $data = $this->data($request);

        if ($request->hasFile('logo')) {
            $data['logo_path'] = $this->uploader->logo($request->file('logo'));
        }

        $data['sort_order'] = (int) Partner::max('sort_order') + 1; // yeni partner sona
        $partner = new Partner($data);
        $this->setHotelKey($partner, $request);
        $partner->save();

        return redirect()->route('partners.index')->with('success', __(':name eklendi.', ['name' => $partner->name]));
    }

    public function edit(Partner $partner)
    {
        return view('admin.partners.edit', [
            'partner' => $partner,
            'clickCount' => $partner->clicks()->count(),
        ]);
    }

    public function update(PartnerRequest $request, Partner $partner)
    {
        $data = $this->data($request);

        if ($request->hasFile('logo')) {
            $data['logo_path'] = $this->uploader->logo($request->file('logo'), replace: $partner->logo_path);
        } elseif ($request->boolean('remove_logo')) {
            $this->uploader->delete($partner->logo_path);
            $data['logo_path'] = null;
        }

        $partner->fill($data);
        $this->setHotelKey($partner, $request);
        $partner->save();

        return redirect()->route('partners.index')->with('success', __(':name güncellendi.', ['name' => $partner->name]));
    }

    private function data(PartnerRequest $request): array
    {
        $data = $request->safe()->except(['logo', 'remove_logo', 'hotel_key', 'remove_hotel_key']);
        $data['types'] = array_values(array_intersect(array_keys(Partner::TYPES), $data['types'])); // hep aynı sırada

        return $data;
    }

    /** Otel listesi anahtarı şifreli saklanır, hiçbir yerde gösterilmez; boş bırakılırsa kayıtlı olan kalır */
    private function setHotelKey(Partner $partner, PartnerRequest $request): void
    {
        $key = trim((string) $request->input('hotel_key'));
        if (!$partner->sells('hotel')) {
            return;
        }
        if ($key !== '') {
            $partner->hotel_key = Crypt::encryptString($key);
        } elseif ($request->boolean('remove_hotel_key')) {
            $partner->hotel_key = null;
        }
    }

    /** Listede sürükleyerek verilen sıra (sitedeki partner şeridi de bu sırayla) */
    public function reorder(Request $request)
    {
        $ids = array_values(array_unique(array_map('intval', $request->validate([
            'order' => ['required', 'array', 'min:1', 'max:200'],
            'order.*' => ['integer'],
        ])['order'])));
        abort_if(Partner::whereIn('id', $ids)->count() !== count($ids), 422);

        // Liste türe göre süzülmüşse yalnızca görünenler gelir: onların yerleri kendi aralarında değişir, diğerleri yerinde kalır
        $queue = $ids;
        $order = Partner::orderBy('sort_order')->orderBy('name')->pluck('id')
            ->map(function ($id) use ($ids, &$queue) {
                return in_array($id, $ids, true) ? array_shift($queue) : $id;
            });

        \Illuminate\Support\Facades\DB::transaction(function () use ($order) {
            foreach ($order as $i => $id) {
                Partner::whereKey($id)->update(['sort_order' => $i + 1]);
            }
        });

        return response()->json(['message' => __('Sıra kaydedildi.')]);
    }

    public function destroy(Partner $partner)
    {
        // Tıklama geçmişi olan partner silinmez; analitik bozulmasın diye pasif yapılır
        if ($partner->clicks()->exists()) {
            return back()->with('error', __(':name silinemez: tıklama geçmişi var. Bunun yerine pasif yap.', ['name' => $partner->name]));
        }

        $this->uploader->delete($partner->logo_path);
        $partner->delete();

        return redirect()->route('partners.index')->with('success', __(':name silindi.', ['name' => $partner->name]));
    }

    /**
     * Footer'ın üstündeki "Destekçilerimiz ve partnerlerimiz" şeridinde göster / gizle.
     */
    public function toggleShowcase(Request $request, Partner $partner)
    {
        $partner->update(['show_on_site' => !$partner->show_on_site]);
        $message = __($partner->show_on_site ? ':name partnerler şeridine eklendi.' : ':name partnerler şeridinden çıkarıldı.', ['name' => $partner->name]);
        if ($partner->show_on_site && !$partner->logo_path) {
            $message .= ' ' . __('Logosu yok; logo yükleyene kadar şeritte görünmez.');
        }

        return $request->expectsJson()
            ? response()->json(['active' => $partner->show_on_site, 'message' => $message, 'warning' => $partner->show_on_site && !$partner->logo_path])
            : back()->with('success', $message);
    }

    public function toggle(Request $request, Partner $partner)
    {
        $partner->update(['active' => !$partner->active]);

        $message = __($partner->active ? ':name aktif edildi.' : ':name pasif yapıldı.', ['name' => $partner->name]);

        return $request->expectsJson()
            ? response()->json(['active' => $partner->active, 'message' => $message])
            : back()->with('success', $message);
    }
}
