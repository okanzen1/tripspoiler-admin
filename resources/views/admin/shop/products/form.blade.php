@extends('layouts.admin')

@php
    $editing = $product->exists;
    $steps = ['Temel bilgiler', 'İçerik', 'Talep formu', 'SSS', 'Yorumlar', 'Görseller', 'SEO', 'Yayın'];
    $stepFields = [
        ['name', 'slug', 'shop_seller_id', 'shop_category_id'],
        ['description', ...array_keys(\App\Models\ShopProduct::DETAILS)],
        ['request_fields', 'request_fields.*'],
        ['faqs', 'faqs.*'],
        ['reviews', 'reviews.*'],
        ['images', 'images.*', 'remove_images', 'cover_image_id'],
        ['meta_title', 'meta_description'],
        ['active', 'is_featured'],
    ];
    if (!$editing) {
        $steps[] = 'Onay';
    }
    $start = collect($stepFields)->search(fn ($fields) => $errors->hasAny($fields));
    $field = 'block w-full rounded-xl border bg-white px-3.5 py-2.5 text-sm outline-none transition placeholder:text-slate-400 focus:border-brand-900 focus:ring-4 focus:ring-brand-900/10';
    $selectedSeller = (string) old('shop_seller_id', $product->shop_seller_id);
    $selectedCategory = (string) old('shop_category_id', $product->shop_category_id);
    $selectedFields = old('request_fields', $product->requestFields());
    $faqRows = old('faqs', $editing ? $product->faqs->map(fn ($f) => ['id' => $f->id, 'question' => $f->question, 'answer' => $f->answer])->all() : []);
    $reviewRows = old('reviews', $editing ? $product->reviews->map(fn ($r) => [
        'id' => $r->id, 'name' => $r->name, 'rating' => $r->rating, 'comment' => $r->comment, 'approved' => $r->approved,
        'date' => $r->created_at->locale(app()->getLocale())->translatedFormat('j M Y'),
    ])->all() : []);
    $pendingReviews = collect($reviewRows)->where('approved', false)->count();
@endphp

@section('title', $editing ? $product->name : 'Yeni ürün')

@section('header')
    <x-admin.page-header :title="$editing ? $product->name : 'Yeni ürün'" :breadcrumb="['Ürünler' => route('shop-products.index')]"
        :description="$editing ? __('Mağaza: :seller', ['seller' => $product->seller?->name]) . ($product->category ? ' · ' . $product->category->name : '') : 'Adım adım yeni bir ürün ekle. Fiyat yazılmaz; ziyaretçi talep gönderir.'">
        <x-slot:icon><path d="M6 7h12l1 13H5z" /><path d="M9 7a3 3 0 0 1 6 0" /></x-slot:icon>
        @if ($editing)
            <span @class([
                'inline-flex items-center gap-1.5 rounded-full px-3 py-1 text-sm font-semibold',
                'bg-emerald-50 text-emerald-700' => $product->active,
                'bg-slate-100 text-slate-600' => !$product->active,
            ])><span @class(['size-2 rounded-full', 'bg-emerald-500' => $product->active, 'bg-slate-400' => !$product->active])></span>{{ __($product->active ? 'Yayında' : 'Yayında değil') }}</span>
        @endif
    </x-admin.page-header>
@endsection

