@extends('layouts.admin')

@section('title', 'Ürünler')

@section('header')
    <x-admin.page-header :title="__('Ürünler')" description="{{ $visibleCount }} sitede · toplam {{ $totalCount }} ürün">
        <x-slot:icon><path d="M6 7h12l1 13H5z" /><path d="M9 7a3 3 0 0 1 6 0" /></x-slot:icon>
        <a href="{{ route('shop-categories.index') }}" title="{{ __('Sitede ürünleri gruplayan düğmeler') }}"
            class="inline-flex items-center gap-2 rounded-xl bg-white px-4 py-2.5 text-sm font-semibold text-fuchsia-700 ring-1 ring-fuchsia-200 transition hover:bg-fuchsia-50">
            <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 5h7v7H4zM13 5h7v7h-7zM4 14h7v6H4zM13 14h7v6h-7z" /></svg>
            {{ __('Kategoriler') }}
        </a>
        @if ($hasSellers)
            <a href="{{ route('shop-products.create') }}"
                class="inline-flex items-center gap-2 rounded-xl bg-brand-900 px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-brand-800">
                <x-admin.icon name="plus" /> {{ __('Yeni ürün') }}
            </a>
        @endif
    </x-admin.page-header>
@endsection

@section('content')
    {{-- Başlarken: mağaza yoksa ürün eklenemez --}}
    @unless ($hasSellers)
        <div class="mb-6 flex flex-wrap items-center gap-4 rounded-2xl bg-fuchsia-50 px-5 py-4 ring-1 ring-fuchsia-200">
            <span class="grid size-10 shrink-0 place-items-center rounded-xl bg-fuchsia-600 text-white">
                <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 9l1.5-5h15L21 9M4 9v11h16V9M3 9h18M9 20v-6h6v6" /></svg>
            </span>
            <div class="min-w-0 flex-1 text-sm">
                <p class="font-semibold text-fuchsia-900">{{ __('Önce bir mağaza ekle') }}</p>
                <p class="text-fuchsia-800">{{ __('Her ürünün bir mağazası olur. Mağazanın adı sitede görünür, e-postası gizli kalır; talepler ona bizim üzerimizden gider.') }}</p>
            </div>
            @can('admin')
                <a href="{{ route('shop-sellers.create') }}" class="inline-flex items-center gap-2 rounded-xl bg-fuchsia-600 px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-fuchsia-700">
                    <x-admin.icon name="plus" /> {{ __('Mağaza ekle') }}
                </a>
            @else
                <p class="text-sm font-semibold text-fuchsia-900">{{ __('Mağazayı yönetici ekler.') }}</p>
            @endcan
        </div>
    @endunless

    <x-admin.todo-list :types="['shop-product', 'shop-category']" />
    <x-admin.content-todo :types="['shop-product']" />

    <x-admin.card class="overflow-hidden">
        <x-admin.filter-bar :search="$search" placeholder="Ürün adı ya da URL ara…"
            :tabs="['name' => 'status', 'value' => $status, 'options' => ['' => ['Tümü', $filteredTotal], 'active' => ['Yayında', $filteredActive], 'passive' => ['Pasif', $filteredTotal - $filteredActive]]]"
            :filters="array_values(array_filter([
                $filterCategories ? ['name' => 'category', 'label' => 'Kategori', 'value' => $categoryId, 'options' => $filterCategories + ['none' => __('Kategorisiz')], 'icon' => 'image'] : null,
                $filterSellers->isNotEmpty() ? ['name' => 'seller', 'label' => 'Mağaza', 'value' => $sellerId, 'options' => $filterSellers->all(), 'icon' => 'link'] : null,
            ]))" />

        @if ($products->isEmpty())
            <div class="border-t border-slate-100 px-6 py-16 text-center">
                <div class="mx-auto grid size-12 place-items-center rounded-2xl bg-fuchsia-50 text-fuchsia-700">
                    <svg class="size-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 7h12l1 13H5z" /><path d="M9 7a3 3 0 0 1 6 0" /></svg>
                </div>
                <p class="mt-4 text-sm font-semibold text-slate-900">{{ $totalCount ? __('Ürün bulunamadı') : __('Henüz ürün yok') }}</p>
                <p class="mt-1 text-sm text-slate-500">{{ $totalCount ? __('Filtreyi değiştir.') : __('Yayında en az bir ürün olunca sitede "Shop" menüsü kendiliğinden görünür.') }}</p>
            </div>
        @else
            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead class="border-y border-slate-100 bg-slate-50/60 text-xs text-slate-500">
                        <tr>
                            <th class="w-14 py-3 pl-4 pr-0 text-center font-medium" title="{{ __('Sitede bu sırayla görünür. Tutamaçtan sürükleyerek değiştir.') }}">{{ __('Sıra') }}</th>
                            <th class="px-6 py-3 font-medium">{{ __('Ürün') }}</th>
                            <th class="px-6 py-3 font-medium">{{ __('Mağaza') }}</th>
                            <th class="px-6 py-3 font-medium">{{ __('Kategori') }}</th>
                            <th class="px-6 py-3 text-center font-medium" title="{{ __('Yıldızlı ürünler Mağaza sayfasının en başında gösterilir') }}">{{ __('Öne çıkan') }}</th>
                            <th class="px-6 py-3 font-medium">{{ __('Yayında') }}</th>
                            <th class="px-6 py-3"><span class="sr-only">{{ __('İşlemler') }}</span></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100" data-sortable-grid data-sortable-list data-order-key="shop-products" data-order-url="{{ route('shop-products.reorder') }}">
                        @foreach ($products as $product)
                            <tr class="bg-white transition hover:bg-slate-50/60" data-card="{{ $product->id }}" data-group="shop">
                                <td class="py-3 pl-4 pr-0">
                                    <div class="flex items-center gap-1">
                                        <span data-drag-handle draggable="true" title="{{ __('Sürükleyerek sırala') }}"
                                            class="grid size-7 cursor-grab place-items-center rounded-lg text-slate-300 transition hover:bg-slate-100 hover:text-slate-600 active:cursor-grabbing">
                                            <svg class="size-4" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><circle cx="9" cy="6" r="1.6" /><circle cx="15" cy="6" r="1.6" /><circle cx="9" cy="12" r="1.6" /><circle cx="15" cy="12" r="1.6" /><circle cx="9" cy="18" r="1.6" /><circle cx="15" cy="18" r="1.6" /></svg>
                                        </span>
                                        <span data-card-number class="min-w-5 text-center text-sm font-bold tabular-nums text-slate-500">{{ $positions[$product->id] ?? '' }}</span>
                                    </div>
                                </td>
                                <td class="px-6 py-3">
                                    <div class="flex items-center gap-3.5">
                                        @if ($url = $product->cover?->url('sm'))
                                            <img data-zoom src="{{ $url }}" alt="" loading="lazy" class="h-12 w-16 shrink-0 rounded-lg object-cover ring-1 ring-slate-200" />
                                        @else
                                            <span class="grid h-12 w-16 shrink-0 place-items-center rounded-lg bg-slate-100 text-slate-400 ring-1 ring-slate-200" title="{{ __('Görsel yok') }}">
                                                <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="4" width="18" height="16" rx="2" /><circle cx="9" cy="10" r="2" /><path d="m21 16-5-5L5 20" /></svg>
                                            </span>
                                        @endif
                                        <div class="min-w-0 max-w-md">
                                            <a href="{{ route('shop-products.edit', $product) }}" class="line-clamp-1 font-semibold text-slate-900 hover:text-brand-900 hover:underline">{{ $product->name }}</a>
                                            <div class="mt-0.5 flex flex-wrap items-center gap-1.5 text-xs text-slate-500">
                                                <x-admin.todo-pill type="shop-product" :id="$product->id" />
                                                @if ($product->otherLocales())
                                                    <span class="rounded-md bg-brand-50 px-1.5 py-0.5 font-medium text-brand-900" title="{{ strtoupper(implode(', ', $product->otherLocales())) }}">+{{ count($product->otherLocales()) }} dil</span>
                                                @endif
                                                @if ($product->reviews_count)
                                                    <span class="rounded-md bg-amber-50 px-1.5 py-0.5 font-medium text-amber-700">{{ $product->reviews_count }} {{ __('yorum') }}</span>
                                                @endif
                                            </div>
                                        </div>
                                    </div>
                                </td>
                                <td class="whitespace-nowrap px-6 py-3 text-slate-700">
                                    {{ $product->seller?->name }}
                                    @if ($product->seller && !$product->seller->active)
                                        <span class="ml-1 rounded-md bg-slate-100 px-1.5 py-0.5 text-[11px] font-medium text-slate-500">{{ __('pasif') }}</span>
                                    @endif
                                </td>
                                <td class="whitespace-nowrap px-6 py-3 text-slate-700">
                                    @if ($product->category)
                                        {{ $product->category->name }}
                                    @else
                                        <span class="text-slate-300">—</span>
                                    @endif
                                </td>
                                <td class="px-6 py-3 text-center">
                                    <x-admin.toggle variant="star" :action="route('shop-products.featured', $product)" :active="$product->is_featured" :label="__('Öne çıkar (Mağaza sayfasında en başta)')" />
                                </td>
                                <td class="px-6 py-3">
                                    <x-admin.toggle :action="route('shop-products.toggle', $product)" :active="$product->active" :label="__(':name yayında', ['name' => $product->name])" />
                                    @if ($product->active && !$product->cover)
                                        <span class="mt-1 block whitespace-nowrap text-[11px] font-semibold text-amber-600" title="{{ __('Resim eklenince sitede kendiliğinden görünür') }}">{{ __('Resim yok · sitede görünmüyor') }}</span>
                                    @elseif ($product->active && $product->seller && !$product->seller->active)
                                        <span class="mt-1 block whitespace-nowrap text-[11px] font-semibold text-amber-600">{{ __('Mağaza pasif · sitede görünmüyor') }}</span>
                                    @endif
                                </td>
                                <td class="px-6 py-3">
                                    <div class="flex items-center justify-end gap-1.5">
                                        <x-admin.view-on-site :url="$product->siteUrl()" :active="$product->active" :toggle="route('shop-products.toggle', $product)" />
                                        <a href="{{ route('shop-products.edit', $product) }}" data-tip="{{ __('Düzenle') }}" aria-label="{{ __('Düzenle') }}"
                                            class="grid size-9 shrink-0 place-items-center rounded-lg bg-blue-50 text-blue-700 ring-1 ring-blue-100 transition hover:bg-blue-100 hover:ring-blue-200">
                                            <x-admin.icon name="pencil" class="size-[18px]" />
                                        </a>
                                        <form action="{{ route('shop-products.destroy', $product) }}" method="POST" data-confirm="{{ __('":name" silinsin mi? Görselleri, soruları ve yorumlarıyla birlikte silinir.', ['name' => $product->name]) }}">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" data-tip="{{ __('Sil') }}" aria-label="{{ $product->name }} sil"
                                                class="grid size-9 place-items-center rounded-lg text-slate-400 transition hover:bg-red-50 hover:text-red-600">
                                                <x-admin.icon name="trash" class="size-[18px]" />
                                            </button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="flex items-center justify-between border-t border-slate-100 px-6 py-3.5 text-sm text-slate-500">
                <span class="hidden items-center gap-1.5 font-medium text-emerald-700" data-order-saved="shop-products">✓ {{ __('Sıra kaydedildi') }}</span>
                <span>{{ __('Toplam') }} <strong class="font-semibold text-slate-700">{{ $products->total() }}</strong> {{ __('ürün') }}</span>
                @if ($products->hasPages()) {{ $products->links() }} @endif
            </div>
        @endif
    </x-admin.card>
@endsection
