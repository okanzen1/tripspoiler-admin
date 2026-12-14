@extends('layouts.admin')

@section('title', 'Mağaza kategorileri')

@section('header')
    <x-admin.page-header :title="__('Kategoriler')" :breadcrumb="['Mağaza' => route('shop-products.index')]" :description="__('Sitede Mağaza sayfasındaki düğmeler. Sürükleyerek sırala; boş kategori sitede görünmez.')">
        <x-slot:icon><path d="M4 5h7v7H4zM13 5h7v7h-7zM4 14h7v6H4zM13 14h7v6h-7z" /></x-slot:icon>
        <a href="{{ route('shop-categories.create') }}" class="inline-flex items-center gap-2 rounded-xl bg-brand-900 px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-brand-800">
            <x-admin.icon name="plus" /> {{ __('Yeni kategori') }}
        </a>
    </x-admin.page-header>
@endsection

@section('content')
    @include('admin.shop.tabs')
    <x-admin.todo-list :types="['shop-category']" />

    <x-admin.card class="overflow-hidden">
        @if ($categories->isEmpty())
            <div class="px-6 py-16 text-center">
                <p class="text-sm font-semibold text-slate-900">{{ __('Henüz kategori yok') }}</p>
                <p class="mt-1 text-sm text-slate-500">{{ __('Örn: Wedding, Clothing, Accessories, Home. Kategorisiz ürünler de "All" altında görünür.') }}</p>
            </div>
        @else
            <ul class="divide-y divide-slate-100" data-sortable-grid data-sortable-list data-order-key="shop-categories" data-order-url="{{ route('shop-categories.reorder') }}">
                @foreach ($categories as $category)
                    <li class="flex items-center gap-3 bg-white py-3 pl-3 pr-6 transition hover:bg-slate-50/60" data-card="{{ $category->id }}" data-group="shop">
                        <span data-drag-handle draggable="true" title="{{ __('Sürükleyerek sırala') }}" class="grid size-8 cursor-grab place-items-center rounded-lg text-slate-300 transition hover:bg-slate-100 hover:text-slate-600 active:cursor-grabbing">
                            <svg class="size-4" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><circle cx="9" cy="6" r="1.6" /><circle cx="15" cy="6" r="1.6" /><circle cx="9" cy="12" r="1.6" /><circle cx="15" cy="12" r="1.6" /><circle cx="9" cy="18" r="1.6" /><circle cx="15" cy="18" r="1.6" /></svg>
                        </span>
                        <span data-card-number class="w-5 text-center text-sm font-bold tabular-nums text-slate-500">{{ $loop->iteration }}</span>
                        <div class="min-w-0 flex-1">
                            <a href="{{ route('shop-categories.edit', $category) }}" class="font-semibold text-slate-900 hover:text-brand-900 hover:underline">{{ $category->name }}</a>
                            <span class="ml-2 text-xs text-slate-400">?category={{ $category->slug }}</span>
                            <x-admin.todo-pill type="shop-category" :id="$category->id" class="ml-1" />
                        </div>
                        <a href="{{ route('shop-products.index', ['category' => $category->id]) }}" class="whitespace-nowrap text-sm text-slate-600 hover:underline">{{ $category->products_count }} {{ __('ürün') }}</a>
                        <x-admin.toggle :action="route('shop-categories.toggle', $category)" :active="$category->active" :label="__(':name sitede', ['name' => $category->name])" />
                        <a href="{{ route('shop-categories.edit', $category) }}" title="{{ __('Düzenle') }}" class="grid size-8 place-items-center rounded-lg text-slate-400 transition hover:bg-blue-50 hover:text-blue-700"><x-admin.icon name="pencil" /></a>
                        <form action="{{ route('shop-categories.destroy', $category) }}" method="POST" data-confirm="{{ __('":name" silinsin mi? Ürünleri silinmez, kategorisiz kalır.', ['name' => $category->name]) }}">
                            @csrf
                            @method('DELETE')
                            <button type="submit" title="{{ __('Sil') }}" class="grid size-8 place-items-center rounded-lg text-slate-400 transition hover:bg-red-50 hover:text-red-600"><x-admin.icon name="trash" class="size-[18px]" /></button>
                        </form>
                    </li>
                @endforeach
            </ul>
            <div class="border-t border-slate-100 px-6 py-3 text-sm">
                <span class="hidden items-center gap-1.5 font-medium text-emerald-700" data-order-saved="shop-categories">✓ {{ __('Sıra kaydedildi') }}</span>
            </div>
        @endif
    </x-admin.card>
@endsection
