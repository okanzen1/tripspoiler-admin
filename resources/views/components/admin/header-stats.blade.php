{{--
    Üst çubukta sitenin büyüklüğü: ülke, şehir, aktivite, blog sayısı.
    Büyük sayı = sitede görünen (ön yüzün kuralıyla: resmi olmayan ürün/blog görünmez); üzerine gelince toplam da yazar.
    5 dakika önbellekte tutulur; her sayfa açılışında 8 sorgu atmasın.
--}}
@php
    $stats = \Illuminate\Support\Facades\Cache::remember('admin-header-stats', now()->addMinutes(5), fn () => [
        'countries' => [\App\Models\Country::active()->count(), \App\Models\Country::count()],
        'cities' => [\App\Models\City::visible()->count(), \App\Models\City::count()],
        'activities' => [\App\Models\Activity::visible()->count(), \App\Models\Activity::count()],
        'blogs' => [\App\Models\Blog::active()->whereNotNull('cover_path')->where('cover_path', '!=', '')->count(), \App\Models\Blog::count()],
    ]);
    $isAdmin = auth()->user()?->can('admin');
    $items = [
        ['key' => 'countries', 'label' => __('Ülke'), 'tone' => 'bg-cyan-50 text-cyan-700 ring-cyan-100', 'dot' => 'bg-cyan-500', 'url' => $isAdmin ? route('locations.index') : null,
            'icon' => '<circle cx="12" cy="12" r="9" /><path d="M3 12h18M12 3a14 14 0 0 1 0 18M12 3a14 14 0 0 0 0 18" />'],
        ['key' => 'cities', 'label' => __('Şehir'), 'tone' => 'bg-sky-50 text-sky-700 ring-sky-100', 'dot' => 'bg-sky-500', 'url' => $isAdmin ? route('locations.index') : null,
            'icon' => '<path d="M3 21h18M5 21V8l5-3v16M10 21V5l9 4v12M13 11h3M13 15h3" />'],
        ['key' => 'activities', 'label' => __('Aktivite'), 'tone' => 'bg-emerald-50 text-emerald-700 ring-emerald-100', 'dot' => 'bg-emerald-500', 'url' => route('activities.index'),
            'icon' => '<path d="M4 7h16v4a2 2 0 0 0 0 4v4H4v-4a2 2 0 0 0 0-4Z" /><path d="M14 7v2M14 12v1M14 16v1" />'],
        ['key' => 'blogs', 'label' => __('Blog'), 'tone' => 'bg-violet-50 text-violet-700 ring-violet-100', 'dot' => 'bg-violet-500', 'url' => route('blogs.index'),
            'icon' => '<path d="M12 20h9" /><path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4Z" />'],
    ];
@endphp

<div {{ $attributes->merge(['class' => 'items-center gap-1.5']) }}>
    <span class="me-0.5 inline-flex items-center gap-1.5 text-xs font-semibold text-emerald-700">
        <span class="relative flex size-2"><span class="absolute inline-flex size-full animate-ping rounded-full bg-emerald-400 opacity-60"></span><span class="relative inline-flex size-2 rounded-full bg-emerald-500"></span></span>
        {{ __('Yayında') }}
    </span>
    @foreach ($items as $item)
        @php([$live, $total] = $stats[$item['key']])
        @php($title = __(':label — yayında :live, toplam :total', ['label' => $item['label'], 'live' => number_format($live, 0, ',', '.'), 'total' => number_format($total, 0, ',', '.')]))
        <{!! $item['url'] ? 'a href="'.e($item['url']).'"' : 'span' !!} title="{{ $title }}"
            class="group inline-flex items-center gap-1.5 rounded-full py-1 pl-1 pr-3 text-xs font-medium ring-1 transition {{ $item['tone'] }} {{ $item['url'] ? 'hover:-translate-y-px hover:shadow-sm' : '' }}">
            <span class="grid size-6 place-items-center rounded-full text-white {{ $item['dot'] }}">
                <svg class="size-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">{!! $item['icon'] !!}</svg>
            </span>
            <span class="text-sm font-bold tabular-nums">{{ number_format($live, 0, ',', '.') }}</span>
            <span class="opacity-75">{{ $item['label'] }}</span>
        </{{ $item['url'] ? 'a' : 'span' }}>
    @endforeach
</div>
