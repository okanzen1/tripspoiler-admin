<?php

namespace App\Http\Controllers;

use App\Models\ShopCategory;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Mağaza kategorileri: sitede Mağaza sayfasındaki düğmeler (All · Wedding · Clothing…). Sırası sürükle-bırak.
 * Silinen kategorinin ürünleri silinmez, "kategorisiz" kalır.
 */
class ShopCategoryController extends Controller
{
    public function index()
    {
        return view('admin.shop.categories.index', [
            'categories' => ShopCategory::withCount('products')->orderBy('sort_order')->orderBy('id')->get(),
        ]);
    }

    public function create()
    {
        return view('admin.shop.categories.form', ['category' => new ShopCategory(['active' => true])]);
    }

    public function store(Request $request)
    {
        $category = new ShopCategory();
        $this->fill($category, $request);
        $category->sort_order = (int) ShopCategory::max('sort_order') + 1;
        $category->save();

        return redirect()->route('shop-categories.edit', $category)->with('success', __('":name" eklendi. Şimdi yukarıdaki Çeviriler kutusundan diğer dillere çevirebilirsin.', ['name' => $category->name]));
    }

    public function edit(ShopCategory $category)
    {
        return view('admin.shop.categories.form', ['category' => $category]);
    }

    public function update(Request $request, ShopCategory $category)
    {
        $this->fill($category, $request);
        $category->save();

        return redirect()->route('shop-categories.index')->with('success', __('":name" güncellendi.', ['name' => $category->name]));
    }

    public function destroy(ShopCategory $category)
    {
        $category->delete();

        return redirect()->route('shop-categories.index')->with('success', __('":name" silindi; ürünleri kategorisiz kaldı.', ['name' => $category->name]));
    }

    public function toggle(Request $request, ShopCategory $category)
    {
        $category->update(['active' => !$category->active]);
        $message = __($category->active ? '":name" sitede görünüyor.' : '":name" sitede gizlendi.', ['name' => $category->name]);

        return $request->expectsJson()
            ? response()->json(['active' => $category->active, 'message' => $message])
            : back()->with('success', $message);
    }

    public function reorder(Request $request)
    {
        $ids = array_values(array_unique(array_map('intval', $request->validate([
            'order' => ['required', 'array', 'min:1', 'max:200'],
            'order.*' => ['integer'],
        ])['order'])));

        DB::transaction(function () use ($ids) {
            foreach ($ids as $i => $id) {
                ShopCategory::whereKey($id)->update(['sort_order' => $i + 1]);
            }
        });

        return response()->json(['ok' => true]);
    }

    private function fill(ShopCategory $category, Request $request): void
    {
        $request->merge(['slug' => Str::slug($request->input('slug') ?: $request->input('name', ''))]);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:60'],
            'slug' => ['required', 'string', 'max:80', Rule::unique('shop_categories')->ignore($category)],
        ], [], ['name' => __('kategori adı'), 'slug' => __('URL adı')]);

        $category->setTranslation('name', 'en', trim($data['name']));
        $category->slug = $data['slug'];
        $category->active = $request->boolean('active');
    }
}
