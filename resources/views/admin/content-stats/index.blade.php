@extends('layouts.admin')

@section('title', __('İçerik performansı'))

@php
    use App\Services\ContentStats;
    $fmt = fn ($n) => number_format((int) $n, 0, ',', '.');
    $pct = fn ($n) => $n === null ? '—' : '%' . number_format($n, 1, ',', '.');
    // dönem + cihaz: ayrıntı sayfasına ve sıralama bağlantılarına taşınır
    $period = array_filter(['range' => $filters['custom'] ? null : ($filters['range'] !== 30 ? $filters['range'] : null),
        'from' => $filters['custom'] ? $filters['from'] : null, 'to' => $filters['custom'] ? $filters['to'] : null, 'device' => $filters['device']]);
    $listQuery = array_filter($period + ['type' => $filters['type'], 'q' => $filters['q']]);
    // sitedeki adres (İngilizce): "sitede görüntüle" düğmesi
    $sitePath = fn ($r) => 'en/' . ContentStats::TYPES[$r->type]['segment'] . '/' . $r->slug;
    $detail = fn ($r) => $r->id ? route('content-stats.show', [$r->type, $r->id] + $period) : null;
    $metrics = [
        'views' => ['label' => 'Görüntüleme', 'hint' => 'İçerik sayfası açılışı', 'format' => $fmt,
            'tone' => 'from-violet-50 aria-selected:border-violet-500 aria-selected:ring-violet-500', 'tile' => 'bg-violet-500', 'icon' => '<path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12Z" /><circle cx="12" cy="12" r="3" />'],
        'visitors' => ['label' => 'Okuyan kişi', 'hint' => 'Tekil ziyaretçi', 'format' => $fmt,
            'tone' => 'from-sky-50 aria-selected:border-sky-500 aria-selected:ring-sky-500', 'tile' => 'bg-sky-500', 'icon' => '<circle cx="9" cy="8" r="3.5" /><path d="M2.5 20c.8-3.4 3.4-5.5 6.5-5.5s5.7 2.1 6.5 5.5M16 4.6a3.5 3.5 0 0 1 0 6.8M18 14.8c1.9.8 3.1 2.6 3.5 5.2" />'],
        'clicks' => ['label' => 'Partner tıklama', 'hint' => 'İçerikten partnere', 'format' => $fmt,
            'tone' => 'from-amber-50 aria-selected:border-amber-500 aria-selected:ring-amber-500', 'tile' => 'bg-gradient-to-br from-amber-400 to-orange-500', 'icon' => '<path d="m9 9 5 12 1.8-5.2L21 14Z" /><path d="M7.2 2.2 8 5.1M5.1 8l-2.9-.8M14 4.1 12 6M6 12l-1.9 2" />'],
        'ctr' => ['label' => 'Tıklama oranı', 'hint' => 'Okuyanların tıklayan payı', 'format' => fn ($n) => $pct($n),
            'tone' => 'from-emerald-50 aria-selected:border-emerald-500 aria-selected:ring-emerald-500', 'tile' => 'bg-emerald-500', 'icon' => '<path d="M19 5 5 19" /><circle cx="6.5" cy="6.5" r="2.5" /><circle cx="17.5" cy="17.5" r="2.5" />'],
    ];
    $sortLink = fn ($key) => route('content-stats.index', $listQuery + ($key !== 'views' ? ['sort' => $key] : []));
@endphp

