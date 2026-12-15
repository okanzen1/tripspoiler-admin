@extends('layouts.admin')

@section('title', 'Mağaza talepleri')

{{-- Ürün sayfasındaki formdan gelen talepler. Veriler şifreli saklanır, burada çözülerek gösterilir. --}}
@section('header')
    <x-admin.page-header :title="__('Mağaza talepleri')" :description="__('Ürün sayfalarındaki formdan gelen talepler. Misafirin bilgileri şifreli saklanır, satıcıyla paylaşılmaz; 12 ay sonra kendiliğinden silinir.')">
        <x-slot:icon><path d="M6 7h12l1 13H5z" /><path d="M9 7a3 3 0 0 1 6 0" /><path d="m9.5 14 2 2 3.5-3.5" /></x-slot:icon>
    </x-admin.page-header>
@endsection

@php
    $tones = [
        'new' => 'bg-fuchsia-50 text-fuchsia-700 ring-fuchsia-200',
        'replied' => 'bg-sky-50 text-sky-700 ring-sky-200',
        'talking' => 'bg-emerald-50 text-emerald-700 ring-emerald-200',
        'closed' => 'bg-slate-100 text-slate-600 ring-slate-200',
    ];
@endphp

@section('content')
    @include('admin.shop.tabs')

    <div class="mb-5 grid gap-4 sm:grid-cols-2 xl:grid-cols-5">
        @foreach (\App\Models\ShopRequest::STATUSES as $key => $label)
            <a href="{{ route('shop-requests.index', ['status' => $key]) }}" class="block">
                <x-admin.card class="p-5 transition hover:ring-slate-300">
                    <p class="text-sm text-slate-500">{{ __($label) }}</p>
                    <p class="mt-1 text-2xl font-semibold tabular-nums text-slate-900">{{ number_format($counts[$key] ?? 0, 0, ',', '.') }}</p>
                </x-admin.card>
            </a>
        @endforeach
        <a href="{{ route('shop-requests.index', ['status' => 'late']) }}" class="block">
            <x-admin.card @class(['p-5 transition hover:ring-slate-300', '!bg-red-50 !ring-red-200' => $late > 0])>
                <p @class(['text-sm', 'text-red-700' => $late > 0, 'text-slate-500' => !$late])>{{ __('Satıcı 2 gündür cevap vermedi') }}</p>
                <p @class(['mt-1 text-2xl font-semibold tabular-nums', 'text-red-700' => $late > 0, 'text-slate-900' => !$late])>{{ $late }}</p>
            </x-admin.card>
        </a>
    </div>

    <x-admin.card class="overflow-hidden">
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 px-4 py-3">
            <nav class="flex flex-wrap gap-1.5" aria-label="{{ __('Durum') }}">
                @foreach (['' => [__('Tümü'), $total]] + collect(\App\Models\ShopRequest::STATUSES)->map(fn ($l, $k) => [__($l), $counts[$k] ?? 0])->all() + ['late' => [__('Gecikenler'), $late]] as $key => [$label, $n])
                    <a href="{{ route('shop-requests.index', array_filter(['status' => $key, 'seller' => $sellerId])) }}"
                        @class(['rounded-lg px-3 py-1.5 text-sm font-medium transition', 'bg-brand-900 text-white' => (string) $status === (string) $key, 'text-slate-600 hover:bg-slate-100' => (string) $status !== (string) $key])>
                        {{ $label }} <span class="ms-1 tabular-nums opacity-70">{{ $n }}</span>
                    </a>
                @endforeach
            </nav>
            <form method="GET" action="{{ route('shop-requests.index') }}" class="flex w-full flex-wrap gap-2 sm:w-auto">
                @if ($status)<input type="hidden" name="status" value="{{ $status }}">@endif
                @if ($sellers->isNotEmpty())
                    <select name="seller" onchange="this.form.submit()" class="rounded-xl border border-slate-200 bg-white py-2 pl-3 pr-8 text-sm outline-none focus:border-brand-900">
                        <option value="">{{ __('Bütün satıcılar') }}</option>
                        @foreach ($sellers as $id => $sellerName)
                            <option value="{{ $id }}" @selected($sellerId === $id)>{{ $sellerName }}</option>
                        @endforeach
                    </select>
                @endif
                <div class="relative w-full sm:w-56">
                    <x-admin.icon name="search" class="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-slate-400" />
                    <input type="search" name="q" value="{{ $search }}" placeholder="{{ __('Talep no ara (MG-48217)') }}"
                        class="block w-full rounded-xl border border-slate-200 bg-white py-2 pl-9 pr-3 text-sm outline-none transition placeholder:text-slate-400 focus:border-brand-900 focus:ring-4 focus:ring-brand-900/10" />
                </div>
            </form>
        </div>

        @if ($requests->isEmpty())
            <div class="px-6 py-16 text-center">
                <div class="mx-auto grid size-12 place-items-center rounded-2xl bg-fuchsia-50 text-fuchsia-700"><x-admin.icon name="mail" class="size-6" /></div>
                <p class="mt-4 text-sm font-semibold text-slate-900">{{ __($search ? 'Bu numarayla talep yok' : 'Henüz talep yok') }}</p>
                <p class="mt-1 text-sm text-slate-500">{{ __('Sitedeki ürün sayfalarından gelen talepler burada görünür.') }}</p>
            </div>
        @else
            <ul class="divide-y divide-slate-100">
                @foreach ($requests as $item)
                    @php $late = $item->isLate(); @endphp
                    <li @class(['relative flex items-center gap-4 px-6 py-4 transition', 'bg-red-50/60 hover:bg-red-50' => $late, 'hover:bg-slate-50/60' => !$late])>
                        @if ($url = $item->product?->cover?->url('sm'))
                            <img data-zoom src="{{ $url }}" alt="" class="size-12 shrink-0 rounded-xl object-cover ring-1 ring-slate-200">
                        @else
                            <span class="grid size-12 shrink-0 place-items-center rounded-xl bg-fuchsia-50 text-sm font-semibold uppercase text-fuchsia-700">{{ mb_substr($item->name, 0, 1) }}</span>
                        @endif
                        <div class="min-w-0 flex-1">
                            <a href="{{ route('shop-requests.show', $item) }}" class="block truncate font-semibold text-slate-900 after:absolute after:inset-0 hover:text-brand-900">
                                {{ $item->name }} <span class="ms-1.5 rounded-md bg-slate-100 px-1.5 py-0.5 font-mono text-xs font-semibold text-slate-600">{{ $item->reference }}</span>
                            </a>
                            <p class="mt-0.5 truncate text-sm text-slate-500">
                                {{ $item->product_name }}
                                @if ($item->seller) · {{ $item->seller->name }} @endif
                                @if (filled($item->details['country'] ?? null)) · {{ $item->details['country'] }} @endif
                            </p>
                        </div>
                        <span class="hidden shrink-0 text-xs text-slate-500 sm:block" title="{{ $item->created_at->format('d.m.Y H:i') }}">{{ $item->created_at->diffForHumans() }}</span>
                        @if ($late)
                            <span class="shrink-0 rounded-md bg-red-100 px-2 py-0.5 text-xs font-semibold text-red-700 ring-1 ring-red-200">{{ __('Cevap gecikti') }}</span>
                        @endif
                        <span class="shrink-0 rounded-md px-2 py-0.5 text-xs font-semibold ring-1 {{ $tones[$item->status] ?? $tones['closed'] }}">{{ __(\App\Models\ShopRequest::STATUSES[$item->status] ?? $item->status) }}</span>
                    </li>
                @endforeach
            </ul>
            @if ($requests->hasPages())
                <div class="border-t border-slate-100 px-6 py-3.5">{{ $requests->links() }}</div>
            @endif
        @endif
    </x-admin.card>
@endsection
