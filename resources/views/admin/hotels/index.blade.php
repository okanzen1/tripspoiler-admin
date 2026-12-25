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
                <div class="relative overflow-x-auto">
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
                            <tr class="bg-white transition hover:bg-slate-50/60">
                                <td class="px-6 py-3"><a href="{{ route('hotels.show', $city) }}" class="font-semibold text-slate-900 hover:text-brand-900 hover:underline">{{ $city->name }}</a> <span class="text-xs text-slate-400">{{ $city->country?->name }}</span></td>
                                <td class="px-6 py-3 text-right font-semibold tabular-nums text-slate-900">{{ $clicks[$city->id] ?? 0 }}</td>
                                @if ($cards)
                                    @php $filled = (int) ($cardImages[$city->id] ?? 0); @endphp
                                    <td class="px-6 py-3"><a href="{{ route('hotels.show', $city) }}" @class(['whitespace-nowrap rounded-lg px-2.5 py-1 text-xs font-semibold tabular-nums ring-1 transition', 'bg-emerald-50 text-emerald-700 ring-emerald-200' => $filled >= $cards, 'bg-blue-50 text-blue-700 ring-blue-100 hover:bg-blue-100' => $filled < $cards])>{{ $filled }}/{{ $cards }}{{ $filled < $cards ? ' · ' . __('Resim ekle') : '' }}</a></td>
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
            @endif
        </x-admin.card>
    </div>
@endsection
