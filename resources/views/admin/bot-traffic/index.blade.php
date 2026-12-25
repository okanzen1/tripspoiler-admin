@extends('layouts.admin')

@section('title', __('Robotlar'))

@php
    use App\Services\BotTrafficStats;
    $fmt = fn ($n) => number_format((int) $n, 0, ',', '.');
    $ago = fn ($d) => $d?->locale(app()->getLocale())->diffForHumans(short: true) ?? '—';
    $maxHour = max(1, $timeline->max('total'));
    $icons = [
        'search' => '<circle cx="10.5" cy="10.5" r="6.5" /><path d="m20 20-4.8-4.8" />',
        'ai' => '<path d="M12 3v3M12 18v3M3 12h3M18 12h3" /><rect x="7" y="7" width="10" height="10" rx="2.5" /><path d="M10 10.5h.01M14 10.5h.01M10 14h4" />',
        'social' => '<circle cx="18" cy="5" r="3" /><circle cx="6" cy="12" r="3" /><circle cx="18" cy="19" r="3" /><path d="m8.6 13.5 6.8 4M15.4 6.5l-6.8 4" />',
        'seo' => '<path d="M3 3v18h18" /><path d="m7 14 4-4 3 3 5-6" />',
        'other' => '<rect x="5" y="8" width="14" height="11" rx="3" /><path d="M12 4v4M9 13h.01M15 13h.01M10 16h4" />',
    ];
    $tiles = ['search' => 'bg-sky-500', 'ai' => 'bg-gradient-to-br from-fuchsia-500 to-violet-600', 'social' => 'bg-gradient-to-br from-rose-500 to-pink-500', 'seo' => 'bg-gradient-to-br from-amber-400 to-orange-500', 'other' => 'bg-slate-500'];
@endphp

