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
    @php $missingTotal = array_sum($missing); @endphp
    <div data-live="hotel-missing"><x-admin.badge-note :count="$missingTotal" :text="__('Menüdeki kırmızı sayı: :n otel kartının resmi yok. Her şehirde dört kartın da resmi olmalı.', ['n' => number_format($missingTotal, 0, ',', '.')])" /></div>
    <div class="space-y-6">
        @can('admin')
            <x-admin.card class="flex items-center justify-between gap-5 p-6">
                <div>
                    <p class="font-semibold text-slate-900">{{ __('Sitede göster') }}</p>
                    <p class="mt-1 text-sm text-slate-500">{{ __("Açınca menüde Aktiviteler'in yanına \"Oteller\" gelir; şehir sayfalarında ve \"nerede kalınır\" yazılarında otel kutusu çıkar. Kapatınca hepsi kalkar.") }}</p>
                </div>
                <x-admin.toggle :action="route('hotels.toggle')" :active="$active" :label="__('Oteller sitede görünsün')" />
            </x-admin.card>
        @endcan

        <x-admin.card class="overflow-hidden">
            @if ($firms->isEmpty())
                <div class="px-6 py-16 text-center">
                    <p class="text-sm font-semibold text-slate-900">{{ __('Açık otel partneri yok') }}</p>
                    <p class="mt-1 text-sm text-slate-500">{{ __('Yönetim › Partnerler\'de partnere Otel etiketi ve anahtar ekle; şehirler burada çıkar.') }}</p>
                </div>
            @else
                <x-admin.filter-bar :search="$search" placeholder="Şehir ya da ülke ara…"
                    :tabs="$cards ? ['name' => 'status', 'value' => $status, 'options' => ['' => ['Tümü', $total], 'missing' => ['Resmi eksik', count($missing)], 'done' => ['Resmi tamam', $total - count($missing)]]] : null"
                    :filters="[['name' => 'country', 'label' => 'Ülke', 'value' => $country, 'options' => $countries, 'icon' => 'globe'], ['name' => 'city', 'label' => 'Şehir', 'value' => $city, 'options' => $cityOptions, 'icon' => 'pin']]" />
                @if ($cities->isEmpty())
                    <p class="border-t border-slate-100 px-6 py-16 text-center text-sm font-semibold text-slate-900">{{ __('Şehir bulunamadı') }}</p>
                @else
                @php $warn = '<path d="M12 9v4M12 17h.01M10.3 3.9 1.8 18a2 2 0 0 0 1.7 3h17a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0Z" />'; @endphp
                <ul class="divide-y divide-slate-100 border-t border-slate-100">
                    @foreach ($cities as $city)
                        @php $left = $missing[$city->id] ?? 0; @endphp
                        {{-- satırın her yeri şehrin sayfasını açar (bağlantı satırı kaplar); "Sitede gör" üstte kalır --}}
                        <li class="group relative flex flex-wrap items-center gap-x-6 gap-y-3 px-6 py-2.5 transition hover:bg-slate-50">
                            <div class="flex min-w-56 flex-1 items-center gap-4">
                                <span class="grid size-10 shrink-0 place-items-center rounded-xl bg-slate-100 text-xl leading-none">{{ $city->country?->flag ?: '📍' }}</span>
                                <div class="min-w-0">
                                    <a href="{{ route('hotels.show', $city) }}" class="block truncate text-base font-semibold text-slate-900 after:absolute after:inset-0 group-hover:text-brand-900">{{ $city->name }}</a>
                                    <p class="truncate text-xs text-slate-500">{{ $city->country?->name }} · {{ __(':n tıklama', ['n' => $clicks[$city->id] ?? 0]) }}</p>
                                </div>
                            </div>

                            @if ($cards)
                                {{-- dört kartın küçük resimleri; resmi olmayan kesik çizgili --}}
                                <div class="flex items-center gap-1.5" data-live="hotel-thumbs-{{ $city->id }}">
                                    @foreach (\App\Support\HotelFirms::CARDS as $code => $name)
                                        @php $image = $images[$city->id][$code] ?? null; @endphp
                                        @if ($image)
                                            <img src="{{ $image }}" alt="{{ $name }}" title="{{ $name }}" loading="lazy" class="h-10 w-14 rounded-lg object-cover ring-1 ring-slate-200">
                                        @else
                                            <span title="{{ $name }}: {{ __('Resim eksik') }}" class="grid h-10 w-14 place-items-center rounded-lg border border-dashed border-rose-300 bg-rose-50/60 text-rose-400"><svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="4" width="18" height="16" rx="2" /><circle cx="9" cy="10" r="2" /><path d="m21 16-5-5L5 20" /></svg></span>
                                        @endif
                                    @endforeach
                                </div>
                                <div class="w-32" data-live="hotel-count-{{ $city->id }}">
                                    @if ($left)
                                        <span class="inline-flex items-center gap-1.5 whitespace-nowrap rounded-full bg-rose-50 px-2.5 py-1 text-xs font-semibold text-rose-700 ring-1 ring-rose-200"><svg class="size-3.5 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">{!! $warn !!}</svg>{{ __(':n resim eksik', ['n' => $left]) }}</span>
                                    @else
                                        <span class="inline-flex items-center gap-1.5 whitespace-nowrap rounded-full bg-emerald-50 px-2.5 py-1 text-xs font-semibold text-emerald-700 ring-1 ring-emerald-200"><svg class="size-3.5 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m5 12.5 4.5 4.5L19 7.5" /></svg>{{ __('Tamam') }}</span>
                                    @endif
                                </div>
                            @endif

                            <div class="flex items-center gap-2">
                                @if ($active)
                                    <a href="{{ \App\Support\HotelFirms::siteUrl($city) }}" target="_blank" rel="noopener" class="relative z-10 whitespace-nowrap rounded-xl px-3 py-2 text-sm font-medium text-slate-500 transition hover:bg-white hover:text-brand-900">{{ __('Sitede gör') }} ↗</a>
                                @endif
                                <span class="inline-flex shrink-0 items-center gap-1.5 rounded-xl px-3.5 py-2 text-sm font-semibold text-brand-900 ring-1 ring-slate-200 transition group-hover:bg-white group-hover:ring-brand-200" aria-hidden="true">
                                    <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 20h9M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4Z" /></svg>
                                    {{ __('Düzenle') }}
                                </span>
                            </div>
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
