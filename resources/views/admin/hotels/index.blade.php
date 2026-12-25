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
                <div class="relative overflow-x-auto border-t border-slate-100">
                <table class="w-full text-left text-sm">
                    <thead class="border-b border-slate-100 bg-slate-50/60 text-xs text-slate-500">
                        <tr>
                            <th class="px-6 py-3 font-medium">{{ __('Şehir') }}</th>
                            <th class="px-6 py-3 text-right font-medium">{{ __('Tıklama (30 gün)') }}</th>
                            @if ($cards) <th class="whitespace-nowrap px-6 py-3 font-medium">{{ __('Kart resimleri') }}</th> @endif
                            <th class="px-6 py-3 font-medium">{{ __('Bağlantıyı dene') }}</th>
                            <th class="px-6 py-3"><span class="sr-only">{{ __('Sitede') }}</span></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach ($cities as $city)
                            {{-- satırın her yeri tıklanır, altında açılır (resources/js/hotel-photo.js); soldaki ok yönü değişir --}}
                            <tr data-hotel-open="{{ route('hotels.show', ['city' => $city, 'kartlar' => 1]) }}" aria-expanded="false" class="group/row cursor-pointer bg-white transition hover:bg-slate-50/60 aria-expanded:bg-slate-50">
                                <td class="px-6 py-3"><svg class="mr-2 inline size-4 text-slate-400 transition-transform group-aria-expanded/row:rotate-90" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m9 6 6 6-6 6" /></svg><a data-hotel-toggle href="{{ route('hotels.show', $city) }}" class="font-semibold text-slate-900 hover:text-brand-900 hover:underline">{{ $city->name }}</a> <span class="text-xs text-slate-400">{{ $city->country?->name }}</span></td>
                                <td class="px-6 py-3 text-right font-semibold tabular-nums text-slate-900">{{ $clicks[$city->id] ?? 0 }}</td>
                                @if ($cards)
                                    @php $filled = $cards - ($missing[$city->id] ?? 0); @endphp
                                    <td class="px-6 py-3" data-live="hotel-count-{{ $city->id }}"><a data-hotel-toggle href="{{ route('hotels.show', $city) }}" @class(['inline-flex items-center gap-1.5 whitespace-nowrap rounded-lg px-2.5 py-1 text-xs font-semibold tabular-nums ring-1 transition', 'bg-emerald-50 text-emerald-700 ring-emerald-200' => $filled >= $cards, 'bg-rose-50 text-rose-700 ring-rose-200 hover:bg-rose-100' => $filled < $cards])>@if ($filled < $cards)<svg class="size-3.5 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 9v4M12 17h.01M10.3 3.9 1.8 18a2 2 0 0 0 1.7 3h17a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0Z" /></svg>@endif{{ $filled }}/{{ $cards }}{{ $filled < $cards ? ' · ' . __(':n resim eksik', ['n' => $cards - $filled]) : '' }}</a></td>
                                @endif
                                <td class="px-6 py-3">
                                    <span class="flex flex-wrap gap-1.5">
                                        @foreach ($firms as $firm)
                                            <a href="{{ \App\Support\HotelFirms::link($firm, $city) }}" target="_blank" rel="noopener noreferrer" class="rounded-lg bg-white px-2.5 py-1 text-xs font-semibold text-slate-700 ring-1 ring-slate-200 transition hover:bg-slate-50">{{ $firm['name'] }} ↗</a>
                                        @endforeach
                                    </span>
                                </td>
                                <td class="px-6 py-3 text-right">
                                    @if ($active)
                                        <a href="{{ \App\Support\HotelFirms::siteUrl($city) }}" target="_blank" rel="noopener" class="whitespace-nowrap text-sm font-medium text-blue-700 hover:underline">{{ __('Sitede gör') }} ↗</a>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
                </div>
                <div class="flex flex-wrap items-center justify-between gap-3 border-t border-slate-100 px-6 py-4 text-sm text-slate-500">
                    <span>{{ __('Toplam') }} <strong class="font-semibold text-slate-700">{{ $cities->total() }}</strong> {{ __('şehir') }}</span>
                    @if ($cities->hasPages()) {{ $cities->links() }} @endif
                </div>
                @endif
            @endif
        </x-admin.card>
    </div>
@endsection
