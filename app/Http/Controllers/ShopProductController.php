<?php

namespace App\Http\Controllers;

use App\Http\Requests\ShopProductRequest;
use App\Models\ShopCategory;
use App\Models\ShopProduct;
use App\Models\ShopSeller;
use App\Services\ImageUploader;
use App\Support\FaqSync;
use App\Support\HtmlSanitizer;
use App\Support\ReviewSync;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Mağaza ürünleri (sitede /shop). Aktivite sihirbazının aynısı; farkı: şehir, partner linki ve fiyat yok,
 * ürünün bir mağazası var ve talep formunda neler sorulacağı seçilir. Resmi olmayan ürün sitede görünmez.
 */
class ShopProductController extends Controller
{
    private const TEXT_FIELDS = ['name', 'description', 'meta_title', 'meta_description'];

    public function __construct(private ImageUploader $uploader) {}

    public function index(Request $request)
    {
        $search = trim((string) $request->get('search'));
        $status = in_array($request->get('status'), ['active', 'passive'], true) ? $request->get('status') : null;
        $sellerId = $request->integer('seller') ?: null;
        $categoryId = $request->get('category') === 'none' ? 'none' : ($request->integer('category') ?: null);

        // Durum dışındaki filtreler; sekmelerdeki sayılar da bunlara göre sayılır
        $filtered = fn () => ShopProduct::query()
            ->when($search, fn ($q) => $q->where(fn ($q) => $q->where('name->en', 'like', "%{$search}%")->orWhere('slug', 'like', "%{$search}%")))
            ->when($sellerId, fn ($q) => $q->where('shop_seller_id', $sellerId))
            ->when($categoryId === 'none', fn ($q) => $q->whereNull('shop_category_id'))
            ->when(is_int($categoryId), fn ($q) => $q->where('shop_category_id', $categoryId));

        $products = $filtered()->with(['seller', 'category', 'cover'])->withCount('reviews')
            ->when($status, fn ($q) => $q->where('active', $status === 'active'))
            ->orderBy('sort_order')->orderBy('id')
            ->paginate(25)->withQueryString();

        $positions = ShopProduct::orderBy('sort_order')->orderBy('id')->pluck('id')->flip()->map(fn ($i) => $i + 1);

        return view('admin.shop.products.index', [
            'products' => $products,
            'positions' => $positions,
            'search' => $search,
            'status' => $status,
            'sellerId' => $sellerId,
            'categoryId' => $categoryId,
            'filterSellers' => ShopSeller::orderBy('name')->pluck('name', 'id'),
            'filterCategories' => ShopCategory::orderBy('sort_order')->get()->mapWithKeys(fn ($c) => [$c->id => $c->name])->all(),
            'visibleCount' => ShopProduct::visible()->count(),
            'totalCount' => ShopProduct::count(),
            'filteredActive' => $filtered()->where('active', true)->count(),
            'filteredTotal' => $filtered()->count(),
            'hasSellers' => ShopSeller::exists(),
        ]);
    }

    public function create()
    {
        if (!ShopSeller::exists()) {
            return redirect()->route('shop-products.index')->with('error', __('Önce bir mağaza ekle: her ürünün bir mağazası olmalı.'));
        }

        return view('admin.shop.products.form', $this->formData(new ShopProduct(['active' => false, 'request_fields' => ['quantity']])));
    }

    public function store(ShopProductRequest $request)
    {
        $product = DB::transaction(function () use ($request) {
            $product = new ShopProduct();
            $this->fill($product, $request);
            $product->sort_order = (int) ShopProduct::max('sort_order') + 1;
            $product->save();
            $this->syncImages($product, $request);
            FaqSync::sync($product->faqs(), $request->validated('faqs') ?? []);
            ReviewSync::sync($product, $request->validated('reviews') ?? []);

            return $product;
        });

        return redirect()->route('shop-products.edit', $product)->with('success', __('":name" eklendi.', ['name' => $product->name]) . ' ' . __('Şimdi yukarıdaki Çeviriler kutusundan diğer dillere çevirebilirsin.'));
    }

    public function edit(ShopProduct $product)
    {
        return view('admin.shop.products.form', $this->formData($product->load(['images', 'faqs', 'reviews', 'seller', 'category'])));
    }

    public function update(ShopProductRequest $request, ShopProduct $product)
    {
        DB::transaction(function () use ($request, $product) {
            $this->fill($product, $request);
            $product->save();
            $this->syncImages($product, $request);
            FaqSync::sync($product->faqs(), $request->validated('faqs') ?? []);
            ReviewSync::sync($product, $request->validated('reviews') ?? []);
        });

        return redirect()->route('shop-products.edit', $product)->with('success', __('Değişiklikler kaydedildi.'));
    }

