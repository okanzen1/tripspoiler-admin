@extends('layouts.admin')

@php
    use App\Services\ContentStats;
    $fmt = fn ($n) => number_format((int) $n, 0, ',', '.');
    $pct = fn ($n) => $n === null ? '—' : '%' . number_format($n, 1, ',', '.');
    $typeInfo = ContentStats::TYPES[$type];
    $period = array_filter(['range' => $filters['custom'] ? null : ($filters['range'] !== 30 ? $filters['range'] : null),
        'from' => $filters['custom'] ? $filters['from'] : null, 'to' => $filters['custom'] ? $filters['to'] : null, 'device' => $filters['device']]);
    $sitePath = "/en/{$typeInfo['segment']}/{$meta['slug']}";
    $siteUrl = rtrim(config('site.url'), '/') . $sitePath;
    $metrics = [
        'views' => ['label' => 'Görüntüleme', 'format' => $fmt, 'tone' => 'from-violet-50 aria-selected:border-violet-500 aria-selected:ring-violet-500', 'tile' => 'bg-violet-500', 'icon' => '<path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12Z" /><circle cx="12" cy="12" r="3" />'],
        'visitors' => ['label' => 'Okuyan kişi', 'format' => $fmt, 'tone' => 'from-sky-50 aria-selected:border-sky-500 aria-selected:ring-sky-500', 'tile' => 'bg-sky-500', 'icon' => '<circle cx="9" cy="8" r="3.5" /><path d="M2.5 20c.8-3.4 3.4-5.5 6.5-5.5s5.7 2.1 6.5 5.5M16 4.6a3.5 3.5 0 0 1 0 6.8M18 14.8c1.9.8 3.1 2.6 3.5 5.2" />'],
        'clicks' => ['label' => 'Partner tıklama', 'format' => $fmt, 'tone' => 'from-amber-50 aria-selected:border-amber-500 aria-selected:ring-amber-500', 'tile' => 'bg-gradient-to-br from-amber-400 to-orange-500', 'icon' => '<path d="m9 9 5 12 1.8-5.2L21 14Z" /><path d="M7.2 2.2 8 5.1M5.1 8l-2.9-.8M14 4.1 12 6M6 12l-1.9 2" />'],
        'ctr' => ['label' => 'Tıklama oranı', 'format' => fn ($n) => $pct($n), 'tone' => 'from-emerald-50 aria-selected:border-emerald-500 aria-selected:ring-emerald-500', 'tile' => 'bg-emerald-500', 'icon' => '<path d="M19 5 5 19" /><circle cx="6.5" cy="6.5" r="2.5" /><circle cx="17.5" cy="17.5" r="2.5" />'],
    ];
@endphp

@section('title', $meta['title'] . ' · ' . __('İçerik performansı'))

