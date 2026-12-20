@extends('layouts.admin')

@php
    $editing = $seller->exists;
    $field = 'mt-1.5 block w-full rounded-xl border border-slate-200 bg-white px-3.5 py-2.5 text-sm outline-none transition placeholder:text-slate-400 focus:border-brand-900 focus:ring-4 focus:ring-brand-900/10';
    $title = $editing ? $seller->name : __('Yeni satıcı');
@endphp

@section('title', $title)

@section('header')
    <x-admin.page-header :title="$title" :breadcrumb="['Mağaza' => route('shop-products.index'), 'Satıcılar' => route('shop-sellers.index')]"
        :description="__('Satıcının adı sitede “Sold by …” olarak görünür. E-postası gizlidir.')">
        <x-slot:icon><path d="M3 9l1.5-5h15L21 9M4 9v11h16V9M3 9h18M9 20v-6h6v6" /></x-slot:icon>
    </x-admin.page-header>
@endsection

@section('footer-action')
    <button type="submit" form="seller-form" class="inline-flex items-center gap-2 rounded-xl bg-brand-900 px-5 py-2.5 font-semibold text-white shadow-sm transition hover:bg-brand-800">
        <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12.5l4.5 4.5L19 7.5" /></svg>
        {{ $editing ? __('Kaydet') : __('Satıcıyı ekle') }}
    </button>
@endsection

@section('content')
    @include('admin.shop.tabs')

    @if ($editing && filled($seller->getTranslation('about', 'en', false)))
        <x-admin.translation-bar type="shop-seller" :model="$seller" />
    @endif

    <form id="seller-form" action="{{ $editing ? route('shop-sellers.update', $seller) : route('shop-sellers.store') }}" method="POST" class="space-y-6">
        @csrf
        @if ($editing) @method('PUT') @endif

        <x-admin.card class="space-y-5 p-6 sm:p-8">
            <x-admin.step-heading :title="__('Satıcı')" :description="__('Sitede görünecek ad ve kısa tanıtım (İngilizce).')" />
            <label class="block">
                <span class="text-sm font-medium text-slate-700">{{ __('Satıcı adı') }}</span>
                <input type="text" name="name" required maxlength="120" autocomplete="off" value="{{ old('name', $seller->name) }}" placeholder="Atelier Nur" class="{{ $field }}">
                @error('name') <span class="mt-1 block text-xs font-medium text-red-600">{{ $message }}</span> @enderror
            </label>
            <label class="block">
                <span class="text-sm font-medium text-slate-700">{{ __('Kısa tanıtım') }} <span class="font-normal text-slate-400">({{ __('isteğe bağlı, İngilizce') }})</span></span>
                <textarea name="about" rows="3" maxlength="1000" placeholder="A family-run bridal atelier in Istanbul since 1998." class="{{ $field }} resize-y">{{ old('about', $seller->getTranslation('about', 'en', false)) }}</textarea>
                @error('about') <span class="mt-1 block text-xs font-medium text-red-600">{{ $message }}</span> @enderror
            </label>
        </x-admin.card>

        <x-admin.card class="space-y-5 p-6 sm:p-8">
            <x-admin.step-heading :title="__('Talep e-postası')" :description="__('Misafirin talepleri bu adrese gider. Sitede, misafire giden maillerde ve işlem kaydında hiç görünmez; şifreli saklanır.')" />
            <label class="block">
                <span class="text-sm font-medium text-slate-700">{{ __('Satıcının e-postası') }}</span>
                @php $hideEmail = $seller->exists && !auth()->user()->isAdmin(); @endphp
                <input type="email" name="contact_email" @required(!$hideEmail) maxlength="190" autocomplete="off" value="{{ old('contact_email', $hideEmail ? '' : $seller->contact_email) }}" placeholder="{{ $hideEmail ? $seller->maskedEmail() : 'orders@atelier.com' }}" class="{{ $field }}">
                @if ($hideEmail)<span class="mt-1 block text-xs text-slate-500">{{ __('Kayıtlı adres gizli. Değiştirmek için yenisini yaz; boş bırakırsan aynı kalır.') }}</span>@endif
                @error('contact_email') <span class="mt-1 block text-xs font-medium text-red-600">{{ $message }}</span> @enderror
            </label>
            <div class="flex items-start gap-3 rounded-2xl bg-sky-50 px-4 py-3 text-sm text-sky-900 ring-1 ring-sky-200">
                <svg class="mt-0.5 size-5 shrink-0 text-sky-600" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="5" y="11" width="14" height="9" rx="2" /><path d="M8 11V8a4 4 0 0 1 8 0v3" /></svg>
                <p>{{ __('Satıcı da misafirin e-postasını görmez: yazışma TripSpoiler\'ın aracı adresi üzerinden gider.') }}</p>
            </div>
        </x-admin.card>

        <x-admin.card class="p-6 sm:p-8">
            <label class="flex cursor-pointer items-start gap-3.5">
                <input type="hidden" name="active" value="0">
                <input type="checkbox" name="active" value="1" class="mt-0.5 size-4 accent-emerald-600" @checked(old('active', $seller->active))>
                <span>
                    <span class="block text-sm font-semibold text-slate-900">{{ __('Aktif') }}</span>
                    <span class="mt-0.5 block text-xs text-slate-500">{{ __('Pasif satıcının bütün ürünleri sitede gizlenir.') }}</span>
                </span>
            </label>
        </x-admin.card>
    </form>
@endsection
