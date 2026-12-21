@extends('layouts.admin')

@section('title', 'Ziyaret')

@php
    use App\Services\Engagement;

    [$pType, $pName, $pLang] = Engagement::label($visit->path);
    $at = \Carbon\Carbon::parse($visit->created_at);
    $siteUrl = rtrim(config('site.url'), '/');
    $time = fn (?int $s) => $s === null ? '—' : sprintf('%d:%02d', intdiv($s, 60), $s % 60);
    $verdictTone = [
        'emerald' => 'bg-emerald-50 text-emerald-900 ring-emerald-200',
        'red' => 'bg-red-50 text-red-900 ring-red-200',
        'sky' => 'bg-sky-50 text-sky-900 ring-sky-200',
        'amber' => 'bg-amber-50 text-amber-900 ring-amber-200',
    ];
    $eventTone = [
        'arrive' => ['bg-sky-500', '→'],
        'click' => ['bg-violet-500', null],
        'partner' => ['bg-emerald-500', '€'],
        'rage' => ['bg-red-500', '!'],
        'dead' => ['bg-amber-500', '?'],
        'leave' => ['bg-slate-400', '×'],
    ];
@endphp

@section('header')
    <x-admin.page-header :title="__('Bu kişi bu sayfada ne yaptı?')"
        :breadcrumb="['Analitik' => route('analytics.index'), __('Ziyaretçi') => route('analytics.visitor', rawurlencode($who))]"
        :description="$pType . ' · ' . $pName . ($pLang ? ' (' . $pLang . ')' : '') . ' — ' . $at->translatedFormat('j F Y, H:i')">
        <x-slot:icon><circle cx="12" cy="8" r="4" /><path d="M4 21a8 8 0 0 1 16 0" /></x-slot:icon>
    </x-admin.page-header>
@endsection

