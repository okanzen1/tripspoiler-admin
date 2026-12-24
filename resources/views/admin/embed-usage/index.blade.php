@extends('layouts.admin')

@section('title', __('Gömülü araçlar'))

@php
    use App\Services\EmbedUsageStats;
    $fmt = fn ($n) => number_format((int) $n, 0, ',', '.');
    $ago = fn ($d) => $d?->locale(app()->getLocale())->diffForHumans(short: true) ?? '—';
    $date = fn ($d) => $d?->locale(app()->getLocale())->translatedFormat('j M Y') ?? '—';
    $widgetTones = ['holidays' => 'bg-amber-100 text-amber-800', 'time' => 'bg-sky-100 text-sky-800', 'distance' => 'bg-violet-100 text-violet-800'];
    $linkPill = [
        'found' => ['Bağlantı var', 'bg-emerald-100 text-emerald-800'],
        'missing' => ['Bağlantı yok', 'bg-rose-100 text-rose-800'],
        'error' => ['Açılamadı', 'bg-amber-100 text-amber-800'],
    ];
    $cards = $totals ? [
        ['label' => 'Aracı koyan site', 'hint' => $fmt($totals['active']) . ' ' . __('site son 30 günde görüldü'), 'value' => $totals['sites'], 'tile' => 'bg-teal-500',
            'icon' => '<circle cx="12" cy="12" r="9" /><path d="M3 12h18M12 3a14 14 0 0 1 0 18M12 3a14 14 0 0 0 0 18" />'],
        ['label' => 'Görüntüleme (7 gün)', 'hint' => 'Botlar hariç', 'value' => $totals['views7'], 'tile' => 'bg-sky-500',
            'icon' => '<path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12Z" /><circle cx="12" cy="12" r="3" />'],
        ['label' => 'Görüntüleme (30 gün)', 'hint' => $fmt($totals['bots30']) . ' ' . __('bot ayrıca sayıldı'), 'value' => $totals['views30'], 'tile' => 'bg-gradient-to-br from-violet-500 to-indigo-600',
            'icon' => '<path d="M4 20V10M10 20V4M16 20v-7M22 20H2" />'],
        ['label' => 'Yeni site (7 gün)', 'hint' => 'İlk kez görülen', 'value' => $newSites->count(), 'tile' => 'bg-gradient-to-br from-amber-400 to-orange-500',
            'icon' => '<path d="M12 3l2.4 5 5.6.8-4 3.9.9 5.5L12 15.6 7.1 18.2l.9-5.5-4-3.9 5.6-.8Z" />'],
    ] : [];
@endphp

@section('header')
    <x-admin.page-header :title="__('Gömülü araçlar')" :breadcrumb="['Analitik' => route('analytics.index')]"
        description="{{ __('Tatil listesi, yerel saat, mesafe… araçlarımızı kendi sayfasına koyan siteler. Teşekkür et, kaynak bağlantısı duruyor mu bak.') }}">
        <x-slot:icon><rect x="3" y="4" width="18" height="16" rx="2.5" /><path d="m9.5 10-2.5 2.5 2.5 2.5M14.5 10l2.5 2.5-2.5 2.5" /></x-slot:icon>
        <div class="flex flex-wrap items-center gap-2">
            @if ($host)
                <a href="{{ route('embed-usage.index') }}" class="inline-flex h-10 items-center gap-1.5 rounded-xl bg-teal-50 px-3 text-xs font-semibold text-teal-800 ring-1 ring-teal-200 transition hover:bg-teal-100">
                    {{ $host }} <span aria-hidden="true">×</span>
                </a>
            @endif
            <a href="{{ route('analytics.index') }}" class="inline-flex h-10 items-center gap-1.5 rounded-xl bg-white px-3 text-xs font-semibold text-slate-600 ring-1 ring-slate-200 transition hover:bg-slate-50 hover:text-slate-900">
                <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 20V10M10 20V4M16 20v-7M22 20H2" /></svg>
                {{ __('Genel analitik') }}
            </a>
        </div>
    </x-admin.page-header>
@endsection

