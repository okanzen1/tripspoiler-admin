{{-- Mağaza bölümünün sekmeleri: Ürünler · Kategoriler · Talepler · Satıcılar (satıcıların gerçek e-postası olduğu için sadece admin) --}}
@php
    $shopTabs = array_filter([
        ['shop-products', __('Ürünler'), \App\Models\ShopProduct::count(), '<path d="M6 7h12l1 13H5z" /><path d="M9 7a3 3 0 0 1 6 0" />'],
        ['shop-categories', __('Kategoriler'), \App\Models\ShopCategory::count(), '<path d="M4 5h7v7H4zM13 5h7v7h-7zM4 14h7v6H4zM13 14h7v6h-7z" />'],
        ['shop-requests', __('Talepler'), \Illuminate\Support\Facades\Schema::hasTable('shop_requests') ? \App\Models\ShopRequest::count() : 0, '<path d="M4 6h16v12H4z" /><path d="m4 7 8 6 8-6" />'],
        auth()->user()?->isAdmin() ? ['shop-sellers', __('Satıcılar'), \App\Models\ShopSeller::count(), '<path d="M3 9l1.5-5h15L21 9M4 9v11h16V9M3 9h18M9 20v-6h6v6" />'] : null,
    ]);
@endphp
<nav class="mb-6 flex flex-wrap gap-2" aria-label="{{ __('Mağaza') }}">
    @foreach ($shopTabs as [$route, $label, $count, $icon])
        <a href="{{ route($route . '.index') }}" @class([
            'inline-flex items-center gap-2 rounded-xl px-4 py-2.5 text-sm font-semibold transition',
            'bg-fuchsia-600 text-white shadow-sm' => request()->routeIs($route . '.*'),
            'bg-white text-slate-700 ring-1 ring-slate-200 hover:bg-fuchsia-50 hover:text-fuchsia-700' => !request()->routeIs($route . '.*'),
        ])>
            <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">{!! $icon !!}</svg>
            {{ $label }}
            <span @class(['rounded-full px-2 py-0.5 text-xs tabular-nums', 'bg-white/20' => request()->routeIs($route . '.*'), 'bg-slate-100 text-slate-500' => !request()->routeIs($route . '.*')])>{{ $count }}</span>
        </a>
    @endforeach
</nav>