@section('content')
    {{-- Kısaca --}}
    <div class="rounded-2xl px-5 py-4 ring-1 {{ $verdictTone[$verdict[0]] }}">
        <p class="text-base font-bold">{{ $verdict[1] }}</p>
        <p class="mt-1 text-sm">{{ implode(' ', $summary) }}</p>
    </div>

    <div class="mt-5 grid items-start gap-5 xl:grid-cols-[minmax(0,22rem)_minmax(0,1fr)]">
        {{-- Sırayla ne yaptı --}}
        <x-admin.card class="overflow-hidden">
            <h2 class="border-b border-slate-100 px-5 py-3 text-sm font-semibold text-slate-900">{{ __('Sırayla ne yaptı') }}</h2>
            <ol class="relative px-5 py-4">
                <span class="absolute bottom-6 left-[2.15rem] top-6 w-px bg-slate-200"></span>
                @foreach ($events as [$second, $kind, $text, $number])
                    @php [$dot, $sign] = $eventTone[$kind]; @endphp
                    <li class="relative flex gap-3 py-2 {{ $number ? 'cursor-pointer rounded-lg hover:bg-violet-50' : '' }}" @if ($number) data-replay-jump="{{ $number }}" title="{{ __('Sayfada göster') }}" @endif>
                        <span class="relative z-10 grid size-7 shrink-0 place-items-center rounded-full text-xs font-bold text-white ring-4 ring-white {{ $dot }}">{{ $number ?? $sign }}</span>
                        <span class="min-w-0 pt-0.5">
                            <span class="block text-[11px] font-semibold tabular-nums text-slate-400">{{ $time($second) }}</span>
                            <span class="block break-words text-sm text-slate-800">{{ $text }}</span>
                        </span>
                    </li>
                @endforeach
            </ol>
            @if ($visit->duration === null)
                <p class="border-t border-slate-100 px-5 py-2.5 text-[11px] text-slate-400">{{ __('Bu ziyarette süre ölçülmemiş (eski kayıt ya da sayfa kapanırken bilgi gelmedi).') }}</p>
            @endif
        </x-admin.card>

        {{-- Sayfanın üstünde: nereye tıkladı, nereye kadar indi --}}
        <x-admin.card class="overflow-hidden">
            <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 px-5 py-3">
                <h2 class="text-sm font-semibold text-slate-900">{{ __('Sayfada nereye tıkladı, nereye kadar indi') }}</h2>
                <div class="flex items-center gap-3 text-[11px] font-medium text-slate-500">
                    <span class="flex items-center gap-1.5"><span class="grid size-4 place-items-center rounded-full bg-violet-600 text-[9px] font-bold text-white">1</span>{{ __('tıkladığı yer (sırası)') }}</span>
                    <span class="flex items-center gap-1.5"><span class="h-3 w-5 rounded bg-slate-900/45"></span>{{ __('hiç görmediği kısım') }}</span>
                    <x-admin.site-link :path="$visit->path" />
                </div>
            </div>
            <div data-replay class="flex justify-center gap-4 bg-[radial-gradient(circle_at_1px_1px,rgb(148_163_184/0.35)_1px,transparent_0)] bg-[length:16px_16px] p-4"
                data-unseen-label="{{ __('Buradan aşağısını hiç görmedi') }}"
                data-fold-label="{{ __('Açılınca gördüğü ekran burada biter') }}"
                data-fail-label="{{ __('Sayfa açılamadı.') }}">
                <div data-replay-viewport class="relative shrink-0 overflow-hidden rounded-xl bg-white shadow-[0_20px_50px_-20px_rgba(15,23,42,0.45)] ring-1 ring-slate-300">
                    <div data-replay-scale class="absolute left-0 top-0 origin-top-left" style="width: {{ $map['width'] }}px; height: {{ $map['fold'] }}px">
                        <iframe data-replay-frame src="{{ $siteUrl . $visit->path }}?ts-heatmap=1" title="{{ $visit->path }}" width="{{ $map['width'] }}" height="{{ $map['fold'] }}"
                            sandbox="allow-scripts allow-same-origin" referrerpolicy="no-referrer" class="block border-0 bg-white"></iframe>
                        <div class="pointer-events-none absolute inset-0 overflow-hidden">
                            <div data-replay-layer class="absolute left-0 top-0 will-change-transform" style="width: {{ $map['width'] }}px"></div>
                        </div>
                    </div>
                    <div data-replay-loading class="absolute inset-0 grid place-items-center bg-white/90">
                        <p class="text-sm font-medium text-slate-500" data-replay-loading-text>{{ __('Sayfa açılıyor…') }}</p>
                    </div>
                </div>
            </div>
            <p class="border-t border-slate-100 px-5 py-2.5 text-[11px] text-slate-400">{{ __('Sayfa bu kişinin ekran boyunda açılır; içinde kaydırabilirsin. Soldaki numaralar sayfadaki numaralarla aynı.') }}</p>
        </x-admin.card>
    </div>

    {{-- Aynı ziyarette gezdiği diğer sayfalar --}}
    @if ($session->count() > 1)
        <x-admin.card class="mt-5 p-5">
            <h2 class="text-sm font-semibold text-slate-900">{{ __('Bu ziyarette gezdiği sayfalar (sırayla)') }}</h2>
            <div class="mt-3 flex flex-wrap items-center gap-2">
                @foreach ($session as $i => $item)
                    @php [$iType, $iName] = Engagement::label($item->path); @endphp
                    @if ($i) <span class="text-slate-300">→</span> @endif
                    <a href="{{ route('analytics.replay', $item->id) }}" @class(['max-w-[18rem] truncate rounded-lg px-3 py-1.5 text-xs font-medium ring-1 transition', 'bg-rose-600 text-white ring-rose-600' => $item->id === $visit->id, 'bg-white text-slate-700 ring-slate-200 hover:bg-slate-50' => $item->id !== $visit->id]) title="{{ $item->path }}">
                        {{ $iType }} · {{ $iName }}
                        @if ($item->duration !== null) <span class="opacity-70">({{ Engagement::duration($item->duration) }})</span> @endif
                    </a>
                @endforeach
            </div>
        </x-admin.card>
    @endif

    <script type="application/json" id="replay-data">{!! json_encode($map, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) !!}</script>
@endsection
