@extends('layouts.admin')

@section('title', __('Yapay zekâ'))

@php
    use App\Support\AiAssistants;
    $fmt = fn ($n) => number_format((int) $n, 0, ',', '.');
    $kindTones = ['user' => 'bg-emerald-500', 'search' => 'bg-sky-500', 'train' => 'bg-violet-500'];
    $maxDay = max(1, $daily->max('total'));
    $maxAssistant = max(1, $referrals['assistants']->max('visitors') ?? 1);
    $cards = [
        ['label' => 'Yapay zekâ okuması', 'hint' => 'Botların açtığı sayfa', 'value' => $totals['hits'], 'tile' => 'bg-gradient-to-br from-fuchsia-500 to-violet-600',
            'icon' => '<path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12Z" /><circle cx="12" cy="12" r="3" />'],
        ['label' => 'Soru üzerine okuma', 'hint' => 'Biri sordu, asistan o an okudu', 'value' => $totals['user'], 'tile' => 'bg-emerald-500',
            'icon' => '<path d="M21 12a8 8 0 0 1-11.6 7.1L4 20l1-4.6A8 8 0 1 1 21 12Z" /><path d="M9.5 9.5a2.5 2.5 0 1 1 3.5 2.3c-.6.3-1 .8-1 1.5M12 16h.01" />'],
        ['label' => 'Okunan farklı sayfa', 'hint' => 'En az bir botun açtığı adres', 'value' => $totals['pages'], 'tile' => 'bg-sky-500',
            'icon' => '<path d="M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V8Z" /><path d="M14 3v5h5M9 13h6M9 17h4" />'],
        ['label' => 'Asistandan gelen kişi', 'hint' => $fmt($referrals['clicks']) . ' ' . __('partner tıklaması'), 'value' => $referrals['visitors'], 'tile' => 'bg-gradient-to-br from-amber-400 to-orange-500',
            'icon' => '<circle cx="9" cy="8" r="3.5" /><path d="M2.5 20c.8-3.4 3.4-5.5 6.5-5.5s5.7 2.1 6.5 5.5M16 4.6a3.5 3.5 0 0 1 0 6.8M18 14.8c1.9.8 3.1 2.6 3.5 5.2" />'],
    ];
@endphp

