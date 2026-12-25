<?php

namespace App\Http\Controllers;

use App\Models\ShopRequest;
use App\Models\ShopSeller;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Mağaza talepleri (ürün sayfasındaki form): liste, ayrıntı, durum, panel notu, silme. Yardım talepleri gibi;
 * veriler şifreli, açılınca çözülür. Mağaza 48 saat cevap vermezse talep kırmızı görünür.
 */
class ShopRequestController extends Controller
{
    public function index(Request $request)
    {
        $status = $request->get('status') === 'late' ? 'late' : (array_key_exists((string) $request->get('status'), ShopRequest::STATUSES) ? $request->get('status') : null);
        $sellerId = $request->integer('seller') ?: null;

        // Talep numarasıyla arama ("MG-48217" ya da "48217")
        $search = trim((string) $request->get('q'));
        $reference = $search === '' ? null : ShopRequest::normalizeReference($search);

        $requests = ShopRequest::query()->with(['product.cover', 'seller'])
            ->when($reference, fn ($q) => $q->where('reference', $reference))
            ->when($status === 'late', fn ($q) => $q->late())
            ->when($status && $status !== 'late', fn ($q) => $q->where('status', $status))
            ->when($sellerId, fn ($q) => $q->where('shop_seller_id', $sellerId))
            ->latest()
            ->paginate(25)
            ->withQueryString();

        $counts = ShopRequest::selectRaw('status, COUNT(*) as total')->groupBy('status')->pluck('total', 'status');

        return view('admin.shop.requests.index', [
            'requests' => $requests,
            'status' => $status,
            'search' => $search,
            'sellerId' => $sellerId,
            'counts' => $counts,
            'total' => $counts->sum(),
            'late' => ShopRequest::late()->count(),
            'sellers' => ShopSeller::whereIn('id', ShopRequest::select('shop_seller_id'))->orderBy('name')->pluck('name', 'id'),
        ]);
    }

    public function show(ShopRequest $shopRequest)
    {
        return view('admin.shop.requests.show', [
            'item' => $shopRequest->load(['product.cover', 'seller', 'messages']),
            'others' => $shopRequest->others(),
        ]);
    }

    public function update(Request $request, ShopRequest $shopRequest)
    {
        $data = $request->validate([
            'status' => ['nullable', Rule::in(array_keys(ShopRequest::STATUSES))],
            'admin_note' => ['nullable', 'string', 'max:3000'],
        ]);

        if ($request->has('admin_note')) {
            $shopRequest->admin_note = filled($data['admin_note'] ?? null) ? trim($data['admin_note']) : null;
            $shopRequest->save();

            return back()->with('success', __('Not kaydedildi.'));
        }

        abort_unless(filled($data['status'] ?? null), 422);
        $shopRequest->update([
            'status' => $data['status'],
            'seller_replied_at' => in_array($data['status'], ['replied', 'talking'], true) ? ($shopRequest->seller_replied_at ?? now()) : $shopRequest->seller_replied_at,
        ]);

        return back()->with('success', __('Durum güncellendi: :status', ['status' => __(ShopRequest::STATUSES[$data['status']])]));
    }

    public function destroy(ShopRequest $shopRequest)
    {
        $shopRequest->delete();

        return redirect()->route('shop-requests.index')->with('success', __('Talep silindi.'));
    }
}
