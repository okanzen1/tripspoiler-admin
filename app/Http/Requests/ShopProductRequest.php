<?php

namespace App\Http\Requests;

use App\Models\ShopProduct;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class ShopProductRequest extends FormRequest
{
    public const MAX_IMAGES = 15;

    public const MAX_FAQS = 30;

    public function authorize(): bool
    {
        return true; // Mağaza ürünlerini admin ve editör yönetir (route grubu)
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'slug' => Str::slug($this->input('slug') ?: $this->input('name', '')),
            'is_featured' => $this->boolean('is_featured'),
            'active' => $this->boolean('active'),
            'request_fields' => array_values(array_filter((array) $this->input('request_fields', []), 'is_string')),
        ]);
    }

    public function rules(): array
    {
        $product = $this->route('product');
        $existing = $product ? $product->images()->count() - count((array) $this->input('remove_images', [])) : 0;

        return [
            'name' => ['required', 'string', 'max:255'],
            'slug' => ['required', 'string', 'max:255', Rule::unique('shop_products')->ignore($product)],
            'shop_seller_id' => ['required', 'exists:shop_sellers,id'],
            'shop_category_id' => ['nullable', 'exists:shop_categories,id'],
            'description' => ['nullable', 'string', 'max:100000'],
            'highlights' => ['nullable', 'string', 'max:3000'],
            'features' => ['nullable', 'string', 'max:3000'],
            'sizing' => ['nullable', 'string', 'max:1000'],
            'shipping' => ['nullable', 'string', 'max:1000'],
            'request_fields' => ['array'],
            'request_fields.*' => [Rule::in(array_keys(ShopProduct::REQUEST_FIELDS))],
            'meta_title' => ['nullable', 'string', 'max:255'],
            'meta_description' => ['nullable', 'string', 'max:500'],
            'is_featured' => ['boolean'],
            'active' => ['boolean'],
            'images' => ['nullable', 'array', 'max:' . max(0, self::MAX_IMAGES - $existing)],
            'images.*' => ['image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'remove_images' => ['nullable', 'array'],
            'remove_images.*' => ['integer'],
            'cover_image_id' => ['nullable', 'integer'],
            'image_order' => ['nullable', 'array'],
            'image_order.*' => ['string', 'regex:/^(id|new):\d+$/'],
            ...\App\Support\FaqSync::rules(self::MAX_FAQS),
            ...\App\Support\ReviewSync::rules(),
        ];
    }

    public function messages(): array
    {
        return [
            'images.max' => __('Bir üründe en fazla :count görsel olabilir.', ['count' => self::MAX_IMAGES]),
            'shop_seller_id.required' => __('Ürünün mağazasını seç.'),
            ...\App\Support\FaqSync::messages(self::MAX_FAQS),
            ...\App\Support\ReviewSync::messages(),
        ];
    }

    public function attributes(): array
    {
        return [
            'name' => __('ürün adı'),
            'slug' => __('URL adı'),
            'shop_seller_id' => __('mağaza'),
            'shop_category_id' => __('kategori'),
            'description' => __('açıklama'),
            'meta_title' => __('SEO başlığı'),
            'meta_description' => __('SEO açıklaması'),
            'images.*' => __('görsel'),
        ];
    }
}
