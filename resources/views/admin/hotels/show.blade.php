@extends('layouts.admin')

@section('title', $city->name . ' · ' . __('Oteller'))

@section('header')
    <x-admin.page-header :title="$city->name" :breadcrumb="['Oteller' => route('hotels.index')]" :description="__('Otellerin adı, fotoğrafı ve puanı Stay22\'den canlı gelir, kaydedilmez. Sadece senin seçimlerin kaydedilir.')">
        <x-slot:icon><path d="M3 19V6M3 16h18v3M21 16v-3a3 3 0 0 0-3-3h-7v6" /><circle cx="7" cy="11.5" r="2" /></x-slot:icon>
        @if ($active)
            <a href="{{ \App\Support\HotelFirms::siteUrl($city) }}" target="_blank" rel="noopener"
                class="inline-flex items-center gap-2 rounded-xl px-4 py-2.5 text-sm font-semibold text-slate-700 ring-1 ring-slate-200 transition hover:bg-white">{{ __('Sayfayı aç') }} ↗</a>
        @endif
    </x-admin.page-header>
@endsection

@section('content')
    <div class="space-y-6">
        {{-- Şehrin sitedeki dört kartı (Booking.com, Expedia…): arka plan resmi. Otel listesi gelse de gelmese de durur --}}
        @if ($cards)
            <x-admin.card class="overflow-hidden">
                <div class="border-b border-slate-100 px-6 py-4">
                    <p class="font-semibold text-slate-900">{{ __('Kart resimleri') }}</p>
                    <p class="mt-0.5 text-sm text-slate-500">{{ __('Sitede bu şehrin "Otelleri gör" kartlarının arkasında görünür. Dördünün de resmi olmalı.') }}</p>
                </div>
                <div class="relative overflow-x-auto">
                    <table class="w-full text-left text-sm">
                        <tbody class="divide-y divide-slate-100">
                            @foreach ($cards as $code => $name)
                                @php
                                    $id = \App\Models\HotelChoice::CARD_PREFIX . $code;
                                    $own = $choices->get($id)?->imageUrl('sm');
                                    $blank = "data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 4 3'%3E%3Cpath fill='%231f2a4d' d='M0 0h4v3H0z'/%3E%3C/svg%3E";
                                @endphp
                                <tr class="bg-white transition hover:bg-slate-50/60">
                                    <td class="px-6 py-3">
                                        <div class="flex items-center gap-3.5">
                                            <img data-zoom data-image-thumb data-live-src="{{ $blank }}" src="{{ $own ?: $blank }}" alt="" loading="lazy" class="h-12 w-16 shrink-0 rounded-lg bg-slate-100 object-cover ring-1 ring-slate-200">
                                            <div>
                                                <p class="font-semibold text-slate-900">{{ $name }}</p>
                                                <span data-image-badge @class(['rounded-md bg-sky-50 px-1.5 py-0.5 text-[11px] font-semibold text-sky-700 ring-1 ring-sky-200' => $own, 'hidden' => !$own])>{{ __('Kapak resmi var') }}</span>
                                                <span data-live="hotel-card-{{ $code }}">@if (!$own)<span data-image-gone class="inline-flex items-center gap-1 rounded-md bg-rose-50 px-1.5 py-0.5 text-[11px] font-semibold text-rose-700 ring-1 ring-rose-200"><svg class="size-3.5 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 9v4M12 17h.01M10.3 3.9 1.8 18a2 2 0 0 0 1.7 3h17a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0Z" /></svg>{{ __('Resim eksik') }}</span>@endif</span>
                                            </div>
                                        </div>
                                    </td>
                                    <td class="px-6 py-3">
                                        <div class="flex items-center justify-end gap-1.5">
                                            @if ($canMakeImages)
                                                <span data-hotel-photo-holder data-card data-url="{{ route('hotels.photo', ['city' => $city, 'otel' => $id]) }}">
                                                    <button type="button" data-hotel-photo class="whitespace-nowrap rounded-lg bg-blue-50 px-3 py-2 text-sm font-medium text-blue-700 ring-1 ring-blue-100 transition hover:bg-blue-100 disabled:opacity-60">{{ $own ? __('Resmi değiştir') : __('Resim ekle') }}</button>
                                                </span>
                                            @endif
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </x-admin.card>
        @endif

        <x-admin.card class="overflow-hidden">
            @if (!$ready)
                <div class="px-6 py-16 text-center">
                    <p class="text-sm font-semibold text-slate-900">{{ __('Otel listesi için Stay22 anahtarı gerekiyor') }}</p>
                    <p class="mt-1 text-sm text-slate-500">{{ __('Yönetim › Partnerler\'de partnere Otel etiketi ve anahtar ekle; sonra oteller burada çıkar.') }}</p>
                    @can('admin')
                        <a href="{{ route('partners.index', ['tur' => 'hotel']) }}" class="mt-4 inline-block text-sm font-semibold text-brand-900 hover:underline">{{ __('Partnerler') }} →</a>
                    @endcan
                </div>
            @elseif ($stays === null)
                @unless ($background)
                    <div class="px-6 py-16 text-center">
                        <p class="text-sm font-semibold text-slate-900">{{ __('Stay22\'den cevap gelmedi') }}</p>
                        <p class="mt-1 text-sm text-slate-500">{{ __('Biraz sonra sayfayı yenile. Hep böyleyse Stay22 anahtarını kontrol et.') }}</p>
                        @can('admin')
                            <a href="{{ route('partners.index', ['tur' => 'hotel']) }}" class="mt-4 inline-block text-sm font-semibold text-brand-900 hover:underline">{{ __('Partnerler') }} →</a>
                        @endcan
                    </div>
                @endunless
            @elseif ($stays->isEmpty())
                <div class="px-6 py-16 text-center">
                    <p class="text-sm font-semibold text-slate-900">{{ __('Bu şehirde otel bulunamadı') }}</p>
                </div>
            @else
                <div class="relative overflow-x-auto">
                    <table class="w-full text-left text-sm">
                        <thead class="border-b border-slate-100 bg-slate-50/60 text-xs text-slate-500">
                            <tr>
                                <th class="px-6 py-3 font-medium">{{ __('Otel') }}</th>
                                <th class="px-6 py-3 font-medium">{{ __('Puan') }}</th>
                                <th class="whitespace-nowrap px-6 py-3 text-center font-medium">{{ __('Öne al') }}</th>
                                <th class="whitespace-nowrap px-6 py-3 font-medium">{{ __('Gizle / Göster') }}</th>
                                <th class="px-6 py-3"><span class="sr-only">{{ __('İşlemler') }}</span></th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @foreach ($stays as $stay)
                                @php
                                    $choice = $stay['id'] ? $choices->get($stay['id']) : null;
                                    $own = $choice?->imageUrl('sm');
                                    $key = ['city' => $city, 'otel' => $stay['id']];
                                @endphp
                                <tr class="bg-white transition hover:bg-slate-50/60">
                                    <td class="px-6 py-3">
                                        <div class="flex items-center gap-3.5">
                                            <img data-zoom data-image-thumb data-live-src="{{ $stay['image'] }}" src="{{ $own ?: $stay['image'] }}" alt="" loading="lazy" referrerpolicy="no-referrer" class="h-12 w-16 shrink-0 rounded-lg bg-slate-100 object-cover ring-1 ring-slate-200">
                                            <div class="min-w-48 max-w-md">
                                                <p class="line-clamp-2 font-semibold text-slate-900">{{ $stay['name'] }}</p>
                                                <div class="mt-0.5 flex flex-wrap items-center gap-1.5 text-xs text-slate-500">
                                                    <span class="rounded-md bg-slate-100 px-1.5 py-0.5 font-medium text-slate-600">{{ $stay['type'] === 'hotel' ? __('Otel') : __('Daire') }}</span>
                                                    <span>{{ $stay['supplier'] }}</span>
                                                    <span data-image-badge @class(['rounded-md bg-sky-50 px-1.5 py-0.5 text-[11px] font-semibold text-sky-700 ring-1 ring-sky-200' => $own, 'hidden' => !$own])>{{ __('Kapak resmi var') }}</span>
                                                </div>
                                            </div>
                                        </div>
                                    </td>
                                    <td class="whitespace-nowrap px-6 py-3">
                                        @if ($stay['rating'])
                                            <span class="font-semibold tabular-nums text-slate-900">{{ number_format($stay['rating'], 1, ',', '.') }}</span>
                                            @if ($stay['reviews']) <span class="block text-xs text-slate-500">{{ __(':n yorum', ['n' => number_format($stay['reviews'], 0, ',', '.')]) }}</span> @endif
                                        @else
                                            <span class="text-slate-300">—</span>
                                        @endif
                                    </td>
                                    <td class="px-6 py-3 text-center">
                                        @if ($stay['id']) <x-admin.toggle variant="star" :action="route('hotels.feature', $key)" :active="(bool) $choice?->featured" :label="__('Öne al (listenin başında)')" /> @endif
                                    </td>
                                    <td class="px-6 py-3">
                                        @if ($stay['id']) <x-admin.toggle :action="route('hotels.hide', $key)" :active="!$choice?->hidden" :label="__(':name sitede görünsün', ['name' => $stay['name']])" /> @endif
                                    </td>
                                    <td class="px-6 py-3">
                                        <div class="flex items-center justify-end gap-1.5">
                                            @if ($stay['id'] && $canMakeImages)
                                                <span data-hotel-photo-holder data-url="{{ route('hotels.photo', $key) }}">
                                                    <button type="button" data-hotel-photo class="whitespace-nowrap rounded-lg bg-blue-50 px-3 py-2 text-sm font-medium text-blue-700 ring-1 ring-blue-100 transition hover:bg-blue-100 disabled:opacity-60">{{ __('Fotoğrafı değiştir') }}</button>
                                                </span>
                                            @endif
                                            <a href="{{ $stay['url'] }}" target="_blank" rel="noopener noreferrer" class="whitespace-nowrap rounded-lg bg-white px-3 py-2 text-sm font-medium text-slate-700 ring-1 ring-slate-200 transition hover:bg-slate-50">{{ __('Oteli aç') }} ↗</a>
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <p class="border-t border-slate-100 px-6 py-3.5 text-sm text-slate-500">{{ __('Toplam') }} <strong class="font-semibold text-slate-700">{{ $stays->count() }}</strong> {{ __('otel ve daire') }}</p>
            @endif
        </x-admin.card>

        @if ($gone->isNotEmpty())
            <x-admin.card class="overflow-hidden">
                <div class="border-b border-slate-100 px-6 py-4">
                    <p class="font-semibold text-slate-900">{{ __('Gizlediğin, şu an listede olmayan oteller') }}</p>
                    <p class="mt-0.5 text-sm text-slate-500">{{ __('Stay22 bunları şu an göndermiyor; adları kaydedilmediği için yalnızca numaraları görünür.') }}</p>
                </div>
                <ul class="divide-y divide-slate-100">
                    @foreach ($gone as $choice)
                        <li class="flex items-center justify-between gap-4 px-6 py-3">
                            <code class="min-w-0 truncate font-mono text-xs text-slate-600">{{ $choice->hotel_id }}</code>
                            <form action="{{ route('hotels.hide', ['city' => $city, 'otel' => $choice->hotel_id]) }}" method="POST" data-hotel-show data-no-ajax>
                                @csrf @method('PATCH')
                                <button type="submit" class="rounded-lg bg-white px-3 py-1.5 text-sm font-semibold text-slate-700 ring-1 ring-slate-200 transition hover:bg-slate-50">{{ __('Göster') }}</button>
                            </form>
                        </li>
                    @endforeach
                </ul>
            </x-admin.card>
        @endif
    </div>
@endsection