@section('header')
    <x-admin.page-header :title="__('Robotlar')" :breadcrumb="['Analitik' => route('analytics.index')]"
        description="{{ $stats->start->locale(app()->getLocale())->translatedFormat('d F') }} – {{ $stats->end->locale(app()->getLocale())->translatedFormat('d F Y') }} · {{ __('Googlebot, Bingbot, yapay zekâ, sosyal medya ve SEO robotları hangi sayfalarımızı okuyor') }}">
        <x-slot:icon><rect x="5" y="8" width="14" height="11" rx="3" /><path d="M12 4v4M9 13h.01M15 13h.01M10 16h4M2 13v2M22 13v2" /></x-slot:icon>
        <div class="flex flex-wrap items-center gap-2">
            <div class="inline-flex h-10 items-center rounded-xl bg-slate-100 p-1 ring-1 ring-slate-200" role="group" aria-label="{{ __('Dönem') }}">
                @foreach (BotTrafficStats::RANGES as $range => $label)
                    <a href="{{ route('bot-traffic.index', $range !== 7 ? ['range' => $range] : []) }}" @if ($range === $days) aria-current="true" @endif
                        @class(['block rounded-lg px-3 py-1.5 text-xs font-semibold transition', 'bg-white text-sky-700 shadow-sm' => $range === $days, 'text-slate-500 hover:text-slate-900' => $range !== $days])>{{ __($label) }}</a>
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
    {{-- Bu sayılar trafiğe eklenmez --}}
    <div class="mb-5 flex items-start gap-3 rounded-2xl bg-gradient-to-r from-sky-50 to-indigo-50 px-5 py-4 text-sm text-sky-900 ring-1 ring-sky-200">
        <span class="grid size-9 shrink-0 place-items-center rounded-xl bg-gradient-to-br from-sky-500 to-indigo-600 text-white shadow-sm">
            <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9" /><path d="M12 8h.01M11 12h1v4h1" /></svg>
        </span>
        <div>
            <p class="font-semibold">{{ __('Bu sayılar trafiğe eklenmez.') }}</p>
            <p class="mt-0.5 text-sky-800/80">{{ __('Ziyaretçi, sayfa görüntüleme ve tıklama oranı yalnızca gerçek kişilerden gelir. Burada yalnızca robotların okuduğu sayfalar ayrı gösterilir; site 10 dakikada bir işler.') }}</p>
        </div>
    </div>

    @unless ($ready)
        <div class="mb-6 rounded-2xl border border-amber-200 bg-amber-50 px-5 py-4 text-sm text-amber-900">
            {{ __('Robot kaydı henüz başlamadı: panelde veritabanı güncellemesi (migrate) yapılınca site biriktirdiği kayıtları 10 dakika içinde buraya işler.') }}
        </div>
    @endunless

    {{-- KARTLAR: tür başına bugün / 7 / 30 gün --}}
    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-5" data-live="bot-cards">
        @foreach (BotTrafficStats::FAMILIES as $family => [$name, $hint])
            <x-admin.card class="p-5">
                <div class="flex items-start justify-between gap-3">
                    <div class="min-w-0">
                        <p class="text-sm font-medium text-slate-500" title="{{ __($hint) }}">{{ __($name) }}</p>
                        <p class="mt-2 text-3xl font-semibold tabular-nums text-slate-900">{{ $fmt($totals[1][$family]) }}</p>
                        <p class="mt-1 text-xs text-slate-500">{{ __('bugün') }}</p>
                    </div>
                    <span class="grid size-10 shrink-0 place-items-center rounded-xl text-white shadow-sm {{ $tiles[$family] }}">
                        <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">{!! $icons[$family] !!}</svg>
                    </span>
                </div>
                <dl class="mt-4 grid grid-cols-2 gap-2 border-t border-slate-100 pt-3 text-xs">
                    <div><dt class="text-slate-400">{{ __('7 gün') }}</dt><dd class="font-semibold tabular-nums text-slate-700">{{ $fmt($totals[7][$family]) }}</dd></div>
                    <div><dt class="text-slate-400">{{ __('30 gün') }}</dt><dd class="font-semibold tabular-nums text-slate-700">{{ $fmt($totals[30][$family]) }}</dd></div>
                </dl>
            </x-admin.card>
        @endforeach
    </div>

    {{-- SAAT SAAT (son 48 saat, tür tür üst üste) --}}
    <x-admin.card class="mt-5 p-6" data-live="bot-timeline">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h2 class="text-sm font-semibold text-slate-900">{{ __('Son :h saat, saat saat robot isteği', ['h' => BotTrafficStats::TIMELINE_HOURS]) }}</h2>
                <p class="text-xs text-slate-500">{{ __('Toplam :n istek', ['n' => $fmt($timeline->sum('total'))]) }}</p>
            </div>
            <div class="flex flex-wrap items-center gap-3 text-xs text-slate-500">
                @foreach (BotTrafficStats::FAMILIES as [$name, $hint, $bar])
                    <span class="inline-flex items-center gap-1.5" title="{{ __($hint) }}"><span class="size-2.5 rounded-sm {{ $bar }}"></span>{{ __($name) }}</span>
                @endforeach
            </div>
        </div>
        <div class="mt-5 flex h-40 items-end gap-px">
            @foreach ($timeline as $h)
                <div class="flex h-full min-w-0 flex-1 flex-col justify-end" title="{{ $h->hour->locale(app()->getLocale())->translatedFormat('j M H:00') }}: {{ $fmt($h->total) }} {{ __('istek') }}">
                    @foreach (array_reverse(array_keys(BotTrafficStats::FAMILIES)) as $family)
                        @if ($h->families[$family] > 0)
                            <div class="w-full first:rounded-t-sm {{ BotTrafficStats::FAMILIES[$family][2] }}" style="height: {{ max(2, round($h->families[$family] / $maxHour * 100, 1)) }}%"></div>
                        @endif
                    @endforeach
                </div>
            @endforeach
        </div>
        <div class="mt-2 flex justify-between text-[11px] text-slate-400">
            <span>{{ $timeline->first()?->hour->locale(app()->getLocale())->translatedFormat('j M H:00') }}</span>
            <span>{{ $timeline->last()?->hour->locale(app()->getLocale())->translatedFormat('j M H:00') }}</span>
        </div>
    </x-admin.card>

    {{-- BOT BAŞINA --}}
    <x-admin.card class="mt-5 overflow-hidden" data-live="bot-table">
        <div class="flex items-center gap-3 bg-gradient-to-r from-sky-50/80 via-white to-indigo-50/60 px-6 pb-4 pt-6">
            <span class="grid size-10 place-items-center rounded-xl bg-gradient-to-br from-sky-500 to-indigo-600 text-white shadow-sm">
                <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">{!! $icons['other'] !!}</svg>
            </span>
            <div>
                <h2 class="text-sm font-semibold text-slate-900">{{ __('Hangi robot ne kadar okuyor') }}</h2>
                <p class="text-xs text-slate-500">{{ __('"Gerçek": kendini Googlebot / Bingbot diye tanıtanların DNS ile doğrulanan yüzdesi (düşükse sahte bot var)') }}</p>
            </div>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-left text-sm">
                <thead class="border-y border-sky-100 bg-sky-50/40 text-xs font-semibold text-sky-900/60">
                    <tr>
                        <th class="px-6 py-3 font-medium">{{ __('Robot') }}</th>
                        <th class="px-6 py-3 font-medium">{{ __('Tür') }}</th>
                        <th class="px-6 py-3 text-right font-medium">{{ __('İstek') }}</th>
                        <th class="px-6 py-3 text-right font-medium">{{ __('Farklı sayfa') }}</th>
                        <th class="px-6 py-3 text-right font-medium">{{ __('Gerçek') }}</th>
                        <th class="px-6 py-3 text-right font-medium">{{ __('4xx / 5xx') }}</th>
                        <th class="px-6 py-3 text-right font-medium">{{ __('Ort. süre') }}</th>
                        <th class="px-6 py-3 text-right font-medium">{{ __('Son') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($bots as $bot)
                        @php [$familyName, $familyHint, , $badge] = BotTrafficStats::family($bot->family); @endphp
                        <tr class="transition hover:bg-sky-50/40">
                            <td class="px-6 py-3 font-semibold text-slate-900">{{ $bot->bot }}</td>
                            <td class="px-6 py-3"><span class="whitespace-nowrap rounded-md px-1.5 py-0.5 text-[11px] font-semibold ring-1 {{ $badge }}" title="{{ __($familyHint) }}">{{ __($familyName) }}</span></td>
                            <td class="px-6 py-3 text-right font-semibold tabular-nums text-slate-900">{{ $fmt($bot->hits) }}</td>
                            <td class="px-6 py-3 text-right tabular-nums text-slate-600">{{ $fmt($bot->pages) }}</td>
                            <td class="px-6 py-3 text-right tabular-nums" title="{{ __(':v doğrulandı · :f sahte', ['v' => $fmt($bot->verified), 'f' => $fmt($bot->fake)]) }}">
                                @if ($bot->verified_pct === null)
                                    <span class="text-slate-400">—</span>
                                @else
                                    <span @class(['rounded-full px-2 py-0.5 text-xs font-bold', 'bg-emerald-100 text-emerald-800' => $bot->verified_pct >= 90, 'bg-amber-100 text-amber-800' => $bot->verified_pct >= 50 && $bot->verified_pct < 90, 'bg-rose-100 text-rose-800' => $bot->verified_pct < 50])>%{{ $bot->verified_pct }}</span>
                                @endif
                            </td>
                            <td class="whitespace-nowrap px-6 py-3 text-right tabular-nums">
                                <span class="{{ $bot->s4xx ? 'font-semibold text-amber-700' : 'text-slate-400' }}">{{ $fmt($bot->s4xx) }}</span>
                                <span class="text-slate-300">/</span>
                                <span class="{{ $bot->s5xx ? 'font-semibold text-rose-700' : 'text-slate-400' }}">{{ $fmt($bot->s5xx) }}</span>
                            </td>
                            <td class="whitespace-nowrap px-6 py-3 text-right tabular-nums text-slate-600" title="{{ __('önbellekten: %:p', ['p' => $bot->cache_pct]) }}">{{ $fmt($bot->avg_ms) }} ms</td>
                            <td class="whitespace-nowrap px-6 py-3 text-right text-xs text-slate-500" title="{{ $bot->last_at?->format('d.m.Y H:i') }}">{{ $ago($bot->last_at) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="px-6 py-10 text-center text-slate-400">{{ __('Bu dönemde robot görülmedi.') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </x-admin.card>

    {{-- EN ÇOK OKUNAN SAYFALAR --}}
    <x-admin.card class="mt-5 overflow-hidden" data-live="bot-pages">
        <div class="flex items-center gap-3 bg-gradient-to-r from-emerald-50/80 via-white to-sky-50/60 px-6 pb-4 pt-6">
            <span class="grid size-10 place-items-center rounded-xl bg-gradient-to-br from-emerald-500 to-teal-600 text-white shadow-sm">
                <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V8Z" /><path d="M14 3v5h5M9 13h6M9 17h4" /></svg>
            </span>
            <div>
                <h2 class="text-sm font-semibold text-slate-900">{{ __('Robotların en çok okuduğu sayfalar') }}</h2>
                <p class="text-xs text-slate-500">{{ __('Hata sütunu: robota 4xx / 5xx dönen istek (Google bunları görür)') }}</p>
            </div>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-left text-sm">
                <thead class="border-y border-emerald-100 bg-emerald-50/40 text-xs font-semibold text-emerald-900/60">
                    <tr>
                        <th class="px-6 py-3 font-medium">{{ __('Sayfa') }}</th>
                        <th class="px-6 py-3 font-medium">{{ __('Robotlar') }}</th>
                        <th class="px-6 py-3 text-right font-medium">{{ __('Hata') }}</th>
                        <th class="px-6 py-3 text-right font-medium">{{ __('İstek') }}</th>
                        <th class="px-6 py-3 text-right font-medium">{{ __('Son') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($pages as $page)
                        <tr class="transition hover:bg-emerald-50/40">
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
                            <td class="px-6 py-3 text-right tabular-nums {{ $page->errors ? 'font-semibold text-rose-700' : 'text-slate-400' }}">{{ $fmt($page->errors) }}</td>
                            <td class="px-6 py-3 text-right"><span class="rounded-full bg-sky-100 px-2.5 py-0.5 font-bold tabular-nums text-sky-800">{{ $fmt($page->hits) }}</span></td>
                            <td class="whitespace-nowrap px-6 py-3 text-right text-xs text-slate-500">{{ $ago($page->last_at) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="px-6 py-10 text-center text-slate-400">{{ __('Bu dönemde veri yok.') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </x-admin.card>

    <p class="mt-5 text-xs leading-relaxed text-slate-500">
        {{ __('Robotlar JavaScript çalıştırmadığı için zaten normal ziyaretçi sayısına girmez; site sayfa isteklerini sunucuda ayrıca sayar (dosyalar, resimler, gömülü araçlar ve JSON hariç). IP saklanmaz: Googlebot / Bingbot olduğunu söyleyenler DNS ile kontrol edilir, yalnızca sonucu tutulur. Günlük kayıtlar :days gün, saatlik grafik :hours gün saklanır. Yapay zekâ ayrıntısı için Analitik › Yapay zekâ.', ['days' => BotTrafficStats::KEEP_DAYS, 'hours' => BotTrafficStats::HOURLY_KEEP_DAYS]) }}
    </p>
@endsection

@push('scripts')
    <script>
        // Sayılar sayfa yenilemeden güncellensin: dakikada bir (sekme açıkken) yalnızca data-live bölgeleri değişir
        setInterval(() => { if (!document.hidden) window.liveRefresh?.(); }, 60000);
    </script>
@endpush
