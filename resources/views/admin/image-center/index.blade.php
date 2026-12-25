@extends('layouts.admin')

@section('title', 'Resim üretim merkezi')

@php
    $statusInfo = [
        'saved' => ['Kaydedildi', 'bg-emerald-50 text-emerald-700 ring-emerald-200'],
        'error' => ['Hata verdi', 'bg-red-50 text-red-700 ring-red-200'],
        'stuck' => ['Takıldı', 'bg-amber-50 text-amber-800 ring-amber-200'],
        'limit' => ['Sınır doldu', 'bg-orange-50 text-orange-800 ring-orange-200'],
    ];
    $typeNames = ['blog' => 'Blog', 'section' => 'Rehber alanı', 'attraction' => 'Yer', 'activity' => 'Aktivite', 'partner_link' => 'Partner linki', 'hotel' => 'Otel'];
    $engineTone = ['chatgpt' => 'from-emerald-500 to-emerald-700', 'gemini' => 'from-blue-500 to-indigo-600', 'flow' => 'from-violet-500 to-purple-700', 'aimode' => 'from-cyan-500 to-cyan-700'];
    $engineLogo = ['chatgpt' => 'M22.2819 9.8211a5.9847 5.9847 0 0 0-.5157-4.9108 6.0462 6.0462 0 0 0-6.5098-2.9A6.0651 6.0651 0 0 0 4.9807 4.1818a5.9847 5.9847 0 0 0-3.9977 2.9 6.0462 6.0462 0 0 0 .7427 7.0966 5.98 5.98 0 0 0 .511 4.9107 6.051 6.051 0 0 0 6.5146 2.9001A5.9847 5.9847 0 0 0 13.2599 24a6.0557 6.0557 0 0 0 5.7718-4.2058 5.9894 5.9894 0 0 0 3.9977-2.9001 6.0557 6.0557 0 0 0-.7475-7.0729zm-9.022 12.6081a4.4755 4.4755 0 0 1-2.8764-1.0408l.1419-.0804 4.7783-2.7582a.7948.7948 0 0 0 .3927-.6813v-6.7369l2.02 1.1686a.071.071 0 0 1 .038.052v5.5826a4.504 4.504 0 0 1-4.4945 4.4944zm-9.6607-4.1254a4.4708 4.4708 0 0 1-.5346-3.0137l.142.0852 4.783 2.7582a.7712.7712 0 0 0 .7806 0l5.8428-3.3685v2.3324a.0804.0804 0 0 1-.0332.0615L9.74 19.9502a4.4992 4.4992 0 0 1-6.1408-1.6464zM2.3408 7.8956a4.485 4.485 0 0 1 2.3655-1.9728V11.6a.7664.7664 0 0 0 .3879.6765l5.8144 3.3543-2.0201 1.1685a.0757.0757 0 0 1-.071 0l-4.8303-2.7865A4.504 4.504 0 0 1 2.3408 7.872zm16.5963 3.8558L13.1038 8.364 15.1192 7.2a.0757.0757 0 0 1 .071 0l4.8303 2.7913a4.4944 4.4944 0 0 1-.6765 8.1042v-5.6772a.79.79 0 0 0-.407-.667zm2.0107-3.0231l-.142-.0852-4.7735-2.7818a.7759.7759 0 0 0-.7854 0L9.409 9.2297V6.8974a.0662.0662 0 0 1 .0284-.0615l4.8303-2.7866a4.4992 4.4992 0 0 1 6.6802 4.66zM8.3065 12.863l-2.02-1.1638a.0804.0804 0 0 1-.038-.0567V6.0742a4.4992 4.4992 0 0 1 7.3757-3.4537l-.142.0805L8.704 5.459a.7948.7948 0 0 0-.3927.6813zm1.0976-2.3654l2.602-1.4998 2.6069 1.4998v2.9994l-2.5974 1.4997-2.6067-1.4997Z', 'gemini' => 'M11.04 19.32Q12 21.51 12 24q0-2.49.93-4.68.96-2.19 2.58-3.81t3.81-2.55Q21.51 12 24 12q-2.49 0-4.68-.93a12.3 12.3 0 0 1-3.81-2.58 12.3 12.3 0 0 1-2.58-3.81Q12 2.49 12 0q0 2.49-.96 4.68-.93 2.19-2.55 3.81a12.3 12.3 0 0 1-3.81 2.58Q2.49 12 0 12q2.49 0 4.68.96 2.19.93 3.81 2.55t2.55 3.81', 'flow' => 'M3 6.2c0-1.3 1.2-2.3 2.5-2L19 6.7c.9.2 1.5 1 1.5 1.9v6.8c0 .9-.6 1.7-1.5 1.9L5.5 19.8c-1.3.3-2.5-.7-2.5-2z', 'aimode' => 'M12.48 10.92v3.28h7.84c-.24 1.84-.853 3.187-1.787 4.133-1.147 1.147-2.933 2.4-6.053 2.4-4.827 0-8.6-3.893-8.6-8.72s3.773-8.72 8.6-8.72c2.6 0 4.507 1.027 5.907 2.347l2.307-2.307C18.747 1.44 16.133 0 12.48 0 5.867 0 .307 5.387.307 12s5.56 12 12.173 12c3.573 0 6.267-1.173 8.373-3.36 2.16-2.16 2.84-5.213 2.84-7.667 0-.76-.053-1.467-.173-2.053H12.48z']; // araçların kendi logoları (resources/js/engine-logos.js ile aynı)
    $engineText = ['chatgpt' => 'text-emerald-700', 'gemini' => 'text-blue-700', 'flow' => 'text-violet-700', 'aimode' => 'text-cyan-700'];
