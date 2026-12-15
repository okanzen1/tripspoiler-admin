@extends('layouts.admin')

@section('title', 'Mağaza talebi')

@php
    use App\Models\ShopRequest as R;
    $d = (array) $item->details;
    $tones = [
        'new' => 'bg-fuchsia-50 text-fuchsia-700 ring-fuchsia-200',
        'replied' => 'bg-sky-50 text-sky-700 ring-sky-200',
        'talking' => 'bg-emerald-50 text-emerald-700 ring-emerald-200',
        'closed' => 'bg-slate-100 text-slate-600 ring-slate-200',
    ];
    $rows = collect(R::DETAIL_LABELS)->except('message')->mapWithKeys(fn ($label, $key) => [__($label) => $d[$key] ?? null])->filter(fn ($v) => filled($v))->all();
@endphp

@section('header')
    <x-admin.page-header :title="$item->name" :description="__('Talep no :ref · Gönderildi: :date · Site dili: :locale', ['ref' => $item->reference, 'date' => $item->created_at->format('d.m.Y H:i'), 'locale' => strtoupper($item->locale)])"
        :breadcrumb="['Mağaza talepleri' => route('shop-requests.index')]">
        <x-slot:icon><path d="M6 7h12l1 13H5z" /><path d="M9 7a3 3 0 0 1 6 0" /><path d="m9.5 14 2 2 3.5-3.5" /></x-slot:icon>
        <form action="{{ route('shop-requests.destroy', $item) }}" method="POST" data-confirm="{{ __(':ref talebi silinsin mi? Geri alınamaz.', ['ref' => $item->reference]) }}">
            @csrf @method('DELETE')
            <button type="submit" class="inline-flex items-center gap-2 rounded-xl px-4 py-2.5 text-sm font-semibold text-red-600 ring-1 ring-red-200 transition hover:bg-red-50">
                <x-admin.icon name="trash" class="size-4" /> {{ __('Sil') }}
            </button>
        </form>
    </x-admin.page-header>
@endsection

