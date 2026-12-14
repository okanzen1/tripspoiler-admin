@extends('layouts.admin')

@php
    $editing = $category->exists;
    $field = 'mt-1.5 block w-full rounded-xl border border-slate-200 bg-white px-3.5 py-2.5 text-sm outline-none transition placeholder:text-slate-400 focus:border-brand-900 focus:ring-4 focus:ring-brand-900/10';
    $title = $editing ? $category->name : __('Yeni kategori');
@endphp

@section('title', $title)

@section('header')
    <x-admin.page-header :title="$title" :breadcrumb="['Mağaza' => route('shop-products.index'), 'Kategoriler' => route('shop-categories.index')]"
        :description="__('Mağaza sayfasındaki düğmenin adı (İngilizce). Diğer dillere çevrilir.')">
        <x-slot:icon><path d="M4 5h7v7H4zM13 5h7v7h-7zM4 14h7v6H4zM13 14h7v6h-7z" /></x-slot:icon>
    </x-admin.page-header>
@endsection

@section('footer-action')
    <button type="submit" form="category-form" class="inline-flex items-center gap-2 rounded-xl bg-brand-900 px-5 py-2.5 font-semibold text-white shadow-sm transition hover:bg-brand-800">
        <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12.5l4.5 4.5L19 7.5" /></svg>
        {{ $editing ? __('Kaydet') : __('Kategoriyi ekle') }}
    </button>
@endsection

@section('content')
    @include('admin.shop.tabs')

    @if ($editing)
        <x-admin.translation-bar type="shop-category" :model="$category" />
    @endif

    <form id="category-form" action="{{ $editing ? route('shop-categories.update', $category) : route('shop-categories.store') }}" method="POST" class="space-y-6">
        @csrf
        @if ($editing) @method('PUT') @endif

        <x-admin.card class="space-y-5 p-6 sm:p-8">
            <label class="block">
                <span class="text-sm font-medium text-slate-700">{{ __('Kategori adı (İngilizce)') }}</span>
                <input type="text" name="name" required maxlength="60" autocomplete="off" value="{{ old('name', $category->getTranslation('name', 'en', false)) }}" placeholder="Wedding" class="{{ $field }}">
                @error('name') <span class="mt-1 block text-xs font-medium text-red-600">{{ $message }}</span> @enderror
            </label>
            <label class="block">
                <span class="text-sm font-medium text-slate-700">{{ __('URL adı') }} <span class="font-normal text-slate-400">({{ __('boş bırakırsan addan üretilir') }})</span></span>
                <input type="text" name="slug" maxlength="80" autocomplete="off" value="{{ old('slug', $category->slug) }}" placeholder="wedding" class="{{ $field }}">
                @error('slug') <span class="mt-1 block text-xs font-medium text-red-600">{{ $message }}</span> @enderror
            </label>
            <label class="flex cursor-pointer items-start gap-3.5">
                <input type="hidden" name="active" value="0">
                <input type="checkbox" name="active" value="1" class="mt-0.5 size-4 accent-emerald-600" @checked(old('active', $category->active))>
                <span>
                    <span class="block text-sm font-semibold text-slate-900">{{ __('Sitede göster') }}</span>
                    <span class="mt-0.5 block text-xs text-slate-500">{{ __('Kapalıysa düğme görünmez; ürünleri "All" altında görünmeye devam eder.') }}</span>
                </span>
            </label>
        </x-admin.card>
    </form>
@endsection
