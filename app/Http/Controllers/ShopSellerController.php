<?php

namespace App\Http\Controllers;

use App\Models\ShopSeller;
use Illuminate\Http\Request;

/**
 * Mağaza satıcıları (admin + editör): adı sitede görünür, gerçek e-postası şifreli saklanır ve hiçbir yerde
 * gösterilmez (listede maskeli; düzenleme formunda sadece admin görür). Talepler bu adrese TripSpoiler'ın aracı adresinden iletilir.
 */
class ShopSellerController extends Controller
{
    public function index()
    {
        return view('admin.shop.sellers.index', [
            'sellers' => ShopSeller::withCount(['products', 'products as visible_products_count' => fn ($q) => $q->visible()])->orderBy('name')->get(),
        ]);
    }

    public function create()
    {
        return view('admin.shop.sellers.form', ['seller' => new ShopSeller(['active' => true])]);
    }

    public function store(Request $request)
    {
        $seller = new ShopSeller();
        $this->fill($seller, $request);
        $seller->save();

        return redirect()->route('shop-sellers.index')->with('success', __('":name" eklendi. Artık ürün eklerken bu satıcıyı seçebilirsin.', ['name' => $seller->name]));
    }

    public function edit(ShopSeller $seller)
    {
        return view('admin.shop.sellers.form', ['seller' => $seller]);
    }

    public function update(Request $request, ShopSeller $seller)
    {
        $this->fill($seller, $request);
        $seller->save();

        return redirect()->route('shop-sellers.index')->with('success', __('":name" güncellendi.', ['name' => $seller->name]));
    }

    public function destroy(ShopSeller $seller)
    {
        if ($seller->products()->exists()) {
            return back()->with('error', __('Bu satıcının ürünleri var; önce ürünleri sil ya da başka satıcıya bağla. İstersen satıcıyı pasif yap.'));
        }
        $seller->delete();

        return redirect()->route('shop-sellers.index')->with('success', __('":name" silindi.', ['name' => $seller->name]));
    }

    public function toggle(Request $request, ShopSeller $seller)
    {
        $seller->update(['active' => !$seller->active]);
        $message = __($seller->active ? '":name" aktif; ürünleri sitede görünür.' : '":name" pasif; ürünleri sitede gizlendi.', ['name' => $seller->name]);

        return $request->expectsJson()
            ? response()->json(['active' => $seller->active, 'message' => $message])
            : back()->with('success', $message);
    }

    private function fill(ShopSeller $seller, Request $request): void
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            // editör kayıtlı adresi görmez: boş bırakırsa eskisi kalır
            'contact_email' => [$seller->exists && !$request->user()->isAdmin() ? 'nullable' : 'required', 'email:rfc', 'max:190'],
            'about' => ['nullable', 'string', 'max:1000'],
        ], [], ['name' => __('satıcı adı'), 'contact_email' => __('talep e-postası'), 'about' => __('kısa tanıtım')]);

        $seller->name = trim($data['name']);
        if (filled($data['contact_email'] ?? null)) {
            $seller->contact_email = mb_strtolower(trim($data['contact_email']));
        }
        $seller->active = $request->boolean('active');
        filled($data['about'] ?? null)
            ? $seller->setTranslation('about', 'en', trim($data['about']))
            : $seller->forgetTranslation('about', 'en');
    }
}
