<?php

namespace App\Mcp\Tools;

use App\Mcp\Support\Panel;
use App\Models\ShopProduct;
use App\Services\ImageUploader;
use App\Support\HtmlSanitizer;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Laravel\Mcp\Request;
use Laravel\Mcp\Server\Attributes\Description;

#[Description(<<<'TXT'
Create a Shop product, or update one when "product" is given (only the fields you send change).
TripSpoiler does NOT sell: never write prices, discounts, stock or "buy now"; visitors send a request that reaches the seller through TripSpoiler. Products are not tied to a city.
Write all texts in English and in your OWN words (never copy the seller's text): description_html = clean HTML (<h2>/<h3>, <p>, <ul><li>, <strong>; no styles, no images); highlights and features = one item per line; sizing and shipping = short text. Use only facts from the source; never invent materials, sizes or delivery times.
request_fields = what the request form asks (quantity, size, color, measurements; e.g. a wedding dress: quantity + measurements, a coat: quantity + size + color).
image_urls are downloaded and resized (first = cover, up to 15; large product photos, no logos). Without an image the product is not shown on the site.
New products are saved as drafts (active=false) unless the user asks to publish. Always tell the user the edit_url.
TXT)]
class SaveShopProduct extends PanelTool
{
    public function schema(JsonSchema $schema): array
    {
        return [
            'product' => $schema->string()->description('To UPDATE: product id or slug. Leave empty to CREATE.'),
            'name' => $schema->string()->description('English product title in your own words, e.g. "Handmade Silk Wedding Dress from Istanbul" (required when creating)'),
            'seller' => $schema->string()->description('Seller name or id (required when creating). If the seller does not exist, ask the user for the seller name and email first; never guess an email.'),
            'category' => $schema->string()->description('Shop category name, slug or id (optional), e.g. "Wedding"'),
            'description_html' => $schema->string()->description('English description as HTML'),
            'highlights' => $schema->string()->description('One highlight per line'),
            'features' => $schema->string()->description('Product details, one per line, e.g. "Material: 100% silk"'),
            'sizing' => $schema->string()->description('Sizes / measurements info, short text'),
            'shipping' => $schema->string()->description('Shipping info from the seller, short text, e.g. "Ships worldwide. Made to order in 3–4 weeks."'),
            'request_fields' => $schema->array()->items($schema->string()->enum(array_keys(ShopProduct::REQUEST_FIELDS)))->description('What the request form asks besides name, email, country and message'),
            'meta_title' => $schema->string()->description('SEO title, max ~60 chars'),
            'meta_description' => $schema->string()->description('SEO description, 120–160 chars'),
            'featured' => $schema->boolean()->description('Show first on the Shop page'),
            'active' => $schema->boolean()->description('Published on the site'),
            'image_urls' => $schema->array()->items($schema->string())->description('Image URLs to download and add (best quality first)'),
            'faqs' => $schema->array()->items($schema->object([
                'question' => $schema->string()->required(),
                'answer' => $schema->string()->required(),
            ]))->description('Questions and answers to add (English, plain text), e.g. shipping, sizing, made-to-order time'),
        ];
    }

    protected function run(Request $request): array
    {
        $product = filled($request->get('product')) ? Panel::shopProduct($request->get('product')) : new ShopProduct(['active' => false, 'request_fields' => ['quantity']]);
        $creating = !$product->exists;

        $data = $request->validate([
            'name' => [$creating ? 'required' : 'sometimes', 'string', 'max:255'],
            'seller' => [$creating ? 'required' : 'sometimes'],
            'category' => ['nullable'],
            'description_html' => ['nullable', 'string', 'max:100000'],
            'highlights' => ['nullable', 'string', 'max:3000'],
            'features' => ['nullable', 'string', 'max:3000'],
            'sizing' => ['nullable', 'string', 'max:1000'],
            'shipping' => ['nullable', 'string', 'max:1000'],
            'request_fields' => ['sometimes', 'array'],
            'request_fields.*' => [Rule::in(array_keys(ShopProduct::REQUEST_FIELDS))],
            'meta_title' => ['nullable', 'string', 'max:255'],
            'meta_description' => ['nullable', 'string', 'max:500'],
            'featured' => ['sometimes', 'boolean'],
            'active' => ['sometimes', 'boolean'],
            'image_urls' => ['nullable', 'array', 'max:15'],
            'image_urls.*' => ['url'],
            'faqs' => ['nullable', 'array', 'max:30'],
            'faqs.*.question' => ['required', 'string', 'max:500'],
            'faqs.*.answer' => ['required', 'string', 'max:5000'],
        ]);

        $images = ['saved' => [], 'failed' => []];
        DB::transaction(function () use ($product, $creating, $data, &$images) {
            if (array_key_exists('seller', $data)) {
                $product->shop_seller_id = Panel::shopSeller($data['seller'])->id;
            }
            if (array_key_exists('category', $data)) {
                $product->shop_category_id = filled($data['category']) ? Panel::shopCategory($data['category'])->id : null;
            }
            if (isset($data['name'])) {
                $product->setTranslation('name', 'en', trim($data['name']));
            }
            foreach (['description_html' => 'description', 'highlights' => 'highlights', 'features' => 'features', 'sizing' => 'sizing', 'shipping' => 'shipping', 'meta_title' => 'meta_title', 'meta_description' => 'meta_description'] as $input => $field) {
                if (array_key_exists($input, $data)) {
                    $value = $field === 'description' ? HtmlSanitizer::clean($data[$input]) : (is_string($data[$input]) ? trim($data[$input]) : null);
                    filled($value) ? $product->setTranslation($field, 'en', $value) : $product->forgetTranslation($field, 'en');
                }
            }
            if (array_key_exists('request_fields', $data)) {
                $product->request_fields = array_values(array_unique($data['request_fields']));
            }
            foreach (['featured' => 'is_featured', 'active' => 'active'] as $input => $field) {
                if (array_key_exists($input, $data)) {
                    $product->{$field} = $data[$input];
                }
            }
            if ($creating) {
                $product->slug = Panel::slug(ShopProduct::class, $data['name']);
                $product->sort_order = (int) ShopProduct::max('sort_order') + 1;
            }
            $product->save();

            $order = (int) $product->images()->max('sort_order');
            $images = Panel::downloadImages($data['image_urls'] ?? [], fn ($binary) => $product->images()->create([
                ...app(ImageUploader::class)->named(ImageUploader::nameFor($product))->shop($binary), 'sort_order' => $creating && !$product->images()->exists() ? 0 : ++$order,
            ]));

            $faqOrder = (int) $product->faqs()->max('sort_order');
            foreach ($data['faqs'] ?? [] as $faq) {
                $product->faqs()->create(['question' => ['en' => trim($faq['question'])], 'answer' => ['en' => trim($faq['answer'])], 'sort_order' => ++$faqOrder, 'active' => true]);
            }
        });

        $product->refresh()->load(['seller', 'category']);

        return [
            'result' => $creating ? 'created' : 'updated',
            'id' => $product->id,
            'name' => $product->getTranslation('name', 'en'),
            'slug' => $product->slug,
            'seller' => $product->seller?->name,
            'category' => $product->category?->getTranslation('name', 'en'),
            'request_fields' => $product->requestFields(),
            'active' => $product->active,
            'images_total' => $product->images()->count(),
            'images_failed' => $images['failed'],
            'faqs_added' => count($data['faqs'] ?? []),
            'edit_url' => route('shop-products.edit', $product),
            'note' => 'Texts are English only. Use the translate tool (type shop_product) to translate. A product without images is not shown on the site.',
        ];
    }
}
