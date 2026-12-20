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
    $engineTone = ['chatgpt' => 'from-emerald-500 to-emerald-700', 'gemini' => 'from-blue-500 to-indigo-600'];
@endphp

@section('header')
    <x-admin.page-header :title="__('Resim üretim merkezi')" :breadcrumb="['Yönetim' => route('management.index')]"
        :description="__('ChatGPT ve Gemini ile resim üretimi: iki araç aynı anda, her biri kendi içinde tek tek çalışır. Sayfa açıkken kendini yeniler.')">
        <x-slot:icon><path d="M12 3l1.9 4.6L18.5 9.5l-4.6 1.9L12 16l-1.9-4.6L5.5 9.5l4.6-1.9z" /><path d="M19 15l.8 2.2L22 18l-2.2.8L19 21l-.8-2.2L16 18l2.2-.8z" /></x-slot:icon>
        <a href="{{ url('/tripspoiler-chatgpt.user.js') }}" target="_blank" rel="noopener"
            class="inline-flex items-center gap-2 rounded-xl bg-emerald-600 px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-emerald-700"
            data-tip="{{ __('Açılan sayfada "Kur" ya da "Güncelle"ye bas. Aynı betik hem ChatGPT hem Gemini için çalışır.') }}">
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

        {{-- Araçlar: ChatGPT sırası / Gemini sırası (canlı, tarayıcıdaki sıradan) --}}
        <div>
            <div class="mb-3 flex flex-wrap items-center justify-between gap-3">
                <h2 class="text-sm font-semibold text-slate-900">{{ __('Araçlar') }}</h2>
                <p class="text-xs text-slate-500">{{ __('Karta basınca o araç açılır / kapanır. İkisi açıksa aynı anda iki resim yapılır.') }}</p>
            </div>
            <div class="grid gap-4 md:grid-cols-2" data-ic-lanes></div>
        </div>

        {{-- Sayılar (sunucudaki kayıtlar) --}}
        <div data-live="image-center-stats" class="grid gap-4 md:grid-cols-2">
            @foreach ($engines as $engine => $name)
                @php($day = $today[$engine] ?? collect())
                @php($wk = $week[$engine] ?? collect())
                <x-admin.card class="p-5">
                    <div class="flex items-center gap-3">
                        <span class="grid size-9 place-items-center rounded-xl bg-gradient-to-br text-white shadow-sm {{ $engineTone[$engine] }}">
                            <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">{!! $engine === 'gemini' ? '<path d="M12 2c.6 5.4 4.6 9.4 10 10-5.4.6-9.4 4.6-10 10-.6-5.4-4.6-9.4-10-10 5.4-.6 9.4-4.6 10-10z"/>' : '<path d="M12 3l1.9 4.6L18.5 9.5l-4.6 1.9L12 16l-1.9-4.6L5.5 9.5l4.6-1.9z"/>' !!}</svg>
                        </span>
                        <h3 class="text-sm font-semibold text-slate-900">{{ $name }} · {{ __('bugün') }}</h3>
                    </div>
                    <div class="mt-4 grid grid-cols-4 gap-3 text-center">
                        @foreach (['saved' => 'text-emerald-700', 'error' => 'text-red-700', 'stuck' => 'text-amber-700', 'limit' => 'text-orange-700'] as $status => $color)
                            <div class="rounded-xl bg-white px-2 py-3 ring-1 ring-slate-200">
                                <p class="text-2xl font-semibold tabular-nums {{ ($day[$status] ?? 0) ? $color : 'text-slate-300' }}">{{ $day[$status] ?? 0 }}</p>
                                <p class="mt-0.5 text-[11px] font-medium text-slate-500">{{ __($statusInfo[$status][0]) }}</p>
                            </div>
                        @endforeach
                    </div>
                    <p class="mt-3 text-xs text-slate-500">{{ __('Son 7 gün: :saved resim, :errors hata / takılma', ['saved' => $wk['saved'] ?? 0, 'errors' => ($wk['error'] ?? 0) + ($wk['stuck'] ?? 0) + ($wk['limit'] ?? 0)]) }}</p>
                </x-admin.card>
            @endforeach
        </div>

        {{-- Sıra (canlı): image-center.js doldurur --}}
        <x-admin.card class="overflow-hidden">
            <div class="flex flex-wrap items-center justify-between gap-3 px-6 pb-3 pt-6">
                <div>
                    <h2 class="text-sm font-semibold text-slate-900">{{ __('Sıra') }}</h2>
                    <p class="mt-0.5 text-xs text-slate-500">{{ __('Üretilenler en üstte, sonra sıradakiler. Bir resmi öne alabilir ya da sıradan çıkarabilirsin.') }}</p>
                </div>
                <div class="flex items-center gap-2" data-ic-actions></div>
            </div>
            <div data-ic-queue></div>
        </x-admin.card>

        {{-- Son işler (sunucudaki kayıtlar) --}}
        <x-admin.card class="overflow-hidden" data-live="image-center-logs">
            <div class="px-6 pb-3 pt-6">
                <h2 class="text-sm font-semibold text-slate-900">{{ __('Son işler') }}</h2>
                <p class="mt-0.5 text-xs text-slate-500">{{ __('Kaydedilen resimler ve hata veren / takılan denemeler (son 100).') }}</p>
            </div>
            @if ($logs->isEmpty())
                <p class="px-6 pb-6 text-sm text-slate-500">{{ __('Henüz kayıt yok. Betik resim kaydettikçe ya da hata verdikçe burada görünür.') }}</p>
            @else
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-sm">
                        <thead class="border-y border-slate-200 bg-slate-50 text-xs font-semibold uppercase tracking-wide text-slate-500">
                            <tr>
                                <th class="px-6 py-2.5">{{ __('Saat') }}</th>
                                <th class="px-3 py-2.5">{{ __('Araç') }}</th>
                                <th class="px-3 py-2.5">{{ __('Durum') }}</th>
                                <th class="px-3 py-2.5">{{ __('Ne için') }}</th>
                                <th class="px-6 py-2.5">{{ __('Açıklama') }}</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @foreach ($logs as $log)
                                @php($info = $statusInfo[$log->status] ?? [$log->status, 'bg-slate-50 text-slate-700 ring-slate-200'])
                                <tr class="align-top">
                                    <td class="whitespace-nowrap px-6 py-2.5 tabular-nums text-slate-500" title="{{ \Illuminate\Support\Carbon::parse($log->created_at)->format('d.m.Y H:i:s') }}">{{ \Illuminate\Support\Carbon::parse($log->created_at)->isToday() ? \Illuminate\Support\Carbon::parse($log->created_at)->format('H:i') : \Illuminate\Support\Carbon::parse($log->created_at)->format('d.m H:i') }}</td>
                                    <td class="whitespace-nowrap px-3 py-2.5 font-medium {{ $log->engine === 'gemini' ? 'text-blue-700' : 'text-emerald-700' }}">{{ $engines[$log->engine] ?? $log->engine }}</td>
                                    <td class="whitespace-nowrap px-3 py-2.5"><span class="rounded-md px-1.5 py-0.5 text-[11px] font-semibold ring-1 {{ $info[1] }}">{{ __($info[0]) }}</span></td>
                                    <td class="px-3 py-2.5 text-slate-800"><span class="text-xs text-slate-400">{{ __($typeNames[$log->type] ?? $log->type) }} ·</span> {{ $log->title ?: '#' . $log->model_id }}</td>
                                    <td class="max-w-md px-6 py-2.5 text-xs text-slate-500">{{ \Illuminate\Support\Str::limit((string) $log->message, 220) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-admin.card>
    </div>
@endsection
