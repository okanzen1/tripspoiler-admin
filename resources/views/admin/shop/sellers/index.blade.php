@extends('layouts.admin')

@section('title', 'Satıcılar')

@section('header')
    <x-admin.page-header :title="__('Satıcılar')" :breadcrumb="['Mağaza' => route('shop-products.index')]" :description="__('Satıcının adı sitede görünür; e-postası şifreli saklanır ve hiçbir yerde gösterilmez.')">
        <x-slot:icon><path d="M3 9l1.5-5h15L21 9M4 9v11h16V9M3 9h18M9 20v-6h6v6" /></x-slot:icon>
        <a href="{{ route('shop-sellers.create') }}" class="inline-flex items-center gap-2 rounded-xl bg-brand-900 px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-brand-800">
            <x-admin.icon name="plus" /> {{ __('Yeni satıcı') }}
        </a>
    </x-admin.page-header>
@endsection

@section('content')
    @include('admin.shop.tabs')

    <x-admin.card class="overflow-hidden">
        @if ($sellers->isEmpty())
            <div class="px-6 py-16 text-center">
                <div class="mx-auto grid size-12 place-items-center rounded-2xl bg-fuchsia-50 text-fuchsia-700">
                    <svg class="size-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 9l1.5-5h15L21 9M4 9v11h16V9M3 9h18M9 20v-6h6v6" /></svg>
                </div>
                <p class="mt-4 text-sm font-semibold text-slate-900">{{ __('Henüz satıcı yok') }}</p>
                <p class="mt-1 text-sm text-slate-500">{{ __('Ürün eklemeden önce satıcıyı ekle.') }}</p>
            </div>
        @else
            <table class="w-full text-left text-sm">
                <thead class="border-b border-slate-100 bg-slate-50/60 text-xs text-slate-500">
                    <tr>
                        <th class="px-6 py-3 font-medium">{{ __('Satıcı') }}</th>
                        <th class="px-6 py-3 font-medium">{{ __('Talep e-postası') }}</th>
                        <th class="px-6 py-3 text-right font-medium">{{ __('Ürün') }}</th>
                        <th class="px-6 py-3 font-medium">{{ __('Aktif') }}</th>
                        <th class="px-6 py-3"><span class="sr-only">{{ __('İşlemler') }}</span></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @foreach ($sellers as $seller)
                        <tr class="bg-white transition hover:bg-slate-50/60">
                            <td class="px-6 py-3">
                                <div class="flex items-center gap-3">
                                    <span class="grid size-10 shrink-0 place-items-center rounded-xl bg-fuchsia-50 text-sm font-bold text-fuchsia-700">{{ mb_strtoupper(mb_substr($seller->name, 0, 1)) }}</span>
                                    <div class="min-w-0">
                                        <a href="{{ route('shop-sellers.edit', $seller) }}" class="font-semibold text-slate-900 hover:text-brand-900 hover:underline">{{ $seller->name }}</a>
                                        <div class="mt-0.5 flex items-center gap-1.5 text-xs"><x-admin.todo-pill type="shop-seller" :id="$seller->id" /></div>
                                    </div>
                                </div>
                            </td>
                            <td class="px-6 py-3">
                                <span class="inline-flex items-center gap-1.5 font-mono text-xs text-slate-600" title="{{ __('Gizli: tamamı sadece düzenleme sayfasında görünür') }}">
                                    <svg class="size-3.5 text-slate-400" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="5" y="11" width="14" height="9" rx="2" /><path d="M8 11V8a4 4 0 0 1 8 0v3" /></svg>
                                    {{ $seller->maskedEmail() }}
                                </span>
                            </td>
                            <td class="whitespace-nowrap px-6 py-3 text-right tabular-nums">
                                <a href="{{ route('shop-products.index', ['seller' => $seller->id]) }}" class="font-semibold text-slate-900 hover:underline">{{ $seller->products_count }}</a>
                                <span class="text-xs text-slate-400">· {{ $seller->visible_products_count }} {{ __('sitede') }}</span>
                            </td>
                            <td class="px-6 py-3">
                                <x-admin.toggle :action="route('shop-sellers.toggle', $seller)" :active="$seller->active" :label="__(':name aktif', ['name' => $seller->name])" />
                            </td>
                            <td class="px-6 py-3">
                                <div class="flex items-center justify-end gap-1.5">
                                    <a href="{{ route('shop-sellers.edit', $seller) }}" class="inline-flex items-center gap-1.5 rounded-lg bg-blue-50 px-3 py-1.5 text-sm font-medium text-blue-700 ring-1 ring-blue-100 transition hover:bg-blue-100">
                                        <x-admin.icon name="pencil" /> <span class="hidden xl:inline">{{ __('Düzenle') }}</span>
                                    </a>
                                    <form action="{{ route('shop-sellers.destroy', $seller) }}" method="POST" data-confirm="{{ __('":name" silinsin mi?', ['name' => $seller->name]) }}">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" title="{{ __('Sil') }}" class="grid size-8 place-items-center rounded-lg text-slate-400 transition hover:bg-red-50 hover:text-red-600">
                                            <x-admin.icon name="trash" class="size-[18px]" />
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </x-admin.card>
@endsection