@section('header')
    <x-admin.page-header :title="__('İçerik performansı')"
        description="{{ $filters['start']->locale(app()->getLocale())->translatedFormat('d F') }} – {{ $filters['end']->locale(app()->getLocale())->translatedFormat('d F Y') }} · {{ __('Hangi blog, aktivite, yer ve şehir okunuyor, ne kadar kalınıyor, partnere ne kadar tıklanıyor') }}">
        <x-slot:icon><path d="M4 5h16M4 10h10M4 15h16M4 20h7" /><path d="m17 17 2 2 3-4" /></x-slot:icon>
        <div class="flex flex-wrap items-center gap-2">
            <a href="{{ route('analytics.index') }}" class="inline-flex h-10 items-center gap-1.5 rounded-xl bg-white px-3 text-xs font-semibold text-slate-600 ring-1 ring-slate-200 transition hover:bg-slate-50 hover:text-slate-900">
                <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 20V10M10 20V4M16 20v-7M22 20H2" /></svg>
                {{ __('Genel analitik') }}
            </a>
            <a href="{{ route('analytics.heatmap') }}" class="inline-flex h-10 items-center gap-1.5 rounded-xl bg-gradient-to-r from-orange-500 to-rose-500 px-3.5 text-xs font-semibold text-white shadow-sm transition hover:from-orange-600 hover:to-rose-600">
                <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 2c1 3 4 5 4 9a4 4 0 0 1-8 0c0-1.5.5-2.5 1.5-3.5C9 10 10 11 11 11c0-3-1-6 1-9Z" /><path d="M6 15a6 6 0 0 0 12 0" /></svg>
                {{ __('Sıcaklık haritası') }}
            </a>
        </div>
    </x-admin.page-header>
@endsection

