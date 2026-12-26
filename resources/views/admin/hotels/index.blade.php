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
    <div data-live="hotel-missing"><x-admin.badge-note :count="$missing" :text="__('Menüdeki kırmızı sayı: :n genel otel resmi eksik.', ['n' => $missing])" /></div>
    <div class="space-y-6">
        @if ($generalMissing !== null)
            {{-- kartın her yeri genel resimler sayfasını açar --}}
            <x-admin.card class="relative flex flex-wrap items-center gap-x-6 gap-y-3 px-6 py-4 transition hover:bg-slate-200/70">
                <div class="min-w-56 flex-1">
                    <p class="font-semibold text-slate-900"><a href="{{ route('hotels.general') }}" class="after:absolute after:inset-0">{{ __('Genel otel resimleri') }}</a></p>
                    <p class="mt-0.5 text-sm text-slate-500">{{ __('Sitede bütün şehirlerin otel kartlarında bu resimler görünür.') }}</p>
                </div>
                <span data-live="hotel-general">
                    <span @class(['whitespace-nowrap rounded-full px-2.5 py-1 text-xs font-semibold ring-1', 'bg-rose-50 text-rose-700 ring-rose-200' => $generalMissing, 'bg-emerald-50 text-emerald-700 ring-emerald-200' => !$generalMissing])>{{ $generalMissing ? __(':n resim eksik', ['n' => $generalMissing]) : __('Tamam') }}</span>
                </span>
                <svg class="size-5 shrink-0 text-slate-400" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m9 6 6 6-6 6" /></svg>
            </x-admin.card>
        @endif
        <x-admin.card class="overflow-hidden">
            @if ($firms->isEmpty())
                <div class="px-6 py-16 text-center">
                    <p class="text-sm font-semibold text-slate-900">{{ __('Açık otel partneri yok') }}</p>
                    <p class="mt-1 text-sm text-slate-500">{{ __('Yönetim › Partnerler\'de partnere Otel etiketi ve anahtar ekle; şehirler burada çıkar.') }}</p>
                </div>
            @else
                <x-admin.filter-bar :search="$search" placeholder="Şehir ya da ülke ara…"
                    :filters="[['name' => 'country', 'label' => 'Ülke', 'value' => $country, 'options' => $countries, 'icon' => 'globe'], ['name' => 'city', 'label' => 'Şehir', 'value' => $city, 'options' => $cityOptions, 'icon' => 'pin']]" />
                @if ($cities->isEmpty())
                    <p class="border-t border-slate-100 px-6 py-16 text-center text-sm font-semibold text-slate-900">{{ __('Şehir bulunamadı') }}</p>
                @else
                <ul class="divide-y divide-slate-100 border-t border-slate-100">
                    @foreach ($cities as $city)
                        {{-- satırın her yeri şehrin sayfasını açar (bağlantı satırı kaplar); göz ikonu (sitede göster) üstte kalır --}}
                        <li class="group relative flex flex-wrap items-center gap-x-6 gap-y-3 px-6 py-2.5 transition hover:bg-slate-200/70">
                            <div class="flex min-w-56 flex-1 items-center gap-4">
                                <span class="grid size-10 shrink-0 place-items-center rounded-xl bg-slate-100 text-xl leading-none">{{ $city->country?->flag ?: '📍' }}</span>
                                <div class="min-w-0">
                                    <p class="truncate text-base font-semibold text-slate-900"><a href="{{ route('hotels.show', $city) }}" class="after:absolute after:inset-0">{{ $city->name }}</a></p>
                                    <p class="truncate text-xs text-slate-500">{{ $city->country?->name }} · {{ __(':n tıklama', ['n' => $clicks[$city->id] ?? 0]) }}</p>
                                </div>
                            </div>

                            <span class="relative z-10"><x-admin.view-on-site :url="\App\Support\HotelFirms::siteUrl($city)" :active="$active" /></span>
                        </li>
                    @endforeach
                </ul>
                <div class="flex flex-wrap items-center justify-between gap-3 border-t border-slate-100 px-6 py-4 text-sm text-slate-500">
                    <span>{{ __('Toplam') }} <strong class="font-semibold text-slate-700">{{ $cities->total() }}</strong> {{ __('şehir') }}</span>
                    @if ($cities->hasPages()) {{ $cities->links() }} @endif
                </div>
                @endif
            @endif
        </x-admin.card>
    </div>
@endsection
