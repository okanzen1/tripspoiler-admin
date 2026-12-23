@extends('layouts.admin')

@section('title', __('Tatil Takvimi'))

@php
    $fmt = fn ($n) => number_format((int) $n, 0, ',', '.');
    $lastAt = $last ? \Illuminate\Support\Carbon::createFromTimestamp($last['at'], config('app.timezone')) : null;
    $flag = fn ($code) => implode('', array_map(fn ($c) => mb_chr(0x1F1E6 + ord($c) - 65), str_split($code)));
    $day = fn ($date) => \Illuminate\Support\Carbon::parse($date)->locale('tr')->translatedFormat('j F l');
@endphp

@section('header')
    <x-admin.page-header :title="__('Tatil Takvimi')" :breadcrumb="['Yönetim' => route('management.index')]"
        :description="__('Sitedeki Tatil Takvimi sayfalarının (tripspoiler.com/en/holidays) bilgisi: ülkelerin resmi tatilleri ve uzun hafta sonları. Ücretsiz Nager.Date servisinden haftada bir kendiliğinden güncellenir, tatil adları sitenin dillerine çevrilir. Elle yazılacak bir şey yok.')">
        <x-slot:icon><rect x="3" y="4.5" width="18" height="16" rx="2.5" /><path d="M3 9.5h18M8 3v3M16 3v3" /><path d="m12 12.2.9 1.9 2.1.3-1.5 1.4.4 2-1.9-1-1.9 1 .4-2-1.5-1.4 2.1-.3z" /></x-slot:icon>
    </x-admin.page-header>
@endsection