@section('header')
    <x-admin.page-header :title="__('Yapay zekâ')" :breadcrumb="['Analitik' => route('analytics.index')]"
        description="{{ $ai->start->locale(app()->getLocale())->translatedFormat('d F') }} – {{ $ai->end->locale(app()->getLocale())->translatedFormat('d F Y') }} · {{ __('ChatGPT, Claude, Perplexity, Gemini… sitemizi okuyor mu, ziyaretçi gönderiyor mu') }}">
        <x-slot:icon><path d="M12 3v3M12 18v3M3 12h3M18 12h3" /><rect x="7" y="7" width="10" height="10" rx="2.5" /><path d="M10 10.5h.01M14 10.5h.01M10 14h4" /></x-slot:icon>
        <div class="flex flex-wrap items-center gap-2">
            <div class="inline-flex h-10 items-center rounded-xl bg-slate-100 p-1 ring-1 ring-slate-200" role="group" aria-label="{{ __('Dönem') }}">
                @foreach (\App\Services\AiVisibility::RANGES as $range => $label)
                    <a href="{{ route('ai-visibility.index', $range !== 7 ? ['range' => $range] : []) }}" @if ($range === $days) aria-current="true" @endif
                        @class(['block rounded-lg px-3 py-1.5 text-xs font-semibold transition', 'bg-white text-fuchsia-700 shadow-sm' => $range === $days, 'text-slate-500 hover:text-slate-900' => $range !== $days])>{{ __($label) }}</a>
                @endforeach
            </div>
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
            {{ __('Yapay zekâ tarayıcı kaydı henüz başlamadı: panelde veritabanı güncellemesi (migrate) yapılınca site kaydetmeye başlar. Asistanlardan gelen ziyaretçiler aşağıda yine görünür.') }}
        </div>
    @endunless

    {{-- KARTLAR --}}
    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4" data-live="ai-cards">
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

    {{-- GÜN GÜN OKUMA (tür tür üst üste) --}}
    @if ($days > 1)
        <x-admin.card class="mt-5 p-6" data-live="ai-daily">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <h2 class="text-sm font-semibold text-slate-900">{{ __('Gün gün yapay zekâ okuması') }}</h2>
                <div class="flex flex-wrap items-center gap-3 text-xs text-slate-500">
                    @foreach (AiAssistants::KINDS as $kind => [$name, $hint])
                        <span class="inline-flex items-center gap-1.5" title="{{ __($hint) }}"><span class="size-2.5 rounded-sm {{ $kindTones[$kind] }}"></span>{{ __($name) }}</span>
                    @endforeach
                </div>
            </div>
            <div class="mt-5 flex h-40 items-end gap-1">
                @foreach ($daily as $d)
                    <div class="flex h-full min-w-0 flex-1 flex-col justify-end" title="{{ $d->day->locale(app()->getLocale())->translatedFormat('j F') }}: {{ $fmt($d->total) }} {{ __('okuma') }}">
                        @foreach (['train', 'search', 'user'] as $kind)
                            @if ($d->kinds[$kind] > 0)
                                <div class="w-full first:rounded-t {{ $kindTones[$kind] }}" style="height: {{ max(2, round($d->kinds[$kind] / $maxDay * 100, 1)) }}%"></div>
                            @endif
                        @endforeach
                    </div>
                @endforeach
            </div>
            <div class="mt-2 flex justify-between text-[11px] text-slate-400">
                <span>{{ $ai->start->locale(app()->getLocale())->translatedFormat('j M') }}</span>
                <span>{{ $ai->end->locale(app()->getLocale())->translatedFormat('j M') }}</span>
            </div>
        </x-admin.card>
    @endif

    <div class="mt-5 grid gap-5 xl:grid-cols-2">
        {{-- BOTLAR --}}
        <x-admin.card class="overflow-hidden" data-live="ai-bots">
            <div class="flex items-center gap-3 bg-gradient-to-r from-fuchsia-50/80 via-white to-violet-50/60 px-6 pb-4 pt-6">
                <span class="grid size-10 place-items-center rounded-xl bg-gradient-to-br from-fuchsia-500 to-violet-600 text-white shadow-sm">
                    <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3v3M12 18v3M3 12h3M18 12h3" /><rect x="7" y="7" width="10" height="10" rx="2.5" /></svg>
                </span>
                <div>
                    <h2 class="text-sm font-semibold text-slate-900">{{ __('Hangi yapay zekâ okuyor') }}</h2>
                    <p class="text-xs text-slate-500">{{ __('Bot başına okunan sayfa · "Soru üzerine" en değerlisi: biri asistana sormuş') }}</p>
                </div>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead class="border-y border-fuchsia-100 bg-fuchsia-50/40 text-xs font-semibold text-fuchsia-900/60">
                        <tr>
                            <th class="px-6 py-3 font-medium">{{ __('Bot') }}</th>
                            <th class="px-6 py-3 font-medium">{{ __('Ne için') }}</th>
                            <th class="px-6 py-3 text-right font-medium">{{ __('Okuma') }}</th>
                            <th class="px-6 py-3 text-right font-medium">{{ __('Sayfa') }}</th>
                            <th class="px-6 py-3 text-right font-medium">{{ __('Son') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse ($bots as $bot)
                            @php [$kindName, $kindHint, $kindTone] = AiAssistants::KINDS[$bot->kind]; @endphp
                            <tr class="transition hover:bg-fuchsia-50/40">
                                <td class="px-6 py-3">
                                    <p class="font-semibold text-slate-900">{{ $bot->bot }}</p>
                                    <p class="text-xs text-slate-500">{{ $bot->company }}</p>
                                </td>
                                <td class="px-6 py-3"><span class="whitespace-nowrap rounded-md px-1.5 py-0.5 text-[11px] font-semibold ring-1 {{ $kindTone }}" title="{{ __($kindHint) }}">{{ __($kindName) }}</span></td>
                                <td class="px-6 py-3 text-right font-semibold tabular-nums text-slate-900">{{ $fmt($bot->hits) }}</td>
                                <td class="px-6 py-3 text-right tabular-nums text-slate-600">{{ $fmt($bot->pages) }}</td>
                                <td class="whitespace-nowrap px-6 py-3 text-right text-xs text-slate-500" title="{{ $bot->last_at?->format('d.m.Y H:i') }}">{{ $bot->last_at?->locale(app()->getLocale())->diffForHumans(short: true) ?? '—' }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="px-6 py-10 text-center text-slate-400">{{ __('Bu dönemde yapay zekâ tarayıcısı görülmedi.') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </x-admin.card>

        {{-- ASİSTANLARDAN GELENLER --}}
        <x-admin.card class="p-6" data-live="ai-assistants">
            <h2 class="flex items-center gap-2.5 text-sm font-semibold text-slate-900">
                <span class="grid size-8 place-items-center rounded-lg bg-amber-50 text-amber-600">
                    <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 12h10M10 6l6 6-6 6M20 4v16" /></svg>
                </span>
                {{ __('Asistanların gönderdiği ziyaretçiler') }}
            </h2>
            <p class="mt-1 text-xs text-slate-500">{{ __('Cevaptaki bağlantıya tıklayıp siteye gelenler ve bu kişilerin partner tıklamaları') }}</p>
            @if ($referrals['assistants']->isEmpty())
                <p class="mt-6 text-sm text-slate-400">{{ __('Bu dönemde yapay zekâ asistanından gelen ziyaretçi yok.') }}</p>
            @else
                <ul class="mt-5 space-y-4">
                    @foreach ($referrals['assistants'] as $row)
                        <li>
                            <div class="flex items-baseline justify-between gap-3 text-sm">
                                <span class="inline-flex items-center gap-2 font-medium text-slate-800"><span class="size-2.5 rounded-full {{ AiAssistants::tone($row->name) }}"></span>{{ $row->name }}</span>
                                <span class="shrink-0 tabular-nums text-slate-500">
                                    <span class="font-semibold text-slate-900">{{ $fmt($row->visitors) }}</span> {{ __('kişi') }} · {{ $fmt($row->sessions) }} {{ __('oturum') }}
                                    · <span @class(['font-semibold', 'text-amber-700' => $row->clicks > 0])>{{ $fmt($row->clicks) }}</span> {{ __('tıklama') }}
                                </span>
                            </div>
                            <div class="mt-1.5 h-2 rounded-full bg-slate-100">
                                <div class="h-2 rounded-full {{ AiAssistants::tone($row->name) }}" style="width: {{ max(2, round($row->visitors / $maxAssistant * 100, 1)) }}%"></div>
                            </div>
                        </li>
                    @endforeach
                </ul>
            @endif
        </x-admin.card>
    </div>

    {{-- EN ÇOK OKUNAN SAYFALAR --}}
    <x-admin.card class="mt-5 overflow-hidden" data-live="ai-pages">
        <div class="flex items-center gap-3 bg-gradient-to-r from-sky-50/80 via-white to-fuchsia-50/60 px-6 pb-4 pt-6">
            <span class="grid size-10 place-items-center rounded-xl bg-gradient-to-br from-sky-500 to-indigo-500 text-white shadow-sm">
                <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V8Z" /><path d="M14 3v5h5M9 13h6M9 17h4" /></svg>
            </span>
            <div>
                <h2 class="text-sm font-semibold text-slate-900">{{ __('Yapay zekânın en çok okuduğu sayfalar') }}</h2>
                <p class="text-xs text-slate-500">{{ __('Asistanlar cevap yazarken bu sayfalardan bilgi alıyor') }}</p>
            </div>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-left text-sm">
                <thead class="border-y border-sky-100 bg-sky-50/40 text-xs font-semibold text-sky-900/60">
                    <tr>
                        <th class="px-6 py-3 font-medium">{{ __('Sayfa') }}</th>
                        <th class="px-6 py-3 font-medium">{{ __('Botlar') }}</th>
                        <th class="px-6 py-3 text-right font-medium">{{ __('Okuma') }}</th>
                        <th class="px-6 py-3 text-right font-medium">{{ __('Son') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($pages as $page)
                        <tr class="transition hover:bg-sky-50/40">
                            <td class="max-w-md px-6 py-3">
                                <div class="flex items-center gap-2.5">
                                    <x-admin.site-link :path="$page->path" />
                                    <span class="truncate font-medium text-slate-800" title="{{ $page->path }}">{{ $page->path }}</span>
                                </div>
                            </td>
                            <td class="px-6 py-3">
                                <div class="flex flex-wrap gap-1">
                                    @foreach ($page->bots->take(4) as $b)
                                        <span class="whitespace-nowrap rounded-md bg-slate-100 px-1.5 py-0.5 text-[11px] font-medium text-slate-600">{{ $b->bot }} · {{ $fmt($b->hits) }}</span>
                                    @endforeach
                                    @if ($page->bots->count() > 4)
                                        <span class="text-[11px] text-slate-400">+{{ $page->bots->count() - 4 }}</span>
                                    @endif
                                </div>
                            </td>
                            <td class="px-6 py-3 text-right"><span class="rounded-full bg-fuchsia-100 px-2.5 py-0.5 font-bold tabular-nums text-fuchsia-800">{{ $fmt($page->hits) }}</span></td>
                            <td class="whitespace-nowrap px-6 py-3 text-right text-xs text-slate-500">{{ $page->last_at?->locale(app()->getLocale())->diffForHumans(short: true) ?? '—' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="px-6 py-10 text-center text-slate-400">{{ __('Bu dönemde veri yok.') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </x-admin.card>

    {{-- SON GELENLER --}}
    <x-admin.card class="mt-5 overflow-hidden" data-live="ai-recent">
        <div class="flex items-center gap-3 bg-gradient-to-r from-amber-50/80 via-white to-emerald-50/60 px-6 pb-4 pt-6">
            <span class="grid size-10 place-items-center rounded-xl bg-gradient-to-br from-amber-400 to-orange-500 text-white shadow-sm">
                <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9" /><path d="M12 7v5l3 2" /></svg>
            </span>
            <div>
                <h2 class="text-sm font-semibold text-slate-900">{{ __('Asistandan son gelenler') }}</h2>
                <p class="text-xs text-slate-500">{{ __('Satıra tıkla: kişinin bütün gezintisi') }}</p>
            </div>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-left text-sm">
                <thead class="border-y border-amber-100 bg-amber-50/40 text-xs font-semibold text-amber-900/60">
                    <tr>
                        <th class="px-6 py-3 font-medium">{{ __('Zaman') }}</th>
                        <th class="px-6 py-3 font-medium">{{ __('Asistan') }}</th>
                        <th class="px-6 py-3 font-medium">{{ __('Giriş sayfası') }}</th>
                        <th class="px-6 py-3 font-medium">{{ __('Ülke') }}</th>
                        <th class="px-6 py-3 text-right font-medium">{{ __('Partner tıklama') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($referrals['recent'] as $v)
                        <tr class="cursor-pointer transition hover:bg-amber-50/50" onclick="location.href='{{ route('analytics.visitor', $v->who) }}'">
                            <td class="whitespace-nowrap px-6 py-3 text-xs text-slate-500" title="{{ $v->created_at->format('d.m.Y H:i') }}">{{ $v->created_at->locale(app()->getLocale())->translatedFormat('j M H:i') }}</td>
                            <td class="px-6 py-3"><span class="inline-flex items-center gap-1.5 font-medium text-slate-800"><span class="size-2 rounded-full {{ AiAssistants::tone($v->assistant) }}"></span>{{ $v->assistant }}</span></td>
                            <td class="max-w-xs px-6 py-3"><a href="{{ route('analytics.visitor', $v->who) }}" class="block truncate text-slate-700 hover:text-brand-900 hover:underline" title="{{ $v->path }}">{{ $v->path }}</a></td>
                            <td class="whitespace-nowrap px-6 py-3 text-slate-600">{{ \App\Services\Analytics::flag($v->country) }} {{ $v->country ?? '—' }}</td>
                            <td class="px-6 py-3 text-right">
                                @if ($v->clicks)
                                    <span class="rounded-full bg-amber-100 px-2.5 py-0.5 font-bold tabular-nums text-amber-800">{{ $fmt($v->clicks) }}</span>
                                @else
                                    <span class="text-slate-400">—</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="px-6 py-10 text-center text-slate-400">{{ __('Bu dönemde yapay zekâ asistanından gelen ziyaretçi yok.') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </x-admin.card>

    <p class="mt-5 text-xs leading-relaxed text-slate-500">
        {{ __('Botlar JavaScript çalıştırmadığı için normal ziyaretçi sayısına girmez; site onları ayrıca sayar (günlük toplam, :days gün saklanır). Eğitim botları (GPTBot, ClaudeBot…) markamızı öğrenir, arama botları cevapta kaynak gösterir, "soru üzerine" okumalar biri o an asistana sorduğunda olur. Google Gemini ve Apple, Googlebot / Applebot ile okur; ayrı görünmeyebilir.', ['days' => \App\Services\AiVisibility::KEEP_DAYS]) }}
    </p>
@endsection

@push('scripts')
    <script>
        // Sayılar sayfa yenilemeden güncellensin: dakikada bir (sekme açıkken) yalnızca data-live bölgeleri değişir
        setInterval(() => { if (!document.hidden) window.liveRefresh?.(); }, 60000);
    </script>
@endpush