@section('content')
    @unless ($ready)
        <div class="mb-6 rounded-2xl border border-amber-200 bg-amber-50 px-5 py-4 text-sm text-amber-900">
            {{ __('Gömülü araç kaydı henüz başlamadı: panelde veritabanı güncellemesi (migrate) yapılınca site biriktirdiği kayıtları 10 dakika içinde buraya işler.') }}
        </div>
    @else
        @if ($newSites->isNotEmpty())
            <div class="mb-5 flex items-start gap-3 rounded-2xl bg-gradient-to-r from-amber-50 to-orange-50 px-5 py-4 text-sm text-amber-900 ring-1 ring-amber-200">
                <span class="grid size-9 shrink-0 place-items-center rounded-xl bg-gradient-to-br from-amber-400 to-orange-500 text-white shadow-sm">
                    <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3l2.4 5 5.6.8-4 3.9.9 5.5L12 15.6 7.1 18.2l.9-5.5-4-3.9 5.6-.8Z" /></svg>
                </span>
                <div>
                    <p class="font-semibold">{{ __('Yeni widget kullanan site') }}</p>
                    <p class="mt-1 flex flex-wrap gap-x-3 gap-y-1">
                        @foreach ($newSites as $s)
                            <a href="{{ route('embed-usage.index', ['site' => $s->host]) }}" class="font-medium underline decoration-amber-300 underline-offset-2 hover:text-amber-700">{{ $s->host }}</a>
                        @endforeach
                    </p>
                </div>
            </div>
        @endif

        {{-- KARTLAR --}}
        <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            @foreach ($cards as $card)
                <x-admin.card class="p-5">
                    <div class="flex items-start justify-between gap-3">
                        <div class="min-w-0">
                            <p class="text-sm font-medium text-slate-500">{{ __($card['label']) }}</p>
                            <p class="mt-2 text-3xl font-semibold tabular-nums text-slate-900">{{ $fmt($card['value']) }}</p>
                            <p class="mt-1 text-xs text-slate-500">{{ __($card['hint']) }}</p>
                        </div>
                        <span class="grid size-10 shrink-0 place-items-center rounded-xl text-white shadow-sm {{ $card['tile'] }}">
                            <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">{!! $card['icon'] !!}</svg>
                        </span>
                    </div>
                </x-admin.card>
            @endforeach
        </div>

        {{-- SİTELER --}}
        <x-admin.card class="mt-5 overflow-hidden">
            <div class="flex items-center gap-3 bg-gradient-to-r from-teal-50/80 via-white to-sky-50/60 px-6 pb-4 pt-6">
                <span class="grid size-10 place-items-center rounded-xl bg-teal-500 text-white shadow-sm">
                    <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9" /><path d="M3 12h18M12 3a14 14 0 0 1 0 18M12 3a14 14 0 0 0 0 18" /></svg>
                </span>
                <div>
                    <h2 class="text-sm font-semibold text-slate-900">{{ __('Aracı koyan siteler') }}</h2>
                    <p class="text-xs text-slate-500">{{ __('Site adına tıkla: o sitenin sayfaları. "Kontrol et" sayfayı bir kez açıp tripspoiler.com bağlantısını arar.') }}</p>
                </div>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead class="border-y border-teal-100 bg-teal-50/40 text-xs font-semibold text-teal-900/60">
                        <tr>
                            <th class="px-6 py-3 font-medium">{{ __('Site') }}</th>
                            <th class="px-6 py-3 font-medium">{{ __('Araçlar') }}</th>
                            <th class="px-6 py-3 text-right font-medium">{{ __('Sayfa') }}</th>
                            <th class="px-6 py-3 text-right font-medium">{{ __('7 gün') }}</th>
                            <th class="px-6 py-3 text-right font-medium">{{ __('30 gün') }}</th>
                            <th class="px-6 py-3 font-medium">{{ __('İlk / son görülme') }}</th>
                            <th class="px-6 py-3 font-medium">{{ __('Kaynak bağlantısı') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse ($sites as $site)
                            <tr @class(['transition hover:bg-teal-50/40', 'bg-teal-50/60' => $host === $site->host])>
                                <td class="max-w-xs px-6 py-3">
                                    <div class="flex items-center gap-2">
                                        <a href="{{ route('embed-usage.index', ['site' => $site->host]) }}" class="truncate font-medium text-slate-800 hover:text-teal-700 hover:underline" title="{{ $site->host }}">{{ $site->host }}</a>
                                        <a href="https://{{ $site->host }}" target="_blank" rel="noopener noreferrer nofollow" class="shrink-0 text-slate-400 hover:text-teal-600" title="{{ __('Siteyi aç') }}">
                                            <svg class="size-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M14 4h6v6M20 4l-9 9M18 14v5a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1V7a1 1 0 0 1 1-1h5" /></svg>
                                        </a>
                                    </div>
                                </td>
                                <td class="px-6 py-3">
                                    <div class="flex flex-wrap gap-1">
                                        @foreach ($site->widgets as $w)
                                            <span class="whitespace-nowrap rounded-md px-1.5 py-0.5 text-[11px] font-medium {{ $widgetTones[$w] ?? 'bg-slate-100 text-slate-600' }}">{{ EmbedUsageStats::widgetName($w) }}</span>
                                        @endforeach
                                    </div>
                                </td>
                                <td class="px-6 py-3 text-right tabular-nums text-slate-600">{{ $fmt($site->pages) }}</td>
                                <td class="px-6 py-3 text-right tabular-nums text-slate-700">{{ $fmt($site->views7) }}</td>
                                <td class="px-6 py-3 text-right"><span class="rounded-full bg-teal-100 px-2.5 py-0.5 font-bold tabular-nums text-teal-800">{{ $fmt($site->views30) }}</span></td>
                                <td class="whitespace-nowrap px-6 py-3 text-xs text-slate-500">
                                    <span title="{{ $site->first_seen_at->format('d.m.Y H:i') }}">{{ $date($site->first_seen_at) }}</span>
                                    <span class="text-slate-300">·</span>
                                    <span title="{{ $site->last_seen_at->format('d.m.Y H:i') }}">{{ $ago($site->last_seen_at) }}</span>
                                </td>
                                <td class="px-6 py-3">
                                    <div class="flex flex-wrap items-center gap-2">
                                        @if ($site->link_status && isset($linkPill[$site->link_status]))
                                            <span class="whitespace-nowrap rounded-full px-2 py-0.5 text-[11px] font-semibold {{ $linkPill[$site->link_status][1] }}"
                                                title="{{ $site->link_note }} · {{ $site->link_checked_url }}">{{ __($linkPill[$site->link_status][0]) }}</span>
                                            <span class="whitespace-nowrap text-[11px] text-slate-400" title="{{ $site->link_checked_at?->format('d.m.Y H:i') }}">{{ $date($site->link_checked_at) }}</span>
                                        @else
                                            <span class="text-[11px] text-slate-400">{{ __('Kontrol edilmedi') }}</span>
                                        @endif
                                        <form method="POST" action="{{ route('embed-usage.check') }}">
                                            @csrf
                                            <input type="hidden" name="host" value="{{ $site->host }}">
                                            <button type="submit" class="inline-flex items-center gap-1 rounded-lg bg-white px-2 py-1 text-[11px] font-semibold text-teal-700 ring-1 ring-teal-200 transition hover:bg-teal-50">
                                                <svg class="size-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M10 14a5 5 0 0 0 7 0l3-3a5 5 0 0 0-7-7l-1 1M14 10a5 5 0 0 0-7 0l-3 3a5 5 0 0 0 7 7l1-1" /></svg>
                                                {{ __('Kontrol et') }}
                                            </button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="7" class="px-6 py-10 text-center text-slate-400">{{ __('Henüz aracımızı koyan bir site görülmedi.') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </x-admin.card>

        {{-- SAYFALAR --}}
        <x-admin.card class="mt-5 overflow-hidden">
            <div class="flex items-center gap-3 bg-gradient-to-r from-sky-50/80 via-white to-violet-50/60 px-6 pb-4 pt-6">
                <span class="grid size-10 place-items-center rounded-xl bg-sky-500 text-white shadow-sm">
                    <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V8Z" /><path d="M14 3v5h5M9 13h6M9 17h4" /></svg>
                </span>
                <div>
                    <h2 class="text-sm font-semibold text-slate-900">{{ $host ? __(':host sayfaları', ['host' => $host]) : __('Aracın bulunduğu sayfalar') }}</h2>
                    <p class="text-xs text-slate-500">{{ __('Çoğu site gizlilik ayarı yüzünden yalnızca alan adını gönderir; o zaman sayfa "/" görünür.') }}</p>
                </div>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead class="border-y border-sky-100 bg-sky-50/40 text-xs font-semibold text-sky-900/60">
                        <tr>
                            <th class="px-6 py-3 font-medium">{{ __('Sayfa') }}</th>
                            <th class="px-6 py-3 font-medium">{{ __('Araç') }}</th>
                            <th class="px-6 py-3 text-right font-medium">{{ __('7 gün') }}</th>
                            <th class="px-6 py-3 text-right font-medium">{{ __('30 gün') }}</th>
                            <th class="px-6 py-3 font-medium">{{ __('İlk / son görülme') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse ($pages as $page)
                            <tr class="transition hover:bg-sky-50/40">
                                <td class="max-w-md px-6 py-3">
                                    <a href="https://{{ $page->host }}{{ $page->path }}" target="_blank" rel="noopener noreferrer nofollow" class="block truncate text-slate-700 hover:text-sky-700 hover:underline" title="{{ $page->host }}{{ $page->path }}">
                                        <span class="font-medium text-slate-900">{{ $page->host }}</span>{{ $page->path === '/' ? '' : $page->path }}
                                    </a>
                                </td>
                                <td class="px-6 py-3">
                                    <div class="flex flex-wrap gap-1">
                                        @foreach ($page->widgets->take(4) as $w)
                                            <span class="whitespace-nowrap rounded-md px-1.5 py-0.5 text-[11px] font-medium {{ $widgetTones[$w->widget] ?? 'bg-slate-100 text-slate-600' }}">{{ EmbedUsageStats::widgetName($w->widget) }}@if ($w->key !== '') · {{ $w->key }}@endif</span>
                                        @endforeach
                                        @if ($page->widgets->count() > 4)
                                            <span class="text-[11px] text-slate-400">+{{ $page->widgets->count() - 4 }}</span>
                                        @endif
                                    </div>
                                </td>
                                <td class="px-6 py-3 text-right tabular-nums text-slate-700">{{ $fmt($page->views7) }}</td>
                                <td class="px-6 py-3 text-right"><span class="rounded-full bg-sky-100 px-2.5 py-0.5 font-bold tabular-nums text-sky-800">{{ $fmt($page->views30) }}</span></td>
                                <td class="whitespace-nowrap px-6 py-3 text-xs text-slate-500">
                                    <span title="{{ $page->first_seen_at->format('d.m.Y H:i') }}">{{ $date($page->first_seen_at) }}</span>
                                    <span class="text-slate-300">·</span>
                                    <span title="{{ $page->last_seen_at->format('d.m.Y H:i') }}">{{ $ago($page->last_seen_at) }}</span>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="px-6 py-10 text-center text-slate-400">{{ __('Veri yok.') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </x-admin.card>
    @endunless

    <p class="mt-5 text-xs leading-relaxed text-slate-500">
        {{ __('Site, aracın açıldığı sayfanın yalnızca adresini kaydeder (soru işaretinden sonrası atılır); IP, tarayıcı bilgisi ya da çerez tutulmaz. Botlar görüntülemeye sayılmaz. Sayılar 10 dakikada bir güncellenir; tarayıcı aracı 1 gün önbellekte tuttuğu için aynı kişinin tekrar açışları sayılmayabilir (en az bu kadar görüldü demektir). Günlük sayılar :days gün saklanır.', ['days' => EmbedUsageStats::KEEP_DAYS]) }}
    </p>
@endsection