@endphp

@section('header')
    <x-admin.page-header :title="__('Resim üretim merkezi')" :breadcrumb="['Yönetim' => route('management.index')]"
        :description="__('Dört ayrı sıra var: ChatGPT, Gemini, Flow ve AI Mode (Google Arama). Bir sıraya eklenen resmi sadece o araç yapar; hepsi aynı anda çalışır. Flow\'da her resim için Enter\'a sen basarsın. Sayfa açıkken kendini yeniler.')">
        <x-slot:icon><path d="M12 3l1.9 4.6L18.5 9.5l-4.6 1.9L12 16l-1.9-4.6L5.5 9.5l4.6-1.9z" /><path d="M19 15l.8 2.2L22 18l-2.2.8L19 21l-.8-2.2L16 18l2.2-.8z" /></x-slot:icon>
        <a href="{{ url('/tripspoiler-chatgpt.user.js') }}" target="_blank" rel="noopener"
            class="inline-flex items-center gap-2 rounded-xl bg-emerald-600 px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-emerald-700"
            data-tip="{{ __('Açılan sayfada "Kur" ya da "Güncelle"ye bas. Aynı betik ChatGPT, Gemini, Flow ve AI Mode için çalışır.') }}">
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

        {{-- Sıralar, geniş ekranda iki bağımsız sütun (canlı, tarayıcıdaki sıradan): image-center.js doldurur --}}
        <div class="grid gap-4 lg:flex lg:items-start" data-ic-lanes></div>

        {{-- Gün seçimi: tarih kutusu + önceki / sonraki gün + son 14 gün şeridi (hangi gün ne kadar üretti) --}}
        @php
            $prev = $day->copy()->subDay()->toDateString();
            $next = $day->copy()->addDay();
            $maxDay = max(1, (int) $days->max(fn ($d) => $d['chatgpt'] + $d['gemini'] + ($d['flow'] ?? 0) + ($d['aimode'] ?? 0)));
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
                        @php($total = $d['chatgpt'] + $d['gemini'] + ($d['flow'] ?? 0) + ($d['aimode'] ?? 0))
                        <a href="{{ route('image-center.index', ['gun' => $d['date']]) }}"
                            data-tip="{{ __(':date · ChatGPT :c · Gemini :g · Flow :f · AI Mode :a · sorunlu :p', ['date' => $date->translatedFormat('j F l'), 'c' => $d['chatgpt'], 'g' => $d['gemini'], 'f' => $d['flow'] ?? 0, 'a' => $d['aimode'] ?? 0, 'p' => $d['problems']]) }}"
                            @class(['flex flex-col items-center gap-1 rounded-xl px-1 pb-1.5 pt-2 transition', 'bg-brand-900 text-white shadow-sm' => $selected, 'hover:bg-slate-100' => !$selected])>
                            <span class="flex h-14 w-full max-w-7 flex-col-reverse overflow-hidden rounded-md {{ $selected ? 'bg-white/15' : 'bg-slate-100' }}">
                                <span class="w-full bg-emerald-500" style="height: {{ round($d['chatgpt'] / $maxDay * 100) }}%"></span>
                                <span class="w-full bg-blue-500" style="height: {{ round($d['gemini'] / $maxDay * 100) }}%"></span>
                                <span class="w-full bg-violet-500" style="height: {{ round(($d['flow'] ?? 0) / $maxDay * 100) }}%"></span>
                                <span class="w-full bg-cyan-500" style="height: {{ round(($d['aimode'] ?? 0) / $maxDay * 100) }}%"></span>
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
                    <span class="inline-flex items-center gap-1.5"><span class="size-2.5 rounded-sm bg-cyan-500"></span>AI Mode</span>
                </p>
            @endif
        </x-admin.card>

        {{-- Seçilen günün sayıları (sunucudaki kayıtlar) --}}
        <div data-live="image-center-stats" class="grid gap-4 md:grid-cols-2 2xl:grid-cols-4">
            @foreach ($engines as $engine => $name)
                @php($dayCounts = $today[$engine] ?? collect())
                @php($wk = $week[$engine] ?? collect())
                <x-admin.card class="p-5">
                    <div class="flex items-center gap-3">
                        <span class="grid size-9 place-items-center rounded-xl bg-gradient-to-br text-white shadow-sm {{ $engineTone[$engine] }}">
                            <svg class="size-4" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="{{ $engineLogo[$engine] }}"/></svg>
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
                                    <td class="whitespace-nowrap px-3 py-2">
                                        <span class="rounded-md px-1.5 py-0.5 text-[11px] font-semibold ring-1 {{ $info[1] }}">{{ __($info[0]) }}</span>
                                        @if ($target['site'] ?? null)
                                            <a href="{{ $target['site'] }}" target="_blank" rel="noopener" data-tip="{{ __('Sitede göründüğü sayfayı aç') }}"
                                                class="ml-1.5 inline-flex items-center gap-1 rounded-md bg-brand-900 px-2 py-0.5 align-middle text-[11px] font-semibold text-white transition hover:bg-brand-700">
                                                <svg class="size-3" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9" /><path d="M3 12h18M12 3a14 14 0 0 1 0 18M12 3a14 14 0 0 0 0 18" /></svg>
                                                {{ __('Sitede gör') }}
                                            </a>
                                        @endif
                                    </td>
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