@section('header')
    <x-admin.page-header :title="$meta['title']" :breadcrumb="['İçerik performansı' => route('content-stats.index', $period)]"
        description="{{ __($typeInfo['label']) }}{{ $meta['city'] ? ' · ' . $meta['city'] : '' }} · {{ $filters['start']->locale(app()->getLocale())->translatedFormat('d F') }} – {{ $filters['end']->locale(app()->getLocale())->translatedFormat('d F Y') }} · {{ __('önceki dönemle karşılaştırmalı') }}">
        <x-slot:icon><path d="M4 5h16M4 10h10M4 15h16M4 20h7" /><path d="m17 17 2 2 3-4" /></x-slot:icon>
        <div class="flex flex-wrap items-center gap-2">
            <a href="{{ $siteUrl }}" target="_blank" rel="noopener" class="inline-flex h-10 items-center gap-1.5 rounded-xl bg-white px-3 text-xs font-semibold text-slate-600 ring-1 ring-slate-200 transition hover:bg-slate-50 hover:text-slate-900">
                <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M14 4h6v6M20 4l-9 9M18 14v5a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1V7a1 1 0 0 1 1-1h5" /></svg>
                {{ __('Sitede aç') }}
            </a>
            @if (Route::has($typeInfo['edit']) && ($type !== 'city' || auth()->user()->can('admin')))
                <a href="{{ route($typeInfo['edit'], $id) }}" class="inline-flex h-10 items-center gap-1.5 rounded-xl bg-white px-3 text-xs font-semibold text-slate-600 ring-1 ring-slate-200 transition hover:bg-slate-50 hover:text-slate-900">
                    <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 20h9" /><path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4Z" /></svg>
                    {{ __('Düzenle') }}
                </a>
            @endif
            <a href="{{ route('analytics.heatmap', ['page' => $sitePath]) }}" class="inline-flex h-10 items-center gap-1.5 rounded-xl bg-gradient-to-r from-orange-500 to-rose-500 px-3.5 text-xs font-semibold text-white shadow-sm transition hover:from-orange-600 hover:to-rose-600">
                <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 2c1 3 4 5 4 9a4 4 0 0 1-8 0c0-1.5.5-2.5 1.5-3.5C9 10 10 11 11 11c0-3-1-6 1-9Z" /><path d="M6 15a6 6 0 0 0 12 0" /></svg>
                {{ __('Sıcaklık haritası') }}
            </a>
        </div>
    </x-admin.page-header>
@endsection

