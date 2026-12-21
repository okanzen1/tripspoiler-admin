@extends('layouts.admin')

@section('title', 'Resim üretim merkezi')

@php
    $statusInfo = [
        'saved' => ['Kaydedildi', 'bg-emerald-50 text-emerald-700 ring-emerald-200'],
        'error' => ['Hata verdi', 'bg-red-50 text-red-700 ring-red-200'],
        'stuck' => ['Takıldı', 'bg-amber-50 text-amber-800 ring-amber-200'],
        'limit' => ['Sınır doldu', 'bg-orange-50 text-orange-800 ring-orange-200'],
    ];
    $typeNames = ['blog' => 'Blog', 'section' => 'Rehber alanı', 'attraction' => 'Yer', 'activity' => 'Aktivite', 'partner_link' => 'Partner linki'];
    $engineTone = ['chatgpt' => 'from-emerald-500 to-emerald-700', 'gemini' => 'from-blue-500 to-indigo-600', 'flow' => 'from-violet-500 to-purple-700'];
    $engineLogo = ['chatgpt' => '<path d="M12 3l1.9 4.6L18.5 9.5l-4.6 1.9L12 16l-1.9-4.6L5.5 9.5l4.6-1.9z"/>', 'gemini' => '<path d="M12 2c.6 5.4 4.6 9.4 10 10-5.4.6-9.4 4.6-10 10-.6-5.4-4.6-9.4-10-10 5.4-.6 9.4-4.6 10-10z"/>', 'flow' => '<path d="M4 17c3-6 6-9 8-9s3 3 4 3 2-1 4-3"/><path d="M4 12c3-4 5-6 7-6"/><circle cx="18" cy="17" r="2"/>'];
    $engineText = ['chatgpt' => 'text-emerald-700', 'gemini' => 'text-blue-700', 'flow' => 'text-violet-700'];
@endphp

@section('header')
    <x-admin.page-header :title="__('Resim üretim merkezi')" :breadcrumb="['Yönetim' => route('management.index')]"
        :description="__('Üç ayrı sıra var: ChatGPT, Gemini ve Flow. Bir sıraya eklenen resmi sadece o araç yapar; üçü aynı anda çalışır. Flow\'da her resim için Enter\'a sen basarsın. Sayfa açıkken kendini yeniler.')">
        <x-slot:icon><path d="M12 3l1.9 4.6L18.5 9.5l-4.6 1.9L12 16l-1.9-4.6L5.5 9.5l4.6-1.9z" /><path d="M19 15l.8 2.2L22 18l-2.2.8L19 21l-.8-2.2L16 18l2.2-.8z" /></x-slot:icon>
        <a href="{{ url('/tripspoiler-chatgpt.user.js') }}" target="_blank" rel="noopener"
            class="inline-flex items-center gap-2 rounded-xl bg-emerald-600 px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-emerald-700"
            data-tip="{{ __('Açılan sayfada "Kur" ya da "Güncelle"ye bas. Aynı betik ChatGPT, Gemini ve Flow için çalışır.') }}">
            <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3v12M7 10l5 5 5-5M5 21h14" /></svg>
            {{ __('Betiği kur / güncelle') }}
            @if ($version)<span class="rounded-full bg-white/20 px-2 py-0.5 text-xs">{{ __('sürüm :v', ['v' => $version]) }}</span>@endif
        </a>
    </x-admin.page-header>
@endsection

