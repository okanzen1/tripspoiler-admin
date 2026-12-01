{{--
    Üst çubukta şu an sitede olanlar (son 5 dk) ile bugünün ziyaretçi ve affiliate tıklama sayısı. Analitik sayfasındaki "Bugün" ile aynı hesap
    (App\Support\HeaderStats::today); sayfa açıkken resources/js/header-stats.js yeniler. Tıklanınca Analitik açılır.
--}}
@php
    $today = \App\Support\HeaderStats::today();
    $items = [
        ['key' => 'active', 'value' => $today['active'], 'label' => __('Şu an sitede'), 'tone' => 'bg-emerald-50 text-emerald-700 ring-emerald-100', 'dot' => 'bg-emerald-500', 'live' => true,
            'icon' => '<path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12Z" /><circle cx="12" cy="12" r="3" />'],
        ['key' => 'visitors', 'value' => $today['visitors'], 'label' => __('Ziyaretçi'), 'tone' => 'bg-sky-50 text-sky-700 ring-sky-100', 'dot' => 'bg-sky-500',
            'icon' => '<circle cx="9" cy="8" r="3.5" /><path d="M2.5 20c.8-3.4 3.4-5.5 6.5-5.5s5.7 2.1 6.5 5.5M16 4.6a3.5 3.5 0 0 1 0 6.8M18 14.8c1.9.8 3.1 2.6 3.5 5.2" />'],
        ['key' => 'clicks', 'value' => $today['clicks'], 'label' => __('Affiliate tıklama'), 'tone' => 'bg-amber-50 text-amber-700 ring-amber-100', 'dot' => 'bg-amber-500',
            'icon' => '<path d="M9 9l10.5 4-4.5 1.5L13.5 19z" /><path d="M5 3v2M3 5h2M8.5 4.5 7 6M4.5 8.5 6 7" />'],
    ];
@endphp

<a href="{{ route('analytics.index') }}" title="{{ __('Bugünün sayıları — Analitik') }}" {{ $attributes->merge(['class' => 'items-center gap-1.5']) }}>
    <span class="me-0.5 text-xs font-semibold leading-none text-slate-500">{{ __('Bugün') }}</span>
    @foreach ($items as $item)
        <span class="inline-flex items-center gap-1.5 rounded-full py-1 pl-1 pr-3 text-xs font-medium ring-1 {{ $item['tone'] }}">
            <span class="relative grid size-6 place-items-center rounded-full text-white {{ $item['dot'] }}">
                @if ($item['live'] ?? false)
                    {{-- canlı: yeşil halka nabız gibi atar --}}
                    <span class="absolute inset-0 animate-ping rounded-full bg-emerald-400 opacity-40" aria-hidden="true"></span>
                @endif
                <svg class="size-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">{!! $item['icon'] !!}</svg>
            </span>
            <span class="text-sm font-bold leading-none tabular-nums" data-roll="{{ $item['key'] }}">{{ number_format($item['value'], 0, ',', '.') }}</span>
            <span class="leading-none opacity-75">{{ $item['label'] }}</span>
        </span>
    @endforeach
</a>
