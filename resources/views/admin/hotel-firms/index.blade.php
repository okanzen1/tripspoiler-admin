@extends('layouts.admin')

@section('title', 'Otel firmaları')

@section('header')
    <x-admin.page-header :title="__('Otel firmaları')" :breadcrumb="['Yönetim' => route('management.index')]" :description="__('Otelleri gösterdiğimiz ve komisyon aldığımız firmalar. Bir firma ekleyince bütün şehirlerde çıkar.')">
        <x-slot:icon><path d="M3 19V6M3 16h18v3M21 16v-3a3 3 0 0 0-3-3h-7v6" /><circle cx="7" cy="11.5" r="2" /></x-slot:icon>
        <a href="{{ route('hotel-firms.create') }}" class="inline-flex items-center gap-2 rounded-xl bg-brand-900 px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-brand-800">
            <x-admin.icon name="plus" /> {{ __('Yeni firma') }}
        </a>
    </x-admin.page-header>
@endsection

@section('content')
    <x-admin.card class="overflow-hidden">
        @if ($firms->isEmpty())
            <div class="px-6 py-16 text-center">
                <p class="text-sm font-semibold text-slate-900">{{ __('Henüz firma yok') }}</p>
                <p class="mt-1 text-sm text-slate-500">{{ __('"Yeni firma"ya bas; Stay22 hazır gelir, sadece kaydet.') }}</p>
            </div>
        @else
            <div class="relative overflow-x-auto">
            <table class="w-full text-left text-sm">
                <thead class="border-b border-slate-100 bg-slate-50/60 text-xs text-slate-500">
                    <tr>
                        <th class="px-6 py-3 font-medium">{{ __('Firma') }}</th>
                        <th class="px-6 py-3 font-medium">{{ __('Otel listesi') }}</th>
                        <th class="px-6 py-3 text-right font-medium">{{ __('Tıklama (30 gün)') }}</th>
                        <th class="px-6 py-3 font-medium">{{ __('Aktif') }}</th>
                        <th class="px-6 py-3"><span class="sr-only">{{ __('İşlemler') }}</span></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @foreach ($firms as $firm)
                        <tr class="bg-white transition hover:bg-slate-50/60">
                            <td class="px-6 py-3">
                                <div class="flex items-center gap-3">
                                    <span class="grid size-10 shrink-0 place-items-center rounded-xl bg-indigo-50 text-sm font-bold text-indigo-700">{{ mb_strtoupper(mb_substr($firm['name'], 0, 1)) }}</span>
                                    <a href="{{ route('hotel-firms.edit', $firm['code']) }}" class="font-semibold text-slate-900 hover:text-brand-900 hover:underline">{{ $firm['name'] }}</a>
                                </div>
                            </td>
                            <td class="px-6 py-3 text-slate-600">{{ $firm['key'] ? __('Anahtar kayıtlı') : __('Anahtar yok, sadece bağlantı') }}</td>
                            <td class="px-6 py-3 text-right font-semibold tabular-nums text-slate-900">{{ $clicks[$firm['code']] ?? 0 }}</td>
                            <td class="px-6 py-3"><x-admin.toggle :action="route('hotel-firms.toggle', $firm['code'])" :active="$firm['active']" :label="__(':name aktif', ['name' => $firm['name']])" /></td>
                            <td class="px-6 py-3">
                                <div class="flex items-center justify-end gap-1.5">
                                    <a href="{{ route('hotel-firms.edit', $firm['code']) }}" class="inline-flex items-center gap-1.5 rounded-lg bg-blue-50 px-3 py-1.5 text-sm font-medium text-blue-700 ring-1 ring-blue-100 transition hover:bg-blue-100">
                                        <x-admin.icon name="pencil" /> <span class="hidden xl:inline">{{ __('Düzenle') }}</span>
                                    </a>
                                    <form action="{{ route('hotel-firms.destroy', $firm['code']) }}" method="POST" data-confirm="{{ __('":name" silinsin mi?', ['name' => $firm['name']]) }}">
                                        @csrf @method('DELETE')
                                        <button type="submit" title="{{ __('Sil') }}" class="grid size-8 place-items-center rounded-lg text-slate-400 transition hover:bg-red-50 hover:text-red-600"><x-admin.icon name="trash" class="size-[18px]" /></button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            </div>
        @endif
    </x-admin.card>
@endsection