@section('content')
    <div class="space-y-6" data-image-center data-script-version="{{ $version }}">

        {{-- Betik durumu (tarayıcıdaki Tampermonkey betiği): image-center.js doldurur --}}
        <div data-ic-script></div>

        {{-- İki sıra yan yana (canlı, tarayıcıdaki sıradan): image-center.js doldurur --}}
        <div class="grid gap-4 lg:grid-cols-2 2xl:grid-cols-3" data-ic-lanes></div>

        {{-- Gün seçimi: tarih kutusu + önceki / sonraki gün + son 14 gün şeridi (hangi gün ne kadar üretti) --}}
        @php
            $prev = $day->copy()->subDay()->toDateString();
            $next = $day->copy()->addDay();
            $maxDay = max(1, (int) $days->max(fn ($d) => $d['chatgpt'] + $d['gemini'] + ($d['flow'] ?? 0)));
        @endphp
        <x-admin.card class="p-5" data-live="image-center-days">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h2 class="text-sm font-semibold text-slate-900">{{ __('Hangi gün ne kadar üretti') }}</h2>
                    <p class="mt-0.5 text-xs text-slate-500">{{ __('Bir güne tıkla ya da tarih seç: aşağıdaki sayılar ve işler o güne göre değişir.') }}</p>
                </div>
                <form method="GET" action="{{ route('image-center.index') }}" class="flex items-center gap-1.5">
                    <a href="{{ route('image-center.index', ['gun' => $prev]) }}" class="grid size-9 place-items-center rounded-lg text-slate-500 ring-1 ring-slate-200 transition hover:bg-slate-50" data-tip="{{ __('Önceki gün') }}">
                        <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m15 18-6-6 6-6" /></svg>
                    </a>
                    <input type="date" name="gun" value="{{ $day->toDateString() }}" max="{{ now()->toDateString() }}" onchange="this.form.submit()"
                        class="rounded-lg border border-slate-200 bg-white px-3 py-1.5 text-sm text-slate-800 outline-none focus:border-brand-900 focus:ring-4 focus:ring-brand-900/10">
                    @if ($next->isFuture())
                        <span class="grid size-9 place-items-center rounded-lg text-slate-300 ring-1 ring-slate-100"><svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m9 18 6-6-6-6" /></svg></span>
                    @else
                        <a href="{{ route('image-center.index', ['gun' => $next->toDateString()]) }}" class="grid size-9 place-items-center rounded-lg text-slate-500 ring-1 ring-slate-200 transition hover:bg-slate-50" data-tip="{{ __('Sonraki gün') }}">
                            <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m9 18 6-6-6-6" /></svg>
                        </a>
                    @endif
                    @unless ($isToday)
                        <a href="{{ route('image-center.index') }}" class="rounded-lg px-3 py-2 text-xs font-semibold text-brand-700 ring-1 ring-slate-200 transition hover:bg-slate-50">{{ __('Bugün') }}</a>
                    @endunless
                </form>
            </div>
            @if ($days->isNotEmpty())
                <div class="mt-4 grid grid-cols-7 gap-1.5 sm:grid-cols-14">
                    @foreach ($days as $d)
                        @php($date = \Illuminate\Support\Carbon::parse($d['date']))
                        @php($selected = $d['date'] === $day->toDateString())
                        @php($total = $d['chatgpt'] + $d['gemini'] + ($d['flow'] ?? 0))
                        <a href="{{ route('image-center.index', ['gun' => $d['date']]) }}"
                            data-tip="{{ __(':date · ChatGPT :c · Gemini :g · Flow :f · sorunlu :p', ['date' => $date->translatedFormat('j F l'), 'c' => $d['chatgpt'], 'g' => $d['gemini'], 'f' => $d['flow'] ?? 0, 'p' => $d['problems']]) }}"
                            @class(['flex flex-col items-center gap-1 rounded-xl px-1 pb-1.5 pt-2 transition', 'bg-brand-900 text-white shadow-sm' => $selected, 'hover:bg-slate-100' => !$selected])>
                            <span class="flex h-14 w-full max-w-7 flex-col-reverse overflow-hidden rounded-md {{ $selected ? 'bg-white/15' : 'bg-slate-100' }}">
                                <span class="w-full bg-emerald-500" style="height: {{ round($d['chatgpt'] / $maxDay * 100) }}%"></span>
                                <span class="w-full bg-blue-500" style="height: {{ round($d['gemini'] / $maxDay * 100) }}%"></span>
                                <span class="w-full bg-violet-500" style="height: {{ round(($d['flow'] ?? 0) / $maxDay * 100) }}%"></span>
                            </span>
                            <b class="text-sm tabular-nums {{ $selected ? '' : ($total ? 'text-slate-900' : 'text-slate-300') }}">{{ $total }}</b>
                            <span class="text-[10px] leading-none {{ $selected ? 'text-white/80' : 'text-slate-500' }}">{{ $date->isToday() ? __('Bugün') : $date->translatedFormat('j M') }}</span>
                        </a>
                    @endforeach
                </div>
                <p class="mt-2 flex items-center gap-4 text-[11px] text-slate-500">
                    <span class="inline-flex items-center gap-1.5"><span class="size-2.5 rounded-sm bg-emerald-500"></span>ChatGPT</span>
                    <span class="inline-flex items-center gap-1.5"><span class="size-2.5 rounded-sm bg-blue-500"></span>Gemini</span>
                    <span class="inline-flex items-center gap-1.5"><span class="size-2.5 rounded-sm bg-violet-500"></span>Flow</span>
                </p>
            @endif
        </x-admin.card>

        {{-- Seçilen günün sayıları (sunucudaki kayıtlar) --}}
        <div data-live="image-center-stats" class="grid gap-4 md:grid-cols-3">
            @foreach ($engines as $engine => $name)
                @php($dayCounts = $today[$engine] ?? collect())
                @php($wk = $week[$engine] ?? collect())
                <x-admin.card class="p-5">
                    <div class="flex items-center gap-3">
                        <span class="grid size-9 place-items-center rounded-xl bg-gradient-to-br text-white shadow-sm {{ $engineTone[$engine] }}">
                            <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">{!! $engineLogo[$engine] !!}</svg>
                        </span>
                        <h3 class="text-sm font-semibold text-slate-900">{{ $name }} · {{ $isToday ? __('bugün') : $day->translatedFormat('j F Y') }}</h3>
                    </div>
                    <div class="mt-4 grid grid-cols-4 gap-3 text-center">
                        @foreach (['saved' => 'text-emerald-700', 'error' => 'text-red-700', 'stuck' => 'text-amber-700', 'limit' => 'text-orange-700'] as $status => $color)
                            <div class="rounded-xl bg-white px-2 py-3 ring-1 ring-slate-200">
                                <p class="text-2xl font-semibold tabular-nums {{ ($dayCounts[$status] ?? 0) ? $color : 'text-slate-300' }}">{{ $dayCounts[$status] ?? 0 }}</p>
                                <p class="mt-0.5 text-[11px] font-medium text-slate-500">{{ __($statusInfo[$status][0]) }}</p>
                            </div>
                        @endforeach
                    </div>
                    <p class="mt-3 text-xs text-slate-500">{{ __('Bu güne kadarki 7 gün: :saved resim, :errors hata / takılma', ['saved' => $wk['saved'] ?? 0, 'errors' => ($wk['error'] ?? 0) + ($wk['stuck'] ?? 0) + ($wk['limit'] ?? 0)]) }}</p>
                </x-admin.card>
            @endforeach
        </div>

        {{-- Seçilen günün işleri: küçük resim (üstüne gelince büyür), kayda bağlantı --}}
        <x-admin.card data-live="image-center-logs">
            <div class="px-6 pb-3 pt-6">
                <h2 class="text-sm font-semibold text-slate-900">{{ $isToday ? __('Bugünkü işler') : __(':date işleri', ['date' => $day->translatedFormat('j F Y')]) }} <span class="font-normal text-slate-400">· {{ $logs->count() }}</span></h2>
                <p class="mt-0.5 text-xs text-slate-500">{{ __('Kaydedilen resimler ve hata veren / takılan denemeler. Küçük resmin üstüne gelince büyür; başlığa tıklayınca kaydın sayfası açılır.') }}</p>
            </div>
            @if ($logs->isEmpty())
                <p class="px-6 pb-6 text-sm text-slate-500">{{ __('Bu gün kayıt yok.') }}</p>
            @else
                <div>
                    <table class="w-full text-left text-sm">
                        <thead class="border-y border-slate-200 bg-slate-50 text-xs font-semibold uppercase tracking-wide text-slate-500">
                            <tr>
                                <th class="px-6 py-2.5">{{ __('Saat') }}</th>
                                <th class="px-3 py-2.5">{{ __('Resim') }}</th>
                                <th class="px-3 py-2.5">{{ __('Ne için') }}</th>
                                <th class="px-3 py-2.5">{{ __('Araç') }}</th>
                                <th class="px-3 py-2.5">{{ __('Durum') }}</th>
                                <th class="px-6 py-2.5">{{ __('Açıklama') }}</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @foreach ($logs as $log)
                                @php($info = $statusInfo[$log->status] ?? [$log->status, 'bg-slate-50 text-slate-700 ring-slate-200'])
                                @php($target = $targets[$log->type . ':' . $log->model_id] ?? null)
                                @php($at = \Illuminate\Support\Carbon::parse($log->created_at))
                                <tr class="align-middle">
                                    <td class="whitespace-nowrap px-6 py-2 tabular-nums text-slate-500" title="{{ $at->format('d.m.Y H:i:s') }}">{{ $at->format('H:i') }}</td>
                                    <td class="px-3 py-2">
                                        @if ($target['thumb'] ?? null)
                                            <a href="{{ $target['edit'] ?? $target['thumb'] }}" class="group relative block w-fit" target="_blank" rel="noopener">
                                                <img src="{{ $target['thumb'] }}" alt="" loading="lazy" class="h-10 w-16 rounded-md object-cover ring-1 ring-slate-200">
                                                {{-- üstüne gelince büyük hali --}}
                                                <span class="pointer-events-none absolute left-full top-1/2 z-30 ml-3 hidden w-96 -translate-y-1/2 overflow-hidden rounded-xl bg-white p-1 shadow-2xl ring-1 ring-slate-200 group-hover:block">
                                                    <img src="{{ $target['thumb'] }}" alt="" loading="lazy" class="w-full rounded-lg">
                                                </span>
                                            </a>
                                        @else
                                            <span class="grid h-10 w-16 place-items-center rounded-md bg-slate-50 text-[10px] text-slate-400 ring-1 ring-slate-200">{{ __('resim yok') }}</span>
                                        @endif
                                    </td>
                                    <td class="px-3 py-2">
                                        <span class="block text-[11px] text-slate-400">{{ __($typeNames[$log->type] ?? $log->type) }}</span>
                                        @if ($target['edit'] ?? null)
                                            <a href="{{ $target['edit'] }}" target="_blank" rel="noopener" class="inline-flex items-center gap-1 font-medium text-slate-800 hover:text-brand-700 hover:underline">
                                                {{ $log->title ?: '#' . $log->model_id }}
                                                <svg class="size-3.5 text-slate-400" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M14 4h6v6M20 4l-9 9M18 14v5a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1V7a1 1 0 0 1 1-1h5" /></svg>
                                            </a>
                                        @else
                                            <span class="text-slate-800">{{ $log->title ?: '#' . $log->model_id }}</span>
                                        @endif
                                    </td>
                                    <td class="whitespace-nowrap px-3 py-2 font-medium {{ $engineText[$log->engine] ?? 'text-emerald-700' }}">{{ $engines[$log->engine] ?? $log->engine }}</td>
                                    <td class="whitespace-nowrap px-3 py-2"><span class="rounded-md px-1.5 py-0.5 text-[11px] font-semibold ring-1 {{ $info[1] }}">{{ __($info[0]) }}</span></td>
                                    <td class="max-w-md px-6 py-2 text-xs text-slate-500">{{ \Illuminate\Support\Str::limit((string) $log->message, 220) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-admin.card>
    </div>
@endsection