    public function destroy(ShopProduct $product)
    {
        DB::transaction(function () use ($product) {
            $product->images->each->delete(); // dosyalarıyla birlikte
            $product->delete();
        });

        return redirect()->route('shop-products.index')->with('success', __('":name" silindi.', ['name' => $product->name]));
    }

    public function toggle(Request $request, ShopProduct $product)
    {
        $product->update(['active' => !$product->active]);
        $message = __($product->active ? '":name" yayına alındı.' : '":name" yayından kaldırıldı.', ['name' => $product->name]);

        return $request->expectsJson()
            ? response()->json(['active' => $product->active, 'message' => $message])
            : back()->with('success', $message);
    }

    public function toggleFeatured(Request $request, ShopProduct $product)
    {
        $product->update(['is_featured' => !$product->is_featured]);
        $message = __($product->is_featured ? '":name" öne çıkarıldı.' : '":name" öne çıkanlardan çıkarıldı.', ['name' => $product->name]);

        return $request->expectsJson()
            ? response()->json(['active' => $product->is_featured, 'message' => $message])
            : back()->with('success', $message);
    }

    /**
     * Sürükle-bırak sırası (resources/js/sortable-cards.js). Görünen ürünlerin yerleri yeni sıraya dağıtılır;
     * filtre / sayfa yüzünden görünmeyenler yerinde kalır.
     */
    public function reorder(Request $request)
    {
        $ids = array_values(array_unique(array_map('intval', $request->validate([
            'order' => ['required', 'array', 'min:1', 'max:200'],
            'order.*' => ['integer'],
        ])['order'])));
        abort_if(ShopProduct::whereIn('id', $ids)->count() !== count($ids), 422);

        DB::transaction(function () use ($ids) {
            $all = ShopProduct::orderBy('sort_order')->orderBy('id')->pluck('id')->values();
            $slots = $all->flip()->only($ids)->sort()->values();
            $order = $all->all();
            foreach ($ids as $i => $id) {
                $order[$slots[$i]] = $id;
            }
            foreach ($order as $position => $id) {
                ShopProduct::whereKey($id)->update(['sort_order' => $position + 1]);
            }
        });

        return response()->json(['ok' => true]);
    }

    private function fill(ShopProduct $product, ShopProductRequest $request): void
    {
        $data = $request->validated();
        $data['description'] = HtmlSanitizer::clean($data['description'] ?? null);

        $details = array_keys(ShopProduct::DETAILS);
        foreach ($details as $field) {
            // satır başı tire/nokta ve boş satırlar temizlenir; HTML yok
            $lines = preg_split('/\R/u', strip_tags((string) ($data[$field] ?? '')));
            $data[$field] = implode("\n", array_filter(array_map(fn ($l) => trim(preg_replace('/^\s*(?:[-•*·]|\d+[.)])\s*/u', '', $l)), $lines), 'strlen')) ?: null;
        }

        $product->fill(collect($data)->only(['shop_seller_id', 'shop_category_id', 'slug', 'request_fields', 'is_featured', 'active'])->all());

        // Çok dilli alanlar: sadece İngilizce yazılır, diğer diller korunur
        foreach ([...self::TEXT_FIELDS, ...$details] as $field) {
            filled($data[$field] ?? null)
                ? $product->setTranslation($field, 'en', $data[$field])
                : $product->forgetTranslation($field, 'en');
        }
    }

    /**
     * Görseller: işaretlenenler silinir, yeniler eklenir; sıra formdaki sürükle-bırak sırası, ilk görsel kapak.
     */
    private function syncImages(ShopProduct $product, ShopProductRequest $request): void
    {
        $product->images()->whereIn('id', (array) $request->input('remove_images', []))->get()->each->delete();

        $newIds = [];
        foreach (array_values($request->file('images', [])) as $index => $file) {
            $newIds[$index] = $product->images()->create([...$this->uploader->named(ImageUploader::nameFor($product))->shop($file), 'sort_order' => 1000 + $index])->id;
        }

        $position = collect((array) $request->input('image_order', []))
            ->map(function (string $token) use ($newIds) {
                [$kind, $number] = explode(':', $token);

                return $kind === 'new' ? ($newIds[(int) $number] ?? null) : (int) $number;
            })
            ->filter()->values()->flip();

        $images = $product->images()->get();
        $cover = $images->firstWhere('id', (int) $request->input('cover_image_id'));

        $images->sortBy(fn ($image) => [$position[$image->id] ?? PHP_INT_MAX, $cover && $image->isNot($cover), $image->sort_order, $image->id])->values()
            ->each(fn ($image, $index) => $image->sort_order === $index || $image->update(['sort_order' => $index]));
    }

    private function formData(ShopProduct $product): array
    {
        return [
            'product' => $product,
            'sellers' => ShopSeller::where('active', true)->orWhere('id', $product->shop_seller_id)->orderBy('name')->get(),
            'categories' => ShopCategory::orderBy('sort_order')->orderBy('id')->get(),
        ];
    }
}