@section('content')
    @include('admin.content-stats._filters', ['action' => route('content-stats.index'), 'withList' => true])

    {{-- ARAMA: yazdıkça liste açılır (içeriğe git); Enter = aşağıdaki tabloyu süz --}}
    <form method="GET" action="{{ route('content-stats.index') }}" data-no-ajax data-content-search
        data-url="{{ route('content-stats.search', $period) }}" class="relative z-10 -mt-2 mb-6">
        @foreach (array_filter($period + ['type' => $filters['type'], 'sort' => $filters['sort'] !== 'views' ? $filters['sort'] : null]) as $name => $value)
            <input type="hidden" name="{{ $name }}" value="{{ $value }}">
        @endforeach
        <label class="relative block">
            <svg class="pointer-events-none absolute left-4 top-1/2 size-5 -translate-y-1/2 text-violet-500" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" stroke-linecap="round"><circle cx="11" cy="11" r="7" /><path d="M20 20l-3.5-3.5" /></svg>
            <input type="search" name="q" value="{{ $filters['q'] }}" autocomplete="off" data-search-input
                placeholder="{{ __('Blog, aktivite, yer ya da şehir yaz… listeden seç, ya da Enter ile tabloyu süz') }}"
                class="h-14 w-full rounded-2xl border border-violet-200 bg-white pl-12 pr-4 text-base text-slate-900 shadow-sm outline-none transition placeholder:text-slate-400 focus:border-violet-500 focus:ring-4 focus:ring-violet-100">
        </label>
        <div data-search-list hidden
            class="absolute inset-x-0 top-full mt-2 max-h-[26rem] overflow-y-auto rounded-2xl border border-slate-200 bg-white p-2 shadow-xl"></div>
    </form>

    {{-- KARTLAR: ilk dördü grafiği değiştirir; süre ve kaydırma bilgi kartı --}}
    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3 2xl:grid-cols-6" role="tablist" aria-label="{{ __('Metrik') }}">
        @foreach ($metrics as $key => $metric)
            <button type="button" role="tab" data-metric="{{ $key }}" aria-selected="{{ $key === 'views' ? 'true' : 'false' }}"
                class="group rounded-2xl border border-slate-300/60 bg-gradient-to-br to-white p-5 text-left shadow-[0_1px_3px_rgba(15,23,42,0.06)] transition hover:-translate-y-0.5 hover:border-slate-300 hover:shadow-md aria-selected:ring-1 {{ $metric['tone'] }}">
                <div class="flex items-center justify-between gap-2">
                    <p class="text-sm font-medium text-slate-600" title="{{ __($metric['hint']) }}">{{ __($metric['label']) }}</p>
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

        @foreach (['duration' => ['Ort. okuma süresi', 'Sayfada geçen ortalama süre (sekme öndeyken)', fn ($v) => ContentStats::duration($v), 'bg-indigo-500', '<circle cx="12" cy="13" r="8" /><path d="M12 9v4l2.5 2.5M9 2h6" />'],
                   'scroll' => ['Ort. kaydırma', 'Sayfanın ortalama ne kadarı görüldü', fn ($v) => $v === null ? '—' : '%' . $v, 'bg-fuchsia-500', '<path d="M12 3v18M6 15l6 6 6-6" />']] as $key => [$label, $hint, $format, $tile, $icon])
            <div class="rounded-2xl border border-slate-300/60 bg-white p-5 shadow-[0_1px_3px_rgba(15,23,42,0.06)]">
                <div class="flex items-center justify-between gap-2">
                    <p class="text-sm font-medium text-slate-600" title="{{ __($hint) }}">{{ __($label) }}</p>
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

    {{-- GRAFİK + TÜRLERE GÖRE --}}
    <div class="mt-5 grid gap-5 xl:grid-cols-3">
        <x-admin.card class="bg-gradient-to-br from-white via-white to-violet-50/60 p-6 xl:col-span-2">
            <div class="flex items-center gap-3">
                <span class="grid size-10 place-items-center rounded-xl bg-gradient-to-br from-violet-500 to-fuchsia-500 text-white shadow-sm">
                    <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 17l6-6 4 4 8-8" /><path d="M15 7h6v6" /></svg>
                </span>
                <div>
                    <h2 class="text-sm font-semibold text-slate-900" data-chart-title>{{ __('Görüntüleme') }}</h2>
                    <p class="text-xs text-slate-500">{{ __('Günlük') }} · {{ $filters['type'] ? __(ContentStats::TYPES[$filters['type']]['label']) : __('Bütün içerikler') }} · {{ __('Üstteki kartlara tıklayarak değiştir') }}</p>
                </div>
            </div>
            <div class="relative mt-4 h-72">
                <canvas id="analytics-chart" role="img" aria-label="{{ __('Günlük içerik grafiği') }}"></canvas>
            </div>
            <script type="application/json" id="analytics-data">@json(['daily' => $daily, 'labels' => collect($metrics)->map(fn ($m) => __($m['label'])), 'metric' => 'views'])</script>
        </x-admin.card>

        <x-admin.card class="p-6">
            <h2 class="flex items-center gap-2.5 text-sm font-semibold text-slate-900">
                <span class="grid size-8 place-items-center rounded-lg bg-indigo-50 text-indigo-600">
                    <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 12A9 9 0 1 1 12 3v9Z" /><path d="M21 12a9 9 0 0 0-9-9" /></svg>
                </span>
                {{ __('Türlere göre') }}
            </h2>
            <ul class="mt-5 space-y-4">
                @foreach ($byType as $t)
                    <li>
                        <a href="{{ route('content-stats.index', array_filter($period + ['type' => $t->key])) }}" class="group block">
                            <div class="flex items-baseline justify-between gap-3 text-sm">
                                <span class="flex items-center gap-2">
                                    <span class="rounded-md px-1.5 py-0.5 text-[11px] font-semibold {{ ContentStats::TONES[$t->key] }}">{{ __($t->label) }}</span>
                                    <span class="text-xs text-slate-400">{{ $fmt($t->count) }} {{ __('içerik') }}</span>
                                </span>
                                <span class="shrink-0 tabular-nums text-slate-500"><span class="font-semibold text-slate-900">{{ $fmt($t->views) }}</span> · %{{ number_format($t->percent, 1, ',', '.') }}</span>
                            </div>
                            <div class="mt-1.5 h-2 rounded-full bg-slate-100">
                                <div class="h-2 rounded-full bg-gradient-to-r from-violet-400 to-fuchsia-500 transition group-hover:from-violet-500 group-hover:to-fuchsia-600" style="width: {{ max($t->percent, 1) }}%"></div>
                            </div>
                            <p class="mt-1 text-[11px] text-slate-400">{{ $fmt($t->clicks) }} {{ __('partner tıklama') }}</p>
                        </a>
                    </li>
                @endforeach
            </ul>
        </x-admin.card>
    </div>

    {{-- LİDERLER --}}
    <div class="mt-5 grid gap-5 lg:grid-cols-3">
        @foreach ([
            'blogs' => ['En çok okunan bloglar', 'Görüntüleme', 'views', 'from-violet-500 to-purple-500', '<path d="M12 20h9" /><path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4Z" />', 'Bu dönemde okunan blog yok.'],
            'activities' => ['En çok tıklanan aktiviteler', 'Partner tıklama', 'clicks', 'from-emerald-500 to-teal-500', '<path d="M4 7h16v4a2 2 0 0 0 0 4v4H4v-4a2 2 0 0 0 0-4Z" /><path d="M14 7v2M14 12v1M14 16v1" />', 'Bu dönemde tıklanan aktivite yok.'],
            'engaging' => ['En uzun okunanlar', 'Ort. süre', 'duration', 'from-indigo-500 to-sky-500', '<circle cx="12" cy="13" r="8" /><path d="M12 9v4l2.5 2.5M9 2h6" />', 'Yeterli ölçüm yok (en az 5 görüntüleme gerekir).'],
        ] as $group => [$title, $unit, $field, $tile, $icon, $empty])
            @php($items = $leaders[$group])
            @php($top = max(1, (int) $items->max($field)))
            <x-admin.card class="overflow-hidden">
                <div class="flex items-center gap-3 px-6 pb-3 pt-6">
                    <span class="grid size-10 place-items-center rounded-xl bg-gradient-to-br {{ $tile }} text-white shadow-sm">
                        <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">{!! $icon !!}</svg>
                    </span>
                    <div>
                        <h2 class="text-sm font-semibold text-slate-900">{{ __($title) }}</h2>
                        <p class="text-xs text-slate-500">{{ __($unit) }} · {{ __('ilk 6') }}</p>
                    </div>
                </div>
                @if ($items->isEmpty())
                    <p class="px-6 pb-6 pt-2 text-sm text-slate-400">{{ __($empty) }}</p>
                @else
                    <ol class="space-y-1 px-3 pb-4">
                        @foreach ($items as $i => $r)
                            @php($url = $detail($r))
                            <li class="flex items-center gap-1.5">
                                <a @if ($url) href="{{ $url }}" @endif class="group flex min-w-0 flex-1 items-center gap-3 rounded-xl px-3 py-2 transition hover:bg-slate-50">
                                    <span @class(['grid size-6 shrink-0 place-items-center rounded-full text-[11px] font-bold tabular-nums',
                                        'bg-amber-400 text-white' => $i === 0, 'bg-slate-300 text-white' => $i === 1, 'bg-orange-300 text-white' => $i === 2, 'bg-slate-100 text-slate-500' => $i > 2])>{{ $i + 1 }}</span>
                                    <span class="min-w-0 flex-1">
                                        <span class="block truncate text-sm font-medium text-slate-800 group-hover:text-violet-700">{{ $r->title }}</span>
                                        <span class="mt-1 block h-1.5 rounded-full bg-slate-100">
                                            <span class="block h-1.5 rounded-full bg-gradient-to-r {{ $tile }}" style="width: {{ max(3, round(($r->{$field} ?? 0) / $top * 100)) }}%"></span>
                                        </span>
                                    </span>
                                    <span class="shrink-0 text-sm font-semibold tabular-nums text-slate-900">{{ $field === 'duration' ? ContentStats::duration($r->duration) : $fmt($r->{$field}) }}</span>
                                </a>
                                <x-admin.site-link :path="$sitePath($r)" class="mr-1" />
                            </li>
                        @endforeach
                    </ol>
                @endif
            </x-admin.card>
        @endforeach
    </div>

    {{-- BÜTÜN İÇERİKLER --}}
    <x-admin.card class="mt-5 overflow-hidden">
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-violet-100 bg-gradient-to-r from-violet-50/80 via-white to-fuchsia-50/60 px-6 pb-4 pt-6">
            <div class="flex items-center gap-3">
                <span class="grid size-10 place-items-center rounded-xl bg-gradient-to-br from-indigo-500 to-violet-500 text-white shadow-sm">
                    <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 5h16M4 10h16M4 15h16M4 20h16" /></svg>
                </span>
                <div>
                    <h2 class="text-sm font-semibold text-slate-900">{{ __('Bütün içerikler') }}</h2>
                    <p class="text-xs text-slate-500">
                        {{ $fmt($rows->total()) }} {{ __('içerik') }}@if ($filters['q']) · „{{ $filters['q'] }}"@endif · {{ __('Sütun başlığına tıkla, ona göre sırala · satıra tıkla, ayrıntısını gör') }}
                    </p>
                </div>
            </div>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-left text-sm">
                <thead class="border-b border-violet-100 bg-violet-50/40 text-xs font-semibold text-violet-900/60">
                    <tr>
                        <th class="w-10 px-4 py-3 text-right font-medium">#</th>
                        <th class="px-4 py-3 font-medium">{{ __('İçerik') }}</th>
                        @foreach (['views' => 'Görüntüleme', 'visitors' => 'Kişi', 'duration' => 'Ort. süre', 'scroll' => 'Kaydırma', 'clicks' => 'Tıklama', 'rate' => 'Oran'] as $key => $label)
                            <th class="whitespace-nowrap px-4 py-3 text-right font-medium">
                                @if (array_key_exists($key, \App\Http\Controllers\ContentStatsController::SORTS))
                                    <a href="{{ $sortLink($key) }}" @class(['inline-flex items-center gap-1 transition hover:text-violet-700', 'text-violet-700' => $filters['sort'] === $key])>
                                        {{ __($label) }}
                                        @if ($filters['sort'] === $key)
                                            <svg class="size-3" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 5v14M19 12l-7 7-7-7" /></svg>
                                        @endif
                                    </a>
                                @else
                                    {{ __($label) }}
                                @endif
                            </th>
                        @endforeach
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($rows as $i => $r)
                        @php($url = $detail($r))
                        <tr @class(['transition hover:bg-violet-50/40', 'cursor-pointer' => $url]) @if ($url) onclick="if (!event.target.closest('a')) location.href='{{ $url }}'" @endif>
                            <td class="px-4 py-3 text-right text-xs tabular-nums text-slate-400">{{ ($rows->currentPage() - 1) * $rows->perPage() + $i + 1 }}</td>
                            <td class="max-w-lg px-4 py-3">
                                <div class="flex items-center gap-2.5 pr-2">
                                    <span class="shrink-0 rounded-md px-1.5 py-0.5 text-[11px] font-semibold {{ ContentStats::TONES[$r->type] }}">{{ __($r->label) }}</span>
                                    <div class="min-w-0">
                                        @if ($url)
                                            <a href="{{ $url }}" class="block truncate font-medium text-slate-800 hover:text-violet-700">{{ $r->title }}</a>
                                        @else
                                            <span class="block truncate font-medium text-slate-500" title="{{ __('Panelde kaydı yok (silinmiş ya da adresi değişmiş)') }}">{{ $r->title }}</span>
                                        @endif
                                        <span class="block truncate text-xs text-slate-400">{{ $r->city ? $r->city . ' · ' : '' }}/{{ $r->slug }}</span>
                                    </div>
                                    <x-admin.site-link :path="$sitePath($r)" class="ml-auto" />
                                </div>
                            </td>
                            <td class="px-4 py-3 text-right">
                                <div class="flex items-center justify-end gap-2">
                                    <span class="hidden h-1.5 w-16 rounded-full bg-slate-100 md:block"><span class="block h-1.5 rounded-full bg-violet-400" style="width: {{ max(2, round($r->views / $maxViews * 100)) }}%"></span></span>
                                    <span class="font-semibold tabular-nums text-slate-900">{{ $fmt($r->views) }}</span>
                                </div>
                            </td>
                            <td class="px-4 py-3 text-right tabular-nums text-slate-600">{{ $fmt($r->visitors) }}</td>
                            <td class="whitespace-nowrap px-4 py-3 text-right tabular-nums text-slate-600">{{ ContentStats::duration($r->duration) }}</td>
                            <td class="px-4 py-3 text-right tabular-nums text-slate-600">{{ $r->scroll === null ? '—' : '%' . $r->scroll }}</td>
                            <td class="px-4 py-3 text-right">
                                @if ($r->clicks > 0)
                                    <span class="rounded-full bg-amber-100 px-2.5 py-0.5 font-bold tabular-nums text-amber-800">{{ $fmt($r->clicks) }}</span>
                                @else
                                    <span class="tabular-nums text-slate-300">0</span>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-right tabular-nums text-slate-600">{{ $pct($r->rate) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="px-6 py-14 text-center text-slate-400">{{ $filters['q'] ? __('Aramaya uyan içerik bu dönemde görüntülenmemiş.') : __('Bu dönemde veri yok.') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($rows->hasPages())
            <div class="border-t border-slate-100 px-6 py-4">{{ $rows->links() }}</div>
        @endif
    </x-admin.card>

    <p class="mt-4 text-xs text-slate-400">
        {{ __('Botlar sayılmaz. Aynı içeriğin bütün dilleri tek satırda toplanır. Aktivitede tıklama: ürüne giden bütün partner tıklamaları (blogdan, şehir sayfasından… nereden olursa); diğerlerinde o sayfadan partnere giden tıklamalar. Okuma süresi en fazla 30 dk sayılır.') }}
    </p>
