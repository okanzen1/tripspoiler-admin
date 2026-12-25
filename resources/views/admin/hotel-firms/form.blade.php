@extends('layouts.admin')

@php $new = !$firm['code']; @endphp
@section('title', $new ? 'Yeni otel firması' : $firm['name'])

@section('header')
    <x-admin.page-header :title="$new ? __('Yeni otel firması') : $firm['name']" :breadcrumb="['Yönetim' => route('management.index'), 'Otel firmaları' => route('hotel-firms.index')]">
        <x-slot:icon><path d="M3 19V6M3 16h18v3M21 16v-3a3 3 0 0 0-3-3h-7v6" /><circle cx="7" cy="11.5" r="2" /></x-slot:icon>
    </x-admin.page-header>
@endsection

@section('footer-action')
    <button type="submit" form="firm-form" class="inline-flex items-center gap-2 rounded-xl bg-brand-900 px-5 py-2.5 font-semibold text-white shadow-sm transition hover:bg-brand-800">{{ __('Kaydet') }}</button>
@endsection

@section('content')
    @php $field = 'mt-1.5 block w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm outline-none focus:border-brand-900 focus:ring-4 focus:ring-brand-900/10'; @endphp
    <x-admin.card class="p-6 sm:p-8">
        <form id="firm-form" action="{{ $new ? route('hotel-firms.store') : route('hotel-firms.update', $firm['code']) }}" method="POST" class="space-y-5">
            @csrf
            @unless ($new) @method('PUT') @endunless
            <label class="block max-w-xl">
                <span class="text-sm font-medium text-slate-700">{{ __('Firma adı') }}</span>
                <input type="text" name="name" required maxlength="50" value="{{ old('name', $firm['name']) }}" class="{{ $field }}">
                @error('name') <span class="mt-1 block text-xs font-medium text-red-600">{{ $message }}</span> @enderror
            </label>
            <label class="block">
                <span class="text-sm font-medium text-slate-700">{{ __('Adres') }}</span>
                <textarea name="url" rows="2" required maxlength="1000" class="{{ $field }} font-mono">{{ old('url', $firm['url']) }}</textarea>
                <span class="mt-1 block text-xs text-slate-500">{{ __('Tek adres bütün şehirlere yeter: {city} yerine şehrin, {country} yerine ülkenin adı gelir. {campaign} tıklamanın hangi şehirden geldiğini söyler.') }}</span>
                @error('url') <span class="mt-1 block text-xs font-medium text-red-600">{{ $message }}</span> @enderror
            </label>
            <label class="block max-w-xl">
                <span class="text-sm font-medium text-slate-700">{{ __('Otel listesi anahtarı (isteğe bağlı)') }}</span>
                <input type="password" name="api_key" maxlength="300" autocomplete="new-password" placeholder="{{ $firm['key'] ? __('Kayıtlı. Değiştirmek için yenisini yapıştır') : __('Anahtarı buraya yapıştır') }}" class="{{ $field }}">
                <span class="mt-1 block text-xs text-slate-500">{{ __('Otellerin adı, resmi ve puanı bununla gelir; şimdilik sadece Stay22 için (Stay22 › Settings › API tokens). Anahtar yoksa şehir sayfasında yalnızca "Otelleri gör" kartı çıkar.') }}</span>
                @error('api_key') <span class="mt-1 block text-xs font-medium text-red-600">{{ $message }}</span> @enderror
            </label>
            @if ($firm['key'])
                <label class="flex items-center gap-2 text-sm text-slate-600"><input type="checkbox" name="remove_key" value="1" class="rounded border-slate-300"> {{ __('Kayıtlı anahtarı sil') }}</label>
            @endif
        </form>
    </x-admin.card>
@endsection
