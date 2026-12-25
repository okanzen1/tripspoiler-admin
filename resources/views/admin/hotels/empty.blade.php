@extends('layouts.admin')

@section('title', 'Oteller')

@section('header')
    <x-admin.page-header :title="__('Oteller')" :description="__('Şehirlerin otel sayfaları. Oteller firmadan kendiliğinden gelir, tek tek eklenmez.')">
        <x-slot:icon><path d="M3 19V6M3 16h18v3M21 16v-3a3 3 0 0 0-3-3h-7v6" /><circle cx="7" cy="11.5" r="2" /></x-slot:icon>
        @can('admin')
            <a href="{{ route('partners.index', ['tur' => 'hotel']) }}" class="inline-flex items-center gap-2 rounded-xl bg-brand-900 px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-brand-800">{{ __('Otel partnerleri') }}</a>
        @endcan
    </x-admin.page-header>
@endsection

@section('content')
    <div class="space-y-6">
        @include('admin.hotels._toggle')
        <x-admin.card class="overflow-hidden">
            <div class="px-6 py-16 text-center">
                <p class="text-sm font-semibold text-slate-900">{{ __('Açık otel partneri yok') }}</p>
                <p class="mt-1 text-sm text-slate-500">{{ __('Yönetim › Partnerler\'de partnere Otel etiketi ve anahtar ekle; şehirler burada çıkar.') }}</p>
            </div>
        </x-admin.card>
    </div>
@endsection