@section('content')
    @if ($editing)
        <x-admin.translation-bar type="shop-product" :model="$product" />
    @endif

    <x-admin.wizard :action="$editing ? route('shop-products.update', $product) : route('shop-products.store')" :method="$editing ? 'PUT' : null"
        :steps="$steps" :start="$start === false ? 0 : $start" :free="$editing"
        :submit-label="$editing ? 'Kaydet' : 'Ürünü oluştur'" :cancel-url="route('shop-products.index')">

        {{-- 1. Temel bilgiler --}}
        <section data-step class="space-y-5">
            <x-admin.step-heading :title="__('Temel bilgiler')" :description="__('Sitede görünecek ad (İngilizce), mağaza ve kategori. Ürün bir şehre bağlı değildir.')" />
            <x-admin.input name="name" :label="__('Ürün adı')" :value="$product->name" required maxlength="255" placeholder="{{ __('Handmade Silk Wedding Dress') }}" autocomplete="off" />
            <x-admin.input name="slug" :label="__('URL adı')" :value="$product->slug" data-slug-from="name" prefix="/shop/" autocomplete="off"
                :hint="$editing ? 'Değiştirirsen eski link yeni adrese yönlenir.' : 'Boş bırakırsan addan otomatik üretilir.'" />

            <div>
                <span class="block text-sm font-medium text-slate-700">{{ __('Mağaza') }}</span>
                <div class="mt-1.5 grid gap-3 md:grid-cols-2 xl:grid-cols-3">
                    @foreach ($sellers as $seller)
                        <label class="flex cursor-pointer items-center gap-3 rounded-2xl border-2 border-slate-200 p-4 transition hover:border-slate-300 has-checked:border-brand-900 has-checked:bg-brand-50/60">
                            <input type="radio" name="shop_seller_id" value="{{ $seller->id }}" data-label="{{ $seller->name }}" required class="size-4 accent-brand-900" @checked($selectedSeller === (string) $seller->id) />
                            <span class="grid size-10 shrink-0 place-items-center rounded-xl bg-fuchsia-50 text-sm font-bold text-fuchsia-700">{{ mb_strtoupper(mb_substr($seller->name, 0, 1)) }}</span>
                            <span class="min-w-0">
                                <span class="block truncate text-sm font-semibold text-slate-900">{{ $seller->name }}</span>
                                <span class="block truncate text-xs text-slate-500">{{ $seller->active ? __('Aktif') : __('Pasif') }}</span>
                            </span>
                        </label>
                    @endforeach
                </div>
                @error('shop_seller_id')
                    <p class="mt-1.5 text-xs font-medium text-red-600">{{ $message }}</p>
                @else
                    <p class="mt-1.5 text-xs text-slate-500">{{ __('Sitede "Sold by …" olarak mağazanın adı görünür; e-postası hiçbir yerde görünmez.') }}</p>
                @enderror
            </div>

            <div>
                <label for="shop_category_id" class="block text-sm font-medium text-slate-700">{{ __('Kategori') }} <span class="font-normal text-slate-400">({{ __('isteğe bağlı') }})</span></label>
                <select id="shop_category_id" name="shop_category_id" @class([$field, 'mt-1.5', 'border-slate-200' => !$errors->has('shop_category_id'), 'border-red-300' => $errors->has('shop_category_id')])>
                    <option value="" data-label="{{ __('Kategorisiz') }}">{{ __('Kategorisiz') }}</option>
                    @foreach ($categories as $category)
                        <option value="{{ $category->id }}" @selected($selectedCategory === (string) $category->id)>{{ $category->name }}{{ $category->active ? '' : ' (' . __('gizli') . ')' }}</option>
                    @endforeach
                </select>
                <p class="mt-1.5 text-xs text-slate-500">{!! __('Mağaza sayfasındaki düğmeler (Wedding, Clothing…). Yoksa :link sekmesinden ekle.', ['link' => '<a href="' . route('shop-categories.index') . '" class="font-medium text-brand-900 underline">' . e(__('Kategoriler')) . '</a>']) !!}</p>
            </div>
        </section>

        {{-- 2. İçerik --}}
        <section data-step hidden class="space-y-5">
            <x-admin.step-heading :title="__('İçerik')" :description="__('Ürün sayfasında görünecek bilgiler (İngilizce). Fiyat yazma: fiyatı mağaza misafire kendisi söyler.')" />
            <div>
                <span class="block text-sm font-medium text-slate-700">{{ __('Açıklama') }}</span>
                <div class="mt-1.5 overflow-hidden rounded-xl border border-slate-200 bg-white" data-rich-editor="description" data-upload-url="{{ route('editor-images.store') }}" data-media-url="{{ \App\Services\ImageUploader::baseUrl() }}" data-placeholder="{{ __('Ürünü anlat: nasıl yapılıyor, neden özel, kimler için…') }}">
                    <div class="min-h-80 text-[15px]"></div>
                </div>
                <input type="hidden" name="description" value="{{ old('description', $product->description) }}" />
                @error('description') <p class="mt-1.5 text-xs font-medium text-red-600">{{ $message }}</p> @enderror
            </div>

            <div class="rounded-2xl bg-slate-50 p-5 ring-1 ring-slate-200">
                <p class="text-sm font-semibold text-slate-900">{{ __('Sayfadaki bilgi kutuları') }}</p>
                <p class="mt-0.5 text-sm text-slate-500">{{ __('Sitede açıklamanın yanında ayrı kutular olarak görünür. İngilizce yaz, sadece mağazanın verdiği bilgileri kullan; boş bıraktığın kutu görünmez.') }}</p>
                <div class="mt-4 grid gap-4 md:grid-cols-2">
                    @foreach (\App\Models\ShopProduct::DETAILS as $detail => [$detailLabel, $detailHint, $detailList])
                        <label class="block">
                            <span class="text-sm font-medium text-slate-700">{{ __($detailLabel) }}</span>
                            <textarea name="{{ $detail }}" rows="{{ $detailList ? 5 : 3 }}" placeholder="{{ __($detailHint) }}"
                                class="mt-1.5 block w-full resize-y rounded-xl border-slate-200 bg-white text-sm leading-relaxed focus:border-brand-900 focus:ring-brand-900">{{ old($detail, $product->getTranslation($detail, 'en', false)) }}</textarea>
                            @error($detail) <p class="mt-1.5 text-xs font-medium text-red-600">{{ $message }}</p> @enderror
                        </label>
                    @endforeach
                </div>
            </div>
        </section>

        {{-- 3. Talep formu --}}
        <section data-step hidden class="space-y-5">
            <x-admin.step-heading :title="__('Talep formu')" :description="__('Misafir bu ürün için talep gönderirken neler sorulsun? Ad, e-posta, ülke ve mesaj her zaman sorulur.')" />
            <div class="grid gap-3 md:grid-cols-2">
                @foreach (\App\Models\ShopProduct::REQUEST_FIELDS as $key => [$fieldLabel, $fieldHint])
                    <label class="flex cursor-pointer gap-3.5 rounded-2xl border-2 border-slate-200 p-5 transition hover:border-slate-300 has-checked:border-brand-900 has-checked:bg-brand-50/60">
                        <input type="checkbox" name="request_fields[]" value="{{ $key }}" data-label="{{ __($fieldLabel) }}" class="mt-0.5 size-4 accent-brand-900" @checked(in_array($key, (array) $selectedFields, true)) />
                        <span>
                            <span class="block text-sm font-semibold text-slate-900">{{ __($fieldLabel) }}</span>
                            <span class="mt-0.5 block text-xs text-slate-500">{{ __($fieldHint) }}</span>
                        </span>
                    </label>
                @endforeach
            </div>
            <div class="flex items-start gap-3 rounded-2xl bg-sky-50 px-4 py-3 text-sm text-sky-900 ring-1 ring-sky-200">
                <svg class="mt-0.5 size-5 shrink-0 text-sky-600" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="5" y="11" width="14" height="9" rx="2" /><path d="M8 11V8a4 4 0 0 1 8 0v3" /></svg>
                <p>{{ __('Misafirin e-postası ve telefonu mağazaya gönderilmez. Mağaza talebi TripSpoiler\'ın aracı adresinden alır, cevabı da o adres üzerinden misafire gider.') }}</p>
            </div>
        </section>

        {{-- 4. SSS --}}
        @include('admin.partials.faq-step', [
            'rows' => $faqRows,
            'max' => \App\Http\Requests\ShopProductRequest::MAX_FAQS,
            'description' => 'Bu ürünün sayfasında görünecek soru-cevaplar (İngilizce). Örn: kargo, beden, teslim süresi. İsteğe bağlı.',
        ])

        {{-- 5. Yorumlar --}}
        <section data-step hidden class="space-y-5">
            <x-admin.step-heading :title="__('Yorumlar')" :description="__('Bu ürün için yazılan yorumlar. Onaylı olanlar sitede görünür; elle de yorum ekleyebilirsin.')" />
            @if ($pendingReviews)
                <p class="rounded-xl bg-amber-50 px-4 py-2.5 text-sm text-amber-900 ring-1 ring-amber-200">{{ $pendingReviews }} yorum onay bekliyor: kontrol edip "Onaylı" kutusunu işaretle ve kaydet.</p>
            @endif

            <div data-repeater="reviews" data-max="200" data-remove-confirm="{{ __('Bu yorum silinsin mi? Kaydettiğinde kalıcı olarak silinir.') }}" class="space-y-3">
                <div data-repeater-list class="space-y-3">
                    @foreach ($reviewRows as $row)
                        @include('admin.partials.review-row', ['review' => $row])
                    @endforeach
                </div>
                <p data-repeater-empty class="hidden rounded-2xl border-2 border-dashed border-slate-200 px-6 py-8 text-center text-sm text-slate-500">{{ __('Bu ürün için henüz yorum yok.') }}</p>
                <template data-repeater-template>
                    @include('admin.partials.review-row', ['review' => []])
                </template>
                <button type="button" data-repeater-add
                    class="inline-flex items-center gap-2 whitespace-nowrap rounded-xl px-4 py-2.5 text-sm font-semibold text-brand-900 ring-1 ring-brand-200 transition hover:bg-brand-50 disabled:opacity-40">
                    <x-admin.icon name="plus" /> {{ __('Yorum ekle') }}
                </button>
            </div>
            @foreach ($errors->get('reviews*') as $messages)
                <p class="text-xs font-medium text-red-600">{{ $messages[0] }}</p>
            @endforeach
        </section>

        {{-- 6. Görseller --}}
        <section data-step hidden class="space-y-5">
            <x-admin.step-heading :title="__('Görseller')" :description="__('İlk görsel kapak olur. Resmi olmayan ürün sitede görünmez. En fazla :count görsel; JPG, PNG ya da WebP, her biri en fazla 5 MB.', ['count' => \App\Http\Requests\ShopProductRequest::MAX_IMAGES])" />

            <p class="text-xs font-medium text-slate-500" data-image-hint @if (!($editing && $product->images->isNotEmpty())) hidden @endif>
                {{ __('Görselleri sürükleyip bırakarak sırala. En baştaki görsel kapak olur.') }}
            </p>
            <div class="grid grid-cols-2 gap-4 md:grid-cols-3 xl:grid-cols-5" data-image-grid data-live="shop-product-images">
                @if ($editing)
                    @foreach ($product->images as $image)
                        <div draggable="true" data-image-card="id:{{ $image->id }}"
                            class="group relative cursor-grab overflow-hidden rounded-2xl bg-white ring-1 ring-slate-200 transition active:cursor-grabbing has-[[data-remove]:checked]:opacity-40">
                            <img src="{{ $image->url('sm') }}" alt="" loading="lazy" draggable="false" class="pointer-events-none aspect-[4/3] w-full object-cover" />
                            <span data-cover-badge hidden class="absolute left-2 top-2 rounded-full bg-brand-900 px-2.5 py-1 text-[11px] font-bold text-white shadow">{{ __('Kapak') }}</span>
                            <span data-image-number class="absolute right-2 top-2 grid size-6 place-items-center rounded-full bg-white/90 text-[11px] font-bold text-slate-700 shadow"></span>
                            <div class="flex items-center justify-between gap-2 px-3 py-2 text-xs">
                                <button type="button" data-make-cover class="font-semibold text-brand-900 hover:underline">{{ __('Kapak yap') }}</button>
                                <label class="flex cursor-pointer items-center gap-1.5 font-medium text-red-600">
                                    <input type="checkbox" name="remove_images[]" value="{{ $image->id }}" data-remove class="size-3.5 accent-red-600" /> {{ __('Sil') }}
                                </label>
                            </div>
                        </div>
                    @endforeach
                @endif
            </div>
            <template data-new-image-template>
                <div draggable="true" class="group relative cursor-grab overflow-hidden rounded-2xl bg-white ring-1 ring-brand-200 transition active:cursor-grabbing">
                    <img alt="" draggable="false" class="pointer-events-none aspect-[4/3] w-full object-cover" />
                    <span data-cover-badge hidden class="absolute left-2 top-2 rounded-full bg-brand-900 px-2.5 py-1 text-[11px] font-bold text-white shadow">{{ __('Kapak') }}</span>
                    <span data-image-number class="absolute right-2 top-2 grid size-6 place-items-center rounded-full bg-white/90 text-[11px] font-bold text-slate-700 shadow"></span>
                    <div class="flex items-center justify-between gap-2 px-3 py-2 text-xs">
                        <span class="truncate font-medium text-brand-900" data-new-name></span>
                        <button type="button" data-drop-new class="shrink-0 font-semibold text-red-600 hover:underline">{{ __('Çıkar') }}</button>
                    </div>
                    <button type="button" data-make-cover hidden></button>
                </div>
            </template>

            <label class="flex cursor-pointer flex-col items-center justify-center gap-2 rounded-2xl border-2 border-dashed border-slate-300 bg-white px-6 py-10 text-center transition hover:border-brand-900 hover:bg-brand-50/40" data-drop-zone>
                <span class="grid size-12 place-items-center rounded-2xl bg-brand-50 text-brand-900">
                    <svg class="size-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 16V4M7 9l5-5 5 5M4 20h16" /></svg>
                </span>
                <span class="text-sm font-semibold text-slate-900">{{ __('Görsel seç ya da buraya sürükle') }}</span>
                <span class="text-xs text-slate-500">{{ __('Birden fazla seçebilirsin') }}</span>
                <input type="file" name="images[]" multiple accept="image/jpeg,image/png,image/webp" class="sr-only" data-image-input />
            </label>
            @foreach (['images', 'images.*'] as $key)
                @error($key) <p class="text-xs font-medium text-red-600">{{ $message }}</p> @enderror
            @endforeach
        </section>

        {{-- 7. SEO --}}
        <section data-step hidden class="space-y-5">
            <x-admin.step-heading :title="__('SEO')" :description="__('Google\'da nasıl görüneceği. Boş bırakırsan ürün adı ve açıklamanın başı kullanılır.')" />
            @include('admin.partials.seo-fields', [
                'metaTitle' => $product->meta_title,
                'metaDescription' => $product->meta_description,
                'base' => 'shop',
                'fallbackTitle' => 'Ürün adı',
                'titlePlaceholder' => 'Handmade Silk Wedding Dress from Istanbul | TripSpoiler',
                'descriptionPlaceholder' => 'A made-to-measure silk wedding dress by an Istanbul atelier…',
            ])
        </section>

        {{-- 8. Yayın --}}
        <section data-step hidden class="space-y-5">
            <x-admin.step-heading :title="__('Yayın')" :description="__('Ürün sitede görünsün mü, öne çıkarılsın mı?')" />
            <x-admin.status-picker :active="$product->active" />
            <label class="flex cursor-pointer gap-3.5 rounded-2xl border-2 border-slate-200 p-5 transition hover:border-slate-300 has-checked:border-amber-500 has-checked:bg-amber-50/60">
                <input type="checkbox" name="is_featured" value="1" data-label="{{ __('Evet') }}" class="mt-0.5 size-4 accent-amber-500" @checked(old('is_featured', $product->is_featured)) />
                <span>
                    <span class="flex items-center gap-1.5 text-sm font-semibold text-slate-900"><x-admin.icon name="star" class="size-4 fill-amber-400 text-amber-500" /> {{ __('Öne çıkar') }}</span>
                    <span class="mt-1 block text-xs text-slate-500">{{ __('İşaretlersen Mağaza sayfasının en başında gösterilir.') }}</span>
                </span>
            </label>
            <p class="rounded-xl bg-slate-50 px-4 py-3 text-xs text-slate-600 ring-1 ring-slate-200">{{ __('Yayında ve resmi olan en az bir ürün varsa sitede "Shop" menüsü kendiliğinden görünür; hiç yoksa menü gizlenir.') }}</p>
        </section>

        {{-- 9. Onay (sadece eklerken) --}}
        @unless ($editing)
            <section data-step hidden class="space-y-5">
                <x-admin.step-heading :title="__('Onay')" :description="__('Bilgileri kontrol et, doğruysa ürünü oluştur.')" />
                <dl class="divide-y divide-slate-100 overflow-hidden rounded-2xl bg-white ring-1 ring-slate-200">
                    @foreach (['Ürün adı' => 'name', 'URL adı' => 'slug', 'Mağaza' => 'shop_seller_id', 'Kategori' => 'shop_category_id', 'Talep formunda' => 'request_fields[]', 'Görseller' => 'images[]', 'Durum' => 'active', 'Öne çıkan' => 'is_featured'] as $label => $name)
                        <div class="grid grid-cols-3 gap-4 px-5 py-3.5 text-sm">
                            <dt class="text-slate-500">{{ __($label) }}</dt>
                            <dd class="col-span-2 break-all font-medium text-slate-900" data-summary-for="{{ $name }}">—</dd>
                        </div>
                    @endforeach
                </dl>
            </section>
        @endunless
    </x-admin.wizard>
@endsection