@section('content')
    <div data-live="holidays-page" data-running="{{ $running ? '1' : '0' }}">
        <div class="relative isolate overflow-hidden rounded-3xl bg-gradient-to-br from-sky-600 via-sky-500 to-indigo-500 p-6 text-white shadow-[0_24px_50px_-30px_rgba(14,116,144,0.9)] sm:p-8">
            <div class="pointer-events-none absolute -right-16 -top-20 -z-10 size-72 rounded-full bg-white/10 blur-2xl" aria-hidden="true"></div>
            <div class="flex flex-wrap items-start justify-between gap-6">
                <div>
                    <p class="text-xs font-bold uppercase tracking-[0.18em] text-white/70">{{ __('Tatil sayfası olan ülke') }} · {{ $year }}</p>
                    <p class="mt-2 text-4xl font-extrabold tracking-tight tabular-nums">{{ $fmt($countries->count()) }}</p>
                    <p class="mt-1 text-sm text-white/85">
                        @if ($running)
                            {{ __('Şu an güncelleniyor… (birkaç dakika sürer, sayfa kendiliğinden yenilenir)') }}
                        @elseif ($lastAt)
                            {{ __('Son güncelleme: :date', ['date' => $lastAt->format('d.m.Y H:i')]) }}
                        @else
                            {{ __('Tatil bilgisi henüz çekilmedi; birkaç dakika içinde kendiliğinden başlar (ya da "Şimdi güncelle"ye bas).') }}
                        @endif
                    </p>
                </div>
                <div class="flex flex-wrap gap-2">
                    @foreach ($years as $y)
                        <a href="{{ route('holidays.index', ['year' => $y, 'country' => $selected['code'] ?? null]) }}" @class(['rounded-xl px-4 py-3 text-sm font-bold transition', 'bg-white text-sky-700 shadow-lg' => $y === $year, 'bg-white/15 text-white ring-1 ring-white/30 hover:bg-white/25' => $y !== $year])>{{ $y }}</a>
                    @endforeach
                    <form method="POST" action="{{ route('holidays.sync') }}">
                        @csrf
                        <button type="submit" @disabled($running) class="inline-flex items-center gap-2 rounded-xl bg-white/15 px-4 py-3 text-sm font-semibold text-white ring-1 ring-white/30 transition hover:bg-white/25 disabled:opacity-50">{{ $running ? __('Güncelleniyor…') : __('Şimdi güncelle') }}</button>
                    </form>
                </div>
            </div>
            <dl class="mt-6 grid grid-cols-2 gap-3 sm:grid-cols-4">
                @foreach ([
                    [__('Tatil (:year)', ['year' => $year]), $fmt($holidayCount)],
                    [__('Çevrilen tatil adı'), $fmt($names - $untranslated) . ' / ' . $fmt($names)],
                    [__('Otomatik güncelleme'), __('Haftada bir')],
                    [__('Kaynak'), 'Nager.Date'],
                ] as [$label, $value])
                    <div class="rounded-2xl bg-white/12 px-4 py-3 ring-1 ring-white/20">
                        <dt class="text-xs font-semibold text-white/75">{{ $label }}</dt>
                        <dd class="mt-0.5 text-lg font-extrabold">{{ $value }}</dd>
                    </div>
                @endforeach
            </dl>
        </div>

        @if ($last && $last['error'])
            <div class="mt-6 rounded-2xl bg-red-50 px-5 py-4 text-sm text-red-800 ring-1 ring-red-200">
                <p class="font-semibold">{{ __('Son güncellemede hata: :date', ['date' => $lastAt->format('d.m.Y H:i')]) }}</p>
                <p class="mt-1">{{ $last['error'] }}</p>
            </div>
        @endif

        <div class="mt-6 grid gap-6 lg:grid-cols-12">
            {{-- ÜLKELER --}}
            <x-admin.card class="overflow-hidden lg:col-span-5">
                <div class="border-b border-slate-100 px-6 py-4">
                    <h2 class="text-sm font-semibold text-slate-900">{{ __('Ülkeler') }}</h2>
                    <p class="text-xs text-slate-500">{{ __('Tıklayınca tatilleri sağda görünür. Sarı sayı: tarihi henüz kesinleşmemiş (tahmini) bayram.') }}</p>
                </div>
                <ul class="max-h-[70vh] divide-y divide-slate-100 overflow-y-auto">
                    @forelse ($countries as $row)
                        <li>
                            <a href="{{ route('holidays.index', ['year' => $year, 'country' => $row->country_code]) }}" @class(['flex items-center gap-3 px-6 py-2.5 text-sm transition hover:bg-slate-50', 'bg-sky-50 font-semibold' => ($selected['code'] ?? null) === $row->country_code])>
                                <span class="text-lg leading-none">{{ $flag($row->country_code) }}</span>
                                <span class="min-w-0 flex-1 truncate text-slate-800">{{ $row->name }}</span>
                                @if ($row->tentative)<span class="rounded-full bg-amber-100 px-2 py-0.5 text-xs font-semibold text-amber-800" title="{{ __('Tahmini tarih') }}">{{ $row->tentative }}</span>@endif
                                <span class="shrink-0 text-xs tabular-nums text-slate-400">{{ __(':count tatil', ['count' => $row->total]) }}</span>
                            </a>
                        </li>
                    @empty
                        <li class="px-6 py-8 text-center text-sm text-slate-500">{{ __('Henüz bilgi yok.') }}</li>
                    @endforelse
                </ul>
            </x-admin.card>

            {{-- SEÇİLEN ÜLKE --}}
            <x-admin.card class="overflow-hidden lg:col-span-7">
                @if ($selected)
                    <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 px-6 py-4">
                        <h2 class="text-sm font-semibold text-slate-900">{{ $flag($selected['code']) }} {{ $selected['name'] }} · {{ $year }}</h2>
                        @php $slug = \Illuminate\Support\Facades\DB::table('countries')->where('code', $selected['code'])->value('slug'); @endphp
                        @if ($slug)
                            <a href="{{ $siteUrl }}/en/holidays/{{ $slug }}/{{ $year }}" target="_blank" rel="noopener" class="text-xs font-semibold text-sky-700 hover:underline">{{ __('Sitede aç') }} ↗</a>
                        @endif
                    </div>
                    <ul class="divide-y divide-slate-100">
                        @foreach ($selected['holidays'] as $h)
                            <li class="flex flex-wrap items-baseline gap-x-3 gap-y-1 px-6 py-2.5 text-sm">
                                <span class="w-40 shrink-0 text-slate-500">{{ $day($h->date) }}</span>
                                <span class="min-w-0 flex-1">
                                    <span class="font-semibold text-slate-800">{{ $selected['translations'][$h->name]['tr'] ?? $h->name }}</span>
                                    <span class="text-xs text-slate-400">· {{ $h->local_name }}</span>
                                    @if ($h->tentative)<span class="ml-1 rounded-full bg-amber-100 px-2 py-0.5 text-xs font-semibold text-amber-800">{{ __('tahmini') }}</span>@endif
                                    @unless ($h->global)<span class="ml-1 rounded-full bg-slate-100 px-2 py-0.5 text-xs font-semibold text-slate-600">{{ __('bazı bölgelerde') }}</span>@endunless
                                </span>
                            </li>
                        @endforeach
                    </ul>
                    @if ($selected['weekends']->isNotEmpty())
                        <div class="border-t border-slate-100 bg-slate-50 px-6 py-4">
                            <p class="text-xs font-bold uppercase tracking-[0.14em] text-slate-500">{{ __('Uzun hafta sonları') }}</p>
                            <ul class="mt-2 space-y-1 text-sm text-slate-700">
                                @foreach ($selected['weekends'] as $w)
                                    <li>{{ \Illuminate\Support\Carbon::parse($w->start_date)->locale('tr')->translatedFormat('j F') }} – {{ \Illuminate\Support\Carbon::parse($w->end_date)->locale('tr')->translatedFormat('j F') }} · {{ __(':count gün', ['count' => $w->day_count]) }}
                                        @if ($w->bridge_days)<span class="text-xs text-slate-500">({{ __('köprü: :days', ['days' => collect(json_decode($w->bridge_days, true))->map(fn ($d) => \Illuminate\Support\Carbon::parse($d)->locale('tr')->translatedFormat('j F'))->implode(', ')]) }})</span>@endif
                                    </li>
                                @endforeach
                            </ul>
                        </div>
                    @endif
                @else
                    <div class="px-6 py-16 text-center text-sm text-slate-500">{{ __('Soldan bir ülke seç.') }}</div>
                @endif
            </x-admin.card>
        </div>
    </div>

    <script>
        // Güncelleme sürerken sayılar sayfa yenilenmeden değişsin
        setInterval(() => {
            if (document.querySelector('[data-live="holidays-page"]')?.dataset.running === '1') window.liveRefresh?.();
        }, 15000);
    </script>
@endsection