@section('content')
    @if ($item->isLate())
        <div class="mb-5 flex items-start gap-3 rounded-2xl bg-red-50 px-4 py-3 text-sm text-red-800 ring-1 ring-red-200">
            <svg class="mt-0.5 size-5 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9" /><path d="M12 7v5l3 2" /></svg>
            <p><strong class="font-semibold">{{ __('Satıcı 2 gündür cevap vermedi.') }}</strong> {{ __('Misafire otomatik mail gitmez. İstersen satıcıyla konuş ya da misafire panelin e-postasından yaz.') }}</p>
        </div>
    @endif

    <div class="grid gap-5 lg:grid-cols-[minmax(0,1fr)_20rem]">
        <div class="space-y-5">
            {{-- Ürün --}}
            <x-admin.card class="flex items-center gap-4 p-5">
                @if ($url = $item->product?->cover?->url('sm'))
                    <img src="{{ $url }}" alt="" class="size-16 shrink-0 rounded-xl object-cover ring-1 ring-slate-200">
                @endif
                <div class="min-w-0 flex-1">
                    <p class="text-xs font-medium uppercase tracking-wide text-slate-400">{{ __('Ürün') }}</p>
                    @if ($item->product)
                        <a href="{{ route('shop-products.edit', $item->product) }}" class="font-semibold text-slate-900 hover:text-brand-900 hover:underline">{{ $item->product_name }}</a>
                    @else
                        <p class="font-semibold text-slate-900">{{ $item->product_name }} <span class="text-xs font-normal text-slate-400">({{ __('ürün silinmiş') }})</span></p>
                    @endif
                    <p class="mt-0.5 text-sm text-slate-500">{{ __('Satıcı: :name', ['name' => $item->seller?->name ?? '—']) }}</p>
                </div>
            </x-admin.card>

            @if (filled($d['message'] ?? null))
                <x-admin.card class="p-6">
                    <p class="text-sm font-semibold text-slate-900">{{ __('Misafirin mesajı') }}</p>
                    <p class="mt-2 whitespace-pre-line text-[15px] leading-relaxed text-slate-700" dir="auto">{{ $d['message'] }}</p>
                </x-admin.card>
            @endif

            @if ($rows)
                <x-admin.card class="overflow-hidden">
                    <p class="border-b border-slate-100 px-6 py-3.5 text-sm font-semibold text-slate-900">{{ __('Formdaki cevaplar') }}</p>
                    <dl class="divide-y divide-slate-100">
                        @foreach ($rows as $label => $value)
                            <div class="grid gap-1 px-6 py-3 sm:grid-cols-[12rem_minmax(0,1fr)]">
                                <dt class="text-sm text-slate-500">{{ $label }}</dt>
                                <dd class="whitespace-pre-line text-sm text-slate-900" dir="auto">{{ $value }}</dd>
                            </div>
                        @endforeach
                    </dl>
                </x-admin.card>
            @endif

            {{-- Yazışma: aracı adres üzerinden iletilen mesajlar (metinler şifreli saklanır) --}}
            <x-admin.card class="overflow-hidden">
                <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 px-6 py-3.5">
                    <p class="text-sm font-semibold text-slate-900">{{ __('Yazışma') }}</p>
                    <p class="text-xs text-slate-500">
                        @if ($item->seller_notified_at)
                            {{ __('Talep satıcıya iletildi: :date', ['date' => $item->seller_notified_at->format('d.m.Y H:i')]) }}
                        @else
                            {{ __('Talep satıcıya birkaç dakika içinde iletilecek.') }}
                        @endif
                    </p>
                </div>
                @if ($item->messages->isEmpty())
                    <p class="px-6 py-8 text-center text-sm text-slate-500">{{ __('Henüz yazışma yok. Satıcı ya da misafir cevap yazınca burada görünür.') }}</p>
                @else
                    <ol class="space-y-4 px-6 py-5">
                        @foreach ($item->messages as $message)
                            @php $fromSeller = $message->direction === 'seller'; @endphp
                            <li @class(['flex', 'justify-end' => $fromSeller])>
                                <div @class(['max-w-[85%] rounded-2xl px-4 py-3', 'bg-fuchsia-50 ring-1 ring-fuchsia-100' => $fromSeller, 'bg-slate-50 ring-1 ring-slate-200' => !$fromSeller])>
                                    <p class="text-xs font-semibold {{ $fromSeller ? 'text-fuchsia-700' : 'text-slate-600' }}">
                                        {{ $fromSeller ? __('Satıcı') . ' · ' . ($item->seller?->name ?? '') : __('Misafir') . ' · ' . $item->name }}
                                        <span class="font-normal text-slate-400">· {{ $message->created_at->format('d.m.Y H:i') }}</span>
                                    </p>
                                    <p class="mt-1.5 whitespace-pre-line text-sm leading-relaxed text-slate-800" dir="auto">{{ $message->body }}</p>
                                    @if ($message->attachments)
                                        <p class="mt-2 flex flex-wrap gap-1.5">
                                            @foreach ($message->attachments as $file)
                                                <span class="inline-flex items-center gap-1 rounded-md bg-white px-2 py-0.5 text-xs text-slate-600 ring-1 ring-slate-200">📎 {{ $file['name'] }}</span>
                                            @endforeach
                                        </p>
                                    @endif
                                </div>
                            </li>
                        @endforeach
                    </ol>
                @endif
            </x-admin.card>

            {{-- Panel notu: kimseye gitmez --}}
            <x-admin.card class="p-6">
                <p class="text-sm font-semibold text-slate-900">{{ __('Kendi notun') }} <span class="font-normal text-slate-400">· {{ __('sadece panelde görünür, kimseye gitmez') }}</span></p>
                <form method="POST" action="{{ route('shop-requests.update', $item) }}" class="mt-3 space-y-3">
                    @csrf @method('PATCH')
                    <textarea name="admin_note" rows="3" maxlength="3000" placeholder="{{ __('Örn: Satıcıyı telefonla aradım, yarın dönecek.') }}"
                        class="block w-full resize-y rounded-xl border border-slate-200 bg-white px-3.5 py-2.5 text-sm outline-none focus:border-brand-900 focus:ring-4 focus:ring-brand-900/10">{{ old('admin_note', $item->admin_note) }}</textarea>
                    <button class="rounded-xl bg-brand-900 px-4 py-2 text-sm font-semibold text-white transition hover:bg-brand-800">{{ __('Notu kaydet') }}</button>
                </form>
            </x-admin.card>
        </div>

        <aside class="space-y-5">
            <x-admin.card class="p-5">
                <p class="text-sm font-semibold text-slate-900">{{ __('Misafir') }}</p>
                <p class="mt-2 text-sm text-slate-700">{{ $item->name }}</p>
                <p class="mt-1 break-all text-sm text-slate-700">{{ $item->email }}</p>
                @if ($item->phone)<p class="mt-1 text-sm text-slate-700">{{ $item->phone }}</p>@endif
                <p class="mt-3 flex items-start gap-1.5 text-xs text-slate-500">
                    <svg class="mt-0.5 size-3.5 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="5" y="11" width="14" height="9" rx="2" /><path d="M8 11V8a4 4 0 0 1 8 0v3" /></svg>
                    {{ __('Satıcı bu e-postayı ve telefonu görmez. Onay: :date', ['date' => $item->consented_at?->format('d.m.Y H:i') ?? '—']) }}
                </p>
            </x-admin.card>

            <x-admin.card class="p-5">
                <p class="text-sm font-semibold text-slate-900">{{ __('Durum') }}</p>
                <span class="mt-2 inline-block rounded-md px-2 py-0.5 text-xs font-semibold ring-1 {{ $tones[$item->status] ?? $tones['closed'] }}">{{ __(R::STATUSES[$item->status] ?? $item->status) }}</span>
                @if ($item->seller_replied_at)<p class="mt-1 text-xs text-slate-500">{{ __('Satıcı cevapladı: :date', ['date' => $item->seller_replied_at->format('d.m.Y H:i')]) }}</p>@endif
                <div class="mt-4 grid gap-2">
                    @foreach (R::STATUSES as $key => $label)
                        @continue($key === $item->status)
                        <form method="POST" action="{{ route('shop-requests.update', $item) }}">
                            @csrf @method('PATCH')
                            <input type="hidden" name="status" value="{{ $key }}">
                            <button class="w-full rounded-xl px-3 py-2 text-sm font-medium text-slate-700 ring-1 ring-slate-200 transition hover:bg-slate-50">{{ __(':status olarak işaretle', ['status' => __($label)]) }}</button>
                        </form>
                    @endforeach
                </div>
                <p class="mt-3 text-xs text-slate-500">{{ __('Misafir talep numarası ve e-postasıyla sitede durumu görebilir (sadece durum ve tarih; yazışma görünmez).') }}</p>
            </x-admin.card>

            @if ($others->isNotEmpty())
                <x-admin.card class="p-5">
                    <p class="text-sm font-semibold text-slate-900">{{ __('Aynı kişinin diğer talepleri') }}</p>
                    <ul class="mt-2 space-y-1.5">
                        @foreach ($others as $other)
                            <li><a href="{{ route('shop-requests.show', $other) }}" class="text-sm text-brand-900 hover:underline">{{ $other->created_at->format('d.m.Y') }} · {{ $other->product_name }}</a></li>
                        @endforeach
                    </ul>
                </x-admin.card>
            @endif
        </aside>
    </div>
@endsection