@endsection

@push('scripts')
    <script>
        // Arama listesi: yazdıkça (250 ms bekleyip) eşleşen içerikler gelir; ok tuşları + Enter ya da tıkla → içeriğin sayfası
        (() => {
            const form = document.querySelector('[data-content-search]');
            if (!form) return;
            const input = form.querySelector('[data-search-input]');
            const list = form.querySelector('[data-search-list]');
            const tones = @json(\App\Services\ContentStats::TONES);
            const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
            let items = [], active = -1, timer, last = '';

            const render = () => {
                if (!items.length) {
                    list.innerHTML = `<p class="px-3 py-4 text-sm text-slate-400">{{ __('Eşleşen içerik yok') }}</p>`;
                } else {
                    list.innerHTML = items.map((it, i) => `
                        <a href="${esc(it.url)}" data-i="${i}" class="flex items-center gap-3 rounded-xl px-3 py-2.5 transition ${i === active ? 'bg-violet-50' : 'hover:bg-slate-50'}">
                            <span class="shrink-0 rounded-md px-1.5 py-0.5 text-[11px] font-semibold ${tones[it.type]}">${esc(it.label)}</span>
                            <span class="min-w-0 flex-1">
                                <span class="block truncate text-sm font-medium text-slate-800">${esc(it.title)}</span>
                                ${it.city ? `<span class="block truncate text-xs text-slate-400">${esc(it.city)}</span>` : ''}
                            </span>
                            <span class="shrink-0 text-right text-xs tabular-nums text-slate-500">${it.views !== null ? `<b class="text-slate-900">${it.views}</b> {{ __('görüntüleme') }} · <b class="text-amber-700">${it.clicks}</b> {{ __('tıklama') }}` : `<span class="text-slate-300">{{ __('bu dönemde yok') }}</span>`}</span>
                        </a>`).join('');
                }
                list.hidden = false;
            };

            const load = async () => {
                const q = input.value.trim();
                if (q === last) return;
                last = q;
                if (q.length < 2) { list.hidden = true; items = []; return; }
                const url = new URL(form.dataset.url, location.origin);
                url.searchParams.set('q', q);
                try {
                    const res = await fetch(url, { headers: { Accept: 'application/json' } });
                    if (input.value.trim() !== q) return;
                    items = await res.json();
                    active = -1;
                    render();
                } catch (e) { /* bağlantı yoksa liste açılmaz */ }
            };

            input.addEventListener('input', () => { clearTimeout(timer); timer = setTimeout(load, 250); });
            input.addEventListener('focus', () => { if (items.length || last.length >= 2) list.hidden = false; });
            input.addEventListener('keydown', (e) => {
                if (list.hidden || !items.length) return;
                if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
                    e.preventDefault();
                    active = (active + (e.key === 'ArrowDown' ? 1 : -1) + items.length) % items.length;
                    render();
                } else if (e.key === 'Enter' && active >= 0) {
                    e.preventDefault();
                    location.href = items[active].url;
                } else if (e.key === 'Escape') {
                    list.hidden = true;
                }
            });
            document.addEventListener('click', (e) => { if (!form.contains(e.target)) list.hidden = true; });
        })();
    </script>
@endpush