@section('content')
    @include('admin.content-stats._filters', ['action' => route('content-stats.show', [$type, $id])])

    {{-- KARTLAR --}}
    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3 2xl:grid-cols-6" role="tablist" aria-label="{{ __('Metrik') }}">
        @foreach ($metrics as $key => $metric)
            <button type="button" role="tab" data-metric="{{ $key }}" aria-selected="{{ $key === 'views' ? 'true' : 'false' }}"
                class="rounded-2xl border border-slate-300/60 bg-gradient-to-br to-white p-5 text-left shadow-[0_1px_3px_rgba(15,23,42,0.06)] transition hover:-translate-y-0.5 hover:border-slate-300 hover:shadow-md aria-selected:ring-1 {{ $metric['tone'] }}">
                <div class="flex items-center justify-between gap-2">
                    <p class="text-sm font-medium text-slate-600">{{ __($metric['label']) }}</p>
                    <span class="grid size-9 place-items-center rounded-xl text-white shadow-sm {{ $metric['tile'] }}">
                        <svg class="size-[18px]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">{!! $metric['icon'] !!}</svg>
                    </span>
                </div>
                <p class="mt-2 text-3xl font-semibold tracking-tight tabular-nums text-slate-900">{{ $metric['format']($kpis[$key]['value']) }}</p>
                <div class="mt-3 flex flex-wrap items-center gap-2">
                    <x-admin.delta :change="$kpis[$key]['change']" />
                    @if ($kpis[$key]['change'] !== null)
                        <span class="text-xs text-slate-400">{{ __('önceki') }}: {{ $metric['format']($kpis[$key]['previous']) }}</span>
                    @endif
                </div>
            </button>
        @endforeach
        @foreach (['duration' => ['Ort. okuma süresi', fn ($v) => ContentStats::duration($v), 'bg-indigo-500', '<circle cx="12" cy="13" r="8" /><path d="M12 9v4l2.5 2.5M9 2h6" />'],
                   'scroll' => ['Ort. kaydırma', fn ($v) => $v === null ? '—' : '%' . $v, 'bg-fuchsia-500', '<path d="M12 3v18M6 15l6 6 6-6" />']] as $key => [$label, $format, $tile, $icon])
            <div class="rounded-2xl border border-slate-300/60 bg-white p-5 shadow-[0_1px_3px_rgba(15,23,42,0.06)]">
                <div class="flex items-center justify-between gap-2">
                    <p class="text-sm font-medium text-slate-600">{{ __($label) }}</p>
                    <span class="grid size-9 place-items-center rounded-xl text-white shadow-sm {{ $tile }}">
                        <svg class="size-[18px]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">{!! $icon !!}</svg>
                    </span>
                </div>
                <p class="mt-2 text-3xl font-semibold tracking-tight tabular-nums text-slate-900">{{ $format($kpis[$key]['value']) }}</p>
                <div class="mt-3 flex flex-wrap items-center gap-2">
                    <x-admin.delta :change="$kpis[$key]['change']" />
                    @if ($kpis[$key]['change'] !== null)
                        <span class="text-xs text-slate-400">{{ __('önceki') }}: {{ $format($kpis[$key]['previous']) }}</span>
                    @endif
                </div>
            </div>
        @endforeach
    </div>

    {{-- GRAFİK + OKUMA DERİNLİĞİ --}}
    <div class="mt-5 grid gap-5 xl:grid-cols-3">
        <x-admin.card class="bg-gradient-to-br from-white via-white to-violet-50/60 p-6 xl:col-span-2">
            <div class="flex items-center gap-3">
                <span class="grid size-10 place-items-center rounded-xl bg-gradient-to-br from-violet-500 to-fuchsia-500 text-white shadow-sm">
                    <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 17l6-6 4 4 8-8" /><path d="M15 7h6v6" /></svg>
                </span>
                <div>
                    <h2 class="text-sm font-semibold text-slate-900" data-chart-title>{{ __('Görüntüleme') }}</h2>
                    <p class="text-xs text-slate-500">{{ __('Günlük') }} · {{ __('Üstteki kartlara tıklayarak değiştir') }}</p>
                </div>
            </div>
            <div class="relative mt-4 h-72">
                <canvas id="analytics-chart" role="img" aria-label="{{ __('Günlük grafik') }}"></canvas>
            </div>
            <script type="application/json" id="analytics-data">@json(['daily' => $daily, 'labels' => collect($metrics)->map(fn ($m) => __($m['label'])), 'metric' => 'views'])</script>
        </x-admin.card>

        <x-admin.card class="p-6">
            <h2 class="flex items-center gap-2.5 text-sm font-semibold text-slate-900">
                <span class="grid size-8 place-items-center rounded-lg bg-fuchsia-50 text-fuchsia-600">
                    <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3v18M6 15l6 6 6-6" /></svg>
                </span>
                {{ __('Ne kadar okundu?') }}
            </h2>
            <p class="mt-1 text-xs text-slate-500">{{ __('Okuyanlar sayfanın ne kadarına kadar indi') }}</p>
            @if ($depth->sum('total') === 0)
                <p class="mt-6 text-sm text-slate-400">{{ __('Bu dönemde kaydırma ölçümü yok.') }}</p>
            @else
                <ul class="mt-5 space-y-3.5">
                    @foreach ($depth as $d)
                        <li>
                            <div class="flex items-baseline justify-between gap-3 text-sm">
                                <span class="text-slate-700">{{ $d->label }}</span>
                                <span class="tabular-nums text-slate-500"><span class="font-semibold text-slate-900">{{ $fmt($d->total) }}</span> · %{{ number_format($d->percent, 1, ',', '.') }}</span>
                            </div>
                            <div class="mt-1.5 h-2 rounded-full bg-slate-100"><div class="h-2 rounded-full bg-gradient-to-r from-fuchsia-400 to-violet-500" style="width: {{ max($d->percent, 1) }}%"></div></div>
                        </li>
                    @endforeach
                </ul>
            @endif
        </x-admin.card>
    </div>

    {{-- TIKLAMALAR --}}
    <x-admin.card class="mt-5 overflow-hidden">
        <div class="flex items-center gap-3 border-b border-amber-100 bg-gradient-to-r from-amber-50/80 via-white to-orange-50/60 px-6 pb-4 pt-6">
            <span class="grid size-10 place-items-center rounded-xl bg-gradient-to-br from-amber-400 to-orange-500 text-white shadow-sm">
                <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m9 9 5 12 1.8-5.2L21 14Z" /><path d="M7.2 2.2 8 5.1M5.1 8l-2.9-.8M14 4.1 12 6M6 12l-1.9 2" /></svg>
            </span>
            <div>
                <h2 class="text-sm font-semibold text-slate-900">{{ $type === 'activity' ? __('Tıklamalar hangi sayfadan geldi?') : __('Bu sayfadan hangi ürünlere tıklandı?') }}</h2>
                <p class="text-xs text-slate-500">{{ $type === 'activity' ? __('Bu ürünün partner linkine tıklanan sayfalar') : __('Okuyanların partnere gittiği ürünler') }}</p>
            </div>
        </div>
        @if ($clickRows->isEmpty())
            <p class="px-6 py-10 text-center text-sm text-slate-400">{{ __('Bu dönemde tıklama yok.') }}</p>
        @else
            @php($topClicks = max(1, $clickRows->max('total')))
            <ul class="divide-y divide-slate-100">
                @foreach ($clickRows as $c)
                    <li class="flex items-center gap-3 px-6 py-3">
                        @if ($c->type)
                            <span class="shrink-0 rounded-md px-1.5 py-0.5 text-[11px] font-semibold {{ ContentStats::TONES[$c->type] }}">{{ __(ContentStats::TYPES[$c->type]['label']) }}</span>
                        @endif
                        <span class="min-w-0 flex-1">
                            @if ($c->type && $c->id)
                                <a href="{{ route('content-stats.show', [$c->type, $c->id] + $period) }}" class="block truncate text-sm font-medium text-slate-800 hover:text-violet-700">{{ $c->title }}</a>
                            @else
                                <span class="block truncate text-sm font-medium text-slate-700">{{ $c->title }}</span>
                            @endif
                            @if ($c->path && $c->path !== $c->title)
                                <span class="block truncate text-xs text-slate-400">{{ $c->path }}</span>
                            @endif
                        </span>
                        <span class="hidden h-1.5 w-28 rounded-full bg-slate-100 sm:block"><span class="block h-1.5 rounded-full bg-gradient-to-r from-amber-300 to-orange-500" style="width: {{ max(3, round($c->total / $topClicks * 100)) }}%"></span></span>
                        <span class="w-12 shrink-0 text-right font-bold tabular-nums text-amber-800">{{ $fmt($c->total) }}</span>
                    </li>
                @endforeach
            </ul>
        @endif
    </x-admin.card>

    {{-- DAĞILIMLAR --}}
    <div class="mt-5 grid gap-5 md:grid-cols-2 xl:grid-cols-3">
        <x-admin.share-bars :title="__('Diller')" :items="$languages" unit="kişi" color="violet" icon='<path d="m5 8 6 6M4 14l6-6 2-3M2 5h12M22 22l-5-10-5 10M14 18h6" />' />
        <x-admin.share-bars :title="__('Nereden geldiler')" :items="$sources" unit="görüntüleme" color="rose" icon='<path d="M4 12h10M10 6l6 6-6 6M20 4v16" />' />
        <x-admin.share-bars :title="__('Ülkeler')" :items="$countries" unit="kişi" color="sky" icon='<circle cx="12" cy="12" r="9" /><path d="M3 12h18M12 3a14 14 0 0 1 0 18M12 3a14 14 0 0 0 0 18" />' />
        <x-admin.share-bars :title="__('Cihazlar')" :items="$devices" unit="kişi" color="emerald" icon='<rect x="2.5" y="4.5" width="19" height="12" rx="2" /><path d="M8 20h8M12 16.5V20" />' />
        <x-admin.share-bars :title="__('Partnerler')" :items="$partners" unit="tıklama" color="amber" icon='<path d="M10 13a5 5 0 0 0 7.5.5l3-3a5 5 0 0 0-7-7l-1.7 1.7" /><path d="M14 11a5 5 0 0 0-7.5-.5l-3 3a5 5 0 0 0 7 7l1.7-1.7" />' />
    </div>
@endsection
