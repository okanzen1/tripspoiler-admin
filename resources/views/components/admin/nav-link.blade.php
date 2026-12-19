@props(['route', 'label', 'match' => null, 'badge' => 0, 'badgeTitle' => null, 'badgeTone' => 'alert', 'todo' => 0, 'seo' => 0, 'link' => 0, 'linkTitle' => null])

@php
    $active = request()->routeIs(...($match ?? [$route]));
    $color = \App\Support\SectionColor::forRoute($route);
    // 3 ve daha fazla rozet yazıyı kesiyordu ("Y…"): o zaman rozetler yazının altına iner (dar menüde eski hâli)
    $stack = collect([$todo, $seo, $link, $badge])->filter(fn ($n) => $n > 0)->count() >= 3;
@endphp

<a href="{{ route($route) }}" title="{{ __($label) }}{{ $badge ? " ({$badge}" . ($badgeTitle ? " {$badgeTitle}" : '') . ')' : '' }}{{ $link ? " · {$link} {$linkTitle}" : '' }}{{ $todo ? ' · ' . __(':count kaydın çevirisi eksik', ['count' => $todo]) : '' }}" @if ($active) aria-current="page" @endif
    @class([
        'relative flex items-center gap-3 rounded-xl px-2 py-1.5 font-medium transition lg:collapsed:justify-center lg:collapsed:px-0',
        'bg-white text-brand-900 shadow-sm' => $active,
        'text-white/80 hover:bg-white/10 hover:text-white' => !$active,
    ])>
    {{-- Bölüm rengindeki ikon kutusu (App\Support\SectionColor) --}}
    <span class="grid size-8 shrink-0 place-items-center rounded-lg {{ \App\Support\SectionColor::classes($color, $active ? 'solid' : 'nav') }}">
        <svg class="size-[18px]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            {{ $slot }}
        </svg>
    </span>
    <span @class(['flex min-w-0 flex-1 flex-col gap-1 lg:collapsed:contents' => $stack, 'contents' => !$stack])>
    <span class="flex-1 truncate lg:collapsed:hidden">{{ __($label) }}</span>
    <span @class(['flex flex-wrap items-center gap-1 lg:collapsed:contents' => $stack, 'contents' => !$stack])>
    {{-- mor: çevirisi eksik kayıt sayısı (App\Support\TranslationTodo) --}}
    @if ($todo > 0)
        <span title="{{ __(':count kaydın çevirisi eksik', ['count' => $todo]) }}" @class([
            'inline-flex items-center gap-0.5 rounded-full bg-purple-500 px-1.5 py-0.5 text-[11px] font-semibold leading-none tabular-nums text-white',
            'lg:collapsed:absolute lg:collapsed:left-1.5 lg:collapsed:top-0.5 lg:collapsed:size-2.5 lg:collapsed:p-0 lg:collapsed:ring-2 lg:collapsed:ring-brand-900' => true,
        ])><svg class="size-2.5 lg:collapsed:hidden" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m5 8 6 6M4 14l6-6 2-3M2 5h12M22 22l-5-10-5 10M14 18h6" /></svg><span class="lg:collapsed:hidden">{{ number_format($todo, 0, ',', '.') }}</span></span>
    @endif
    {{-- turuncu: SEO'su / içeriği eksik kayıt sayısı (App\Support\ContentTodo) --}}
    @if ($seo > 0)
        <span title="{{ __(':count kaydın SEO\'su ya da içeriği eksik', ['count' => $seo]) }}" @class([
            'rounded-full bg-amber-500 px-1.5 py-0.5 text-[11px] font-semibold leading-none tabular-nums text-white',
            'lg:collapsed:absolute lg:collapsed:bottom-0.5 lg:collapsed:right-1.5 lg:collapsed:size-2.5 lg:collapsed:p-0 lg:collapsed:ring-2 lg:collapsed:ring-brand-900' => true,
        ])><span class="lg:collapsed:hidden">{{ number_format($seo, 0, ',', '.') }}</span></span>
    @endif
    {{-- mavi: bağlantısı eksik kayıt (bloğu olmayan ürün, aktivitesi olmayan yer; App\Support\LinkTodo) --}}
    @if ($link > 0)
        <span title="{{ $link }} {{ $linkTitle }}" @class([
            'inline-flex items-center gap-0.5 rounded-full bg-sky-500 px-1.5 py-0.5 text-[11px] font-semibold leading-none tabular-nums text-white',
            'lg:collapsed:absolute lg:collapsed:bottom-0.5 lg:collapsed:left-1.5 lg:collapsed:size-2.5 lg:collapsed:p-0 lg:collapsed:ring-2 lg:collapsed:ring-brand-900' => true,
        ])><svg class="size-2.5 lg:collapsed:hidden" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M10 13a5 5 0 0 0 7.5.5l3-3a5 5 0 0 0-7-7l-1.7 1.7" /><path d="M14 11a5 5 0 0 0-7.5-.5l-3 3a5 5 0 0 0 7 7l1.7-1.7" /></svg><span class="lg:collapsed:hidden">{{ number_format($link, 0, ',', '.') }}</span></span>
    @endif
    @if ($badge > 0)
        <span data-nav-badge="{{ $route }}" @if ($badgeTitle) title="{{ $badge }} {{ $badgeTitle }}" @endif @class([
            'rounded-full px-1.5 py-0.5 text-[11px] font-semibold leading-none tabular-nums',
            'lg:collapsed:absolute lg:collapsed:right-0 lg:collapsed:top-0 lg:collapsed:px-1 lg:collapsed:text-[10px] lg:collapsed:ring-2 lg:collapsed:ring-brand-900',
            // alert: dikkat isteyen (kırmızı); count: sadece adet (sade)
            'bg-rose-500 text-white' => $badgeTone === 'alert',
            'bg-white/15 text-white ring-1 ring-white/20' => $badgeTone === 'count' && !$active,
            'bg-slate-100 text-slate-700' => $badgeTone === 'count' && $active,
        ])>{{ number_format($badge, 0, ',', '.') }}</span>
    @endif
    </span>
    </span>
</a>
