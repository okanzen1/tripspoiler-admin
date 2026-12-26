@extends('layouts.admin')

@php
    $editing = $key !== null;
    $selectedIcon = old('icon', $item['icon'] ?? 'star');
    $selectedColor = old('color', $item['color'] ?? 'indigo');
    $field = 'mt-1.5 block w-full rounded-xl border border-slate-200 bg-white px-3.5 py-2.5 text-sm outline-none transition placeholder:text-slate-400 focus:border-brand-900 focus:ring-4 focus:ring-brand-900/10';
@endphp

@section('title', $editing ? 'Düğmeyi düzenle' : 'Yeni düğme')

@section('header')
    <x-admin.page-header :title="$editing ? __('Düğmeyi düzenle') : __('Yeni düğme')" :breadcrumb="['Yönetim' => route('management.index'), 'Site kılavuzu' => route('site-guide.index')]"
        :description="__('Sitenin sağındaki yuvarlak düğme: adı, açacağı sayfa, ikonu ve rengi.')">
        <x-slot:icon><circle cx="12" cy="4.5" r="2.5" /><circle cx="12" cy="12" r="2.5" /><circle cx="12" cy="19.5" r="2.5" /><path d="M12 7v2.5M12 14.5V17" /></x-slot:icon>
    </x-admin.page-header>
@endsection

@section('footer-action')
    <button type="submit" form="site-guide-form" class="inline-flex items-center gap-2 rounded-xl bg-brand-900 px-5 py-2.5 font-semibold text-white shadow-sm transition hover:bg-brand-800">
        <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12.5l4.5 4.5L19 7.5" /></svg>
        {{ $editing ? __('Kaydet') : __('Düğmeyi ekle') }}
    </button>
@endsection

@section('content')
    @if ($editing)
        <x-admin.translation-bar type="section" :model="$text" />
    @endif

    <form id="site-guide-form" action="{{ $editing ? route('site-guide.update', $key) : route('site-guide.store') }}" method="POST" class="space-y-6">
        @csrf
        @if ($editing) @method('PUT') @endif

        <x-admin.card class="grid gap-5 p-6 sm:p-8 lg:grid-cols-2">
            <label class="block">
                <span class="text-sm font-medium text-slate-700">{{ __('Ad (İngilizce)') }}</span>
                <input type="text" name="name" required maxlength="40" autocomplete="off" placeholder="Holidays" value="{{ old('name', $text?->getTranslation('title', 'en', false)) }}" class="{{ $field }}">
                <span class="mt-1 block text-xs text-slate-500">{{ __('Üzerine gelince görünür. Çevirisi olmayan dilde İngilizcesi yazar.') }}</span>
                @error('name') <span class="mt-1 block text-xs font-medium text-red-600">{{ $message }}</span> @enderror
            </label>
            <label class="block">
                <span class="text-sm font-medium text-slate-700">{{ __('Bağlantı') }}</span>
                <input type="text" name="link" required maxlength="500" autocomplete="off" placeholder="/holidays" value="{{ old('link', $item['link'] ?? '') }}" class="{{ $field }}">
                <span class="mt-1 block text-xs text-slate-500">{{ __('Site içi adres / ile başlar (ör. /cities/istanbul); dil öneki otomatik eklenir. Tam adres https:// ile başlar.') }}</span>
                @error('link') <span class="mt-1 block text-xs font-medium text-red-600">{{ $message }}</span> @enderror
            </label>
        </x-admin.card>

        <x-admin.card class="p-6 sm:p-8">
            <x-admin.step-heading :title="__('Renk')" :description="__('İkonun rengi; o sayfadayken düğme bu renkle dolar.')" />
            <div class="mt-5 grid grid-cols-4 gap-2 lg:grid-cols-8">
                @foreach (\App\Support\SiteGuide::COLORS as $color => [$label, , $solid])
                    <label class="flex cursor-pointer flex-col items-center gap-1.5 rounded-2xl p-3 text-center ring-1 ring-slate-200 transition hover:bg-slate-50 has-[:checked]:bg-brand-50 has-[:checked]:ring-2 has-[:checked]:ring-brand-900">
                        <input type="radio" name="color" value="{{ $color }}" class="sr-only" @checked($selectedColor === $color)>
                        <span class="size-7 rounded-full {{ $solid }}"></span>
                        <span class="w-full truncate text-xs font-medium text-slate-500">{{ __($label) }}</span>
                    </label>
                @endforeach
            </div>
            @error('color') <span class="mt-1 block text-xs font-medium text-red-600">{{ $message }}</span> @enderror
        </x-admin.card>

        <x-admin.card class="p-6 sm:p-8">
            <x-admin.step-heading :title="__('İkon')" :description="__('Düğmenin konusuna uyan birine tıkla.')" />
            <div class="mt-5 grid grid-cols-4 gap-2 sm:grid-cols-6 lg:grid-cols-8">
                @foreach (\App\Support\FeatureIcons::ICONS as $icon => [$label])
                    <label class="group flex cursor-pointer flex-col items-center gap-1.5 rounded-2xl p-3 text-center ring-1 ring-slate-200 transition hover:bg-slate-50 has-[:checked]:bg-brand-50 has-[:checked]:ring-2 has-[:checked]:ring-brand-900" title="{{ __($label) }}">
                        <input type="radio" name="icon" value="{{ $icon }}" class="sr-only" @checked($selectedIcon === $icon)>
                        <span class="text-slate-500 group-has-[:checked]:text-brand-900">{!! \App\Support\FeatureIcons::svg($icon) !!}</span>
                        <span class="w-full truncate text-[10px] font-medium text-slate-500">{{ __($label) }}</span>
                    </label>
                @endforeach
            </div>
            @error('icon') <span class="mt-1 block text-xs font-medium text-red-600">{{ $message }}</span> @enderror
        </x-admin.card>

        <x-admin.card class="p-6 sm:p-8">
            <x-admin.step-heading :title="__('Yayın')" :description="__('Düğme sitede görünsün mü?')" />
            <div class="mt-4"><x-admin.status-picker :active="$active" /></div>
        </x-admin.card>
    </form>
@endsection
