@extends('layouts.admin')

@section('title', $city->name . ' · ' . __('Oteller'))

@section('header')
    <x-admin.page-header :title="__('Oteller')" :description="__('Şehir seç; o şehrin otel sayfasında ne varsa burada.')">
        <x-slot:icon><path d="M3 19V6M3 16h18v3M21 16v-3a3 3 0 0 0-3-3h-7v6" /><circle cx="7" cy="11.5" r="2" /></x-slot:icon>
        @can('admin')
            <a href="{{ route('partners.index', ['tur' => 'hotel']) }}" class="inline-flex items-center gap-2 rounded-xl bg-brand-900 px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-brand-800">{{ __('Otel partnerleri') }}</a>
        @endcan
    </x-admin.page-header>
@endsection

@section('content')
    @php
        $here = $missing[$city->id] ?? 0; // bu şehirde resmi eksik kart
        $total = array_sum($missing);
        $warn = '<path d="M12 9v4M12 17h.01M10.3 3.9 1.8 18a2 2 0 0 0 1.7 3h17a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0Z" />';
        $check = '<path d="m5 12.5 4.5 4.5L19 7.5" />';
    @endphp
    <div data-live="hotel-missing">
        <x-admin.badge-note :count="$total" :text="__('Menüdeki kırmızı sayı: :n otel kartının resmi yok (:c şehirde). Her şehirde dört kartın da resmi olmalı.', ['n' => number_format($total, 0, ',', '.'), 'c' => count($missing)])"
            :href="$nextCity ? route('hotels.index', ['sehir' => $nextCity->id]) : null" :link="$nextCity ? __('Sıradaki eksik şehir: :city', ['city' => $nextCity->name]) : null" />
    </div>
    <div class="space-y-6">
        @include('admin.hotels._toggle')

        {{-- ŞEHİR SEÇ + şehrin özeti --}}
        <x-admin.card class="p-6">
            <div class="flex flex-col gap-5 lg:flex-row lg:items-end lg:justify-between">
                <form method="GET" action="{{ route('hotels.index') }}" class="w-full lg:max-w-md" data-live="hotel-city">
                    <label for="sehir" class="block text-sm font-semibold text-slate-900">{{ __('Şehir seç') }}</label>
                    <select id="sehir" name="sehir" onchange="this.form.submit()" class="mt-1.5 block w-full rounded-xl border border-slate-200 bg-white px-3.5 py-3 text-base font-semibold text-slate-900 outline-none transition focus:border-brand-900 focus:ring-4 focus:ring-brand-900/10">
                        @foreach ($cities as $row)
                            <option value="{{ $row->id }}" @selected($row->id === $city->id)>{{ $row->name }} {{ $row->country?->flag }}{{ ($missing[$row->id] ?? 0) ? ' · ⚠ ' . __(':n resim eksik', ['n' => $missing[$row->id]]) : ($cards ? ' · ✓' : '') }}</option>
                        @endforeach
                    </select>
                </form>
                <div class="flex flex-wrap items-center gap-2">
                    @foreach ($firms as $firm)
                        <a href="{{ \App\Support\HotelFirms::link($firm, $city) }}" target="_blank" rel="noopener noreferrer" class="inline-flex items-center rounded-xl px-4 py-2.5 text-sm font-semibold text-slate-700 ring-1 ring-slate-200 transition hover:bg-slate-50">{{ __(':firm bağlantısını dene', ['firm' => $firm['name']]) }} ↗</a>
                    @endforeach
                    @if ($active)
                        <a href="{{ \App\Support\HotelFirms::siteUrl($city) }}" target="_blank" rel="noopener" class="inline-flex items-center rounded-xl bg-blue-50 px-4 py-2.5 text-sm font-semibold text-blue-700 ring-1 ring-blue-100 transition hover:bg-blue-100">{{ __('Sitede gör') }} ↗</a>
                    @endif
                </div>
            </div>

            <dl class="mt-5 grid gap-3 sm:grid-cols-3" data-live="hotel-summary">
                @php
                    $stayReady = $staySection?->active && $staySection->isWritten();
                    $box = 'flex items-center gap-3 rounded-2xl px-4 py-3 ring-1';
                    $good = 'bg-emerald-50 ring-emerald-200 text-emerald-800';
                    $bad = 'bg-rose-50 ring-rose-200 text-rose-800';
                @endphp
                @if ($cards)
                    <div class="{{ $box }} {{ $here ? $bad : $good }}">
                        <svg class="size-6 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">{!! $here ? $warn : $check !!}</svg>
                        <div><dt class="text-xs font-medium opacity-80">{{ __('Kart resimleri') }}</dt><dd class="text-sm font-bold">{{ count($cards) - $here }}/{{ count($cards) }} · {{ $here ? __(':n resim eksik', ['n' => $here]) : __('Tamam') }}</dd></div>
                    </div>
                @endif
                <div class="{{ $box }} {{ $stayReady ? $good : $bad }}">
                    <svg class="size-6 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">{!! $stayReady ? $check : $warn !!}</svg>
                    <div class="min-w-0 flex-1"><dt class="text-xs font-medium opacity-80">{{ __('"Nerede kalınır" yazısı') }}</dt><dd class="text-sm font-bold">{{ $stayReady ? __('Var') : __('Eksik') }}</dd></div>
                    <a href="{{ $staySection ? route('city-guides.sections.edit', [$city, $staySection]) : route('city-guides.show', $city) }}" class="shrink-0 text-sm font-semibold underline-offset-2 hover:underline">{{ $stayReady ? __('Düzenle') : __('Yaz') }} →</a>
                </div>
                <div class="{{ $box }} bg-slate-50 text-slate-800 ring-slate-200">
                    <svg class="size-6 shrink-0 text-slate-500" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m4 4 7 17 2.5-7.5L21 11Z" /></svg>
                    <div><dt class="text-xs font-medium text-slate-500">{{ __('Otel tıklaması (30 gün)') }}</dt><dd class="text-sm font-bold tabular-nums">{{ $clicks }}</dd></div>
                </div>
            </dl>
        </x-admin.card>

        {{-- Şehrin sitedeki dört kartı (Booking.com, Expedia…): arka plan resmi. Otel listesi gelse de gelmese de durur --}}
        @if ($cards)
            <x-admin.card class="p-6">
                <p class="font-semibold text-slate-900">{{ __('Kart resimleri') }}</p>
                <p class="mt-0.5 text-sm text-slate-500">{{ __('Sitede bu şehrin "Otelleri gör" kartlarının arkasında görünür. Dördü de olmalı.') }}</p>
                @if ($canMakeImages)
                    <div class="mt-4 grid gap-3 [grid-template-columns:repeat(auto-fit,minmax(18rem,1fr))]">
                        <div data-ai-all="tile" data-ai-scope="{{ __(':city için resmi eksik kartlar, sırayla tek tek', ['city' => $city->name]) }}"></div>
                    </div>
                @endif
                <ul class="mt-5 grid gap-5 sm:grid-cols-2 2xl:grid-cols-4">
                    @foreach ($cards as $code => $name)
                        @php
                            $id = \App\Models\HotelChoice::CARD_PREFIX . $code;
                            $choice = $choices->get($id);
                            $own = $choice?->imageUrl('sm');
                            $blank = "data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 4 3'%3E%3Cpath fill='%231f2a4d' d='M0 0h4v3H0z'/%3E%3C/svg%3E";
                        @endphp
                        <li class="overflow-hidden rounded-2xl bg-white ring-1 ring-slate-200">
                            <div class="relative aspect-[4/3] bg-slate-900">
                                <img data-image-thumb data-live-src="{{ $blank }}" src="{{ $own ?: $blank }}" alt="" loading="lazy" @if ($own) data-zoom @endif class="absolute inset-0 size-full object-cover">
                                <span class="absolute left-3 top-3 rounded-lg bg-white px-2.5 py-1.5 text-sm font-bold text-slate-900 shadow">{{ $name }}</span>
                                <span data-live="hotel-card-{{ $code }}" class="absolute right-3 top-3">
                                    @if ($own)
                                        <span class="inline-flex items-center gap-1 rounded-lg bg-emerald-600 px-2 py-1.5 text-xs font-bold text-white shadow"><svg class="size-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">{!! $check !!}</svg>{{ __('Tamam') }}</span>
                                    @else
                                        <span class="inline-flex items-center gap-1 rounded-lg bg-rose-600 px-2 py-1.5 text-xs font-bold text-white shadow"><svg class="size-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">{!! $warn !!}</svg>{{ __('Resim eksik') }}</span>
                                    @endif
                                </span>
                            </div>
                            @if ($canMakeImages && $choice)
                                <div class="p-4" data-hotel-photo-holder data-card data-url="{{ route('hotels.photo', ['city' => $city, 'otel' => $id]) }}">@include('admin.hotels._photo', ['choice' => $choice->setRelation('city', $city)])</div>
                            @endif
                        </li>
                    @endforeach
                </ul>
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
                        <p class="text-sm font-semibold text-slate-900">{{ __('Stay22\'den otel listesi gelmedi') }}</p>
                        <p class="mt-1 text-sm text-slate-500">{{ __('Stay22 izin verince oteller burada kendiliğinden çıkar. Yukarıdaki kartlar bu arada sitede çalışır.') }}</p>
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
    {{-- adres hep seçili şehri göstersin: arka plan yenilemesi (live-refresh.js) başka sekmede seçilen şehri getirmesin --}}
    <script>if (!new URLSearchParams(location.search).has('sehir') && location.pathname === @js(route('hotels.index', absolute: false))) history.replaceState(history.state, '', '?sehir={{ $city->id }}');</script>
@endsection
