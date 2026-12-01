{{--
    Üst çubukta bugünün ziyaretçi ve affiliate tıklama sayısı. Analitik sayfasındaki "Bugün" ile aynı hesap
    (App\Services\Analytics::kpis); 1 dakika önbellekte tutulur. Tıklanınca Analitik açılır.
--}}
@php
    $today = \Illuminate\Support\Facades\Cache::remember('admin-header-today', now()->addMinute(), function () {
        $kpis = (new \App\Services\Analytics(1))->kpis();

        return ['visitors' => (int) $kpis['visitors']['value'], 'clicks' => (int) $kpis['clicks']['value']];
    });
    $items = [
        ['value' => $today['visitors'], 'label' => __('Ziyaretçi'), 'tone' => 'bg-sky-50 text-sky-700 ring-sky-100', 'dot' => 'bg-sky-500',
            'icon' => '<circle cx="9" cy="8" r="3.5" /><path d="M2.5 20c.8-3.4 3.4-5.5 6.5-5.5s5.7 2.1 6.5 5.5M16 4.6a3.5 3.5 0 0 1 0 6.8M18 14.8c1.9.8 3.1 2.6 3.5 5.2" />'],
        ['value' => $today['clicks'], 'label' => __('Affiliate tıklama'), 'tone' => 'bg-amber-50 text-amber-700 ring-amber-100', 'dot' => 'bg-amber-500',
            'icon' => '<path d="M9 9l10.5 4-4.5 1.5L13.5 19z" /><path d="M5 3v2M3 5h2M8.5 4.5 7 6M4.5 8.5 6 7" />'],
    ];
@endphp

<a href="{{ route('analytics.index') }}" title="{{ __('Bugünün sayıları — Analitik') }}" {{ $attributes->merge(['class' => 'items-center gap-1.5']) }}>
    <span class="me-0.5 text-xs font-semibold text-slate-500">{{ __('Bugün') }}</span>
    @foreach ($items as $item)
        <span class="inline-flex items-center gap-1.5 rounded-full py-1 pl-1 pr-3 text-xs font-medium ring-1 {{ $item['tone'] }}">
            <span class="grid size-6 place-items-center rounded-full text-white {{ $item['dot'] }}">
                <svg class="size-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">{!! $item['icon'] !!}</svg>
            </span>
            <span class="text-sm font-bold tabular-nums">{{ number_format($item['value'], 0, ',', '.') }}</span>
            <span class="opacity-75">{{ $item['label'] }}</span>
        </span>
    @endforeach
</a>
