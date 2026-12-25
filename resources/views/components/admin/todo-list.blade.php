@props(['types' => null, 'under' => null])

{{--
    "Çevirisi eksik olanlar": hangi kaydın çevirisinin unutulduğunu tek tek adıyla gösterir, tıklayınca o kaydın sayfası açılır.
    types: kayıt türleri (ör. ['faq']); verilmezse hepsi. under: yalnızca bu adreslerin altındakiler (ör. bir şehrin rehberi).
--}}
@php
    $scope = fn ($c) => \App\Support\TranslationTodo::scope($c, $types, $under);
    // eksik ve henüz sıraya alınmamış olanlar / zaten çeviri sırasında olanlar (listede durup tekrar sıraya alınmasın)
    $items = $scope(\App\Support\TranslationTodo::items());
    $waiting = $scope(\App\Support\TranslationTodo::queued());
    $kinds = ['activity' => 'Aktivite', 'blog' => 'Blog yazısı', 'faq' => 'SSS', 'page' => 'Sayfa SEO', 'announcement' => 'Duyuru', 'campaign' => 'Kampanya',
        'hero' => 'Hero', 'feature' => 'Özellik kartı', 'section' => 'Bölüm yazısı', 'step' => 'Adım', 'city-guide' => 'Şehir rehberi girişi',
        'city-guide-section' => 'Rehber yazısı', 'city-guide-topic' => 'Rehber alanının adı', 'attraction' => 'Yer',
        'shop-product' => 'Ürün', 'shop-category' => 'Ürün kategorisi', 'shop-seller' => 'Mağaza'];
@endphp

@if ($items->isEmpty() && $waiting->isNotEmpty())
    <div {{ $attributes->class('mb-6 flex flex-wrap items-center gap-2 rounded-2xl bg-purple-50 px-4 py-3 text-sm ring-1 ring-purple-200') }}>
        <svg class="size-4 animate-spin text-purple-600" viewBox="0 0 24 24" fill="none" aria-hidden="true"><circle cx="12" cy="12" r="10" stroke="currentColor" stroke-width="3" class="opacity-20"/><path d="M22 12a10 10 0 0 0-10-10" stroke="currentColor" stroke-width="3" stroke-linecap="round"/></svg>
        <span class="font-semibold text-purple-900">{{ __(':count kayıt çeviri sırasında', ['count' => $waiting->count()]) }}</span>
        <span class="text-purple-700">· {{ __('Sırayla çevriliyor; bitenler kendiliğinden düşer, ayrıca bir şey yapmana gerek yok.') }}</span>
    </div>
@endif
@if ($items->isNotEmpty())
    @php
        $row = fn ($item) => '<li><a href="' . e($item['url']) . '" class="flex items-center gap-2 rounded-xl bg-white px-3 py-2 text-sm ring-1 ring-purple-100 transition hover:ring-purple-400">'
            . '<span class="shrink-0 rounded-md bg-purple-100 px-1.5 py-0.5 text-[10px] font-bold uppercase tracking-wide text-purple-700">' . e(__($kinds[$item['type']] ?? $item['type'])) . '</span>'
            . '<span class="min-w-0 flex-1 truncate font-medium text-slate-800">' . e($item['title']) . '</span>'
            . '<span class="shrink-0 text-xs font-semibold text-purple-600">' . e(__(':count dil', ['count' => $item['locales']])) . ' →</span></a></li>';
    @endphp
    <div {{ $attributes->class('mb-6 rounded-2xl bg-purple-50 p-4 ring-1 ring-purple-200 sm:p-5') }}>
        <div class="flex flex-wrap items-start justify-between gap-3">
        <p class="flex flex-wrap items-center gap-2 text-sm font-semibold text-purple-900">
            <span class="grid size-7 place-items-center rounded-lg bg-purple-500 text-white">
                <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m5 8 6 6M4 14l6-6 2-3M2 5h12M22 22l-5-10-5 10M14 18h6" /></svg>
            </span>
            {{ __('Çevirisi eksik olanlar (:count)', ['count' => $items->count()]) }}
            <span class="font-normal text-purple-700">· {{ __('Tıkla, açılan sayfada üstteki Çeviriler kutusundan çevir.') }}</span>
        </p>
        {{-- hepsini çeviri sırasına al: zamanlayıcı tek tek çevirir, bitenler listeden düşer. Kayıtlar tek tek gönderilmez,
             sadece listenin kapsamı: liste on binlerce kayıt olunca istek sunucuda reddediliyordu (düğme "hiçbir şey yapmıyordu") --}}
        <form method="POST" action="{{ route('translations.list') }}" class="flex shrink-0 items-center gap-2">
            @csrf
            @foreach ((array) $types as $type)
                <input type="hidden" name="types[]" value="{{ $type }}">
            @endforeach
            @foreach ((array) $under as $path)
                <input type="hidden" name="under[]" value="{{ $path }}">
            @endforeach
            @if ($waiting->isNotEmpty())
                <span class="inline-flex items-center gap-1.5 rounded-full bg-white px-3 py-1.5 text-xs font-semibold text-purple-700 ring-1 ring-purple-200" title="{{ __('Bunlar zaten çeviri sırasında; listede gösterilmiyor') }}">
                    <svg class="size-3.5 animate-spin" viewBox="0 0 24 24" fill="none" aria-hidden="true"><circle cx="12" cy="12" r="10" stroke="currentColor" stroke-width="3" class="opacity-20"/><path d="M22 12a10 10 0 0 0-10-10" stroke="currentColor" stroke-width="3" stroke-linecap="round"/></svg>
                    {{ __('+:count kayıt zaten sırada', ['count' => $waiting->count()]) }}
                </span>
            @endif
            <button type="submit" class="inline-flex items-center gap-2 rounded-xl bg-purple-600 px-4 py-2 text-sm font-semibold text-white shadow-sm transition hover:bg-purple-700">
                <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m5 8 6 6M4 14l6-6 2-3M2 5h12M22 22l-5-10-5 10M14 18h6" /></svg>
                {{ __('Tümünü sırayla çevir') }}
            </button>
        </form>
        </div>
        <ul class="mt-3 grid gap-1.5 sm:grid-cols-2 xl:grid-cols-3">{!! $items->take(9)->map($row)->implode('') !!}</ul>
        @if ($items->count() > 9)
            <details class="group mt-1.5">
                <summary class="cursor-pointer list-none text-xs font-semibold text-purple-700 hover:underline group-open:hidden">{{ __('Tümünü göster (:count)', ['count' => $items->count()]) }}</summary>
                {{-- En fazla 200 satır: binlerce satır basınca sayfa MB'larca büyüyüp saniyelerce geç açılıyordu --}}
                <ul class="grid gap-1.5 sm:grid-cols-2 xl:grid-cols-3">{!! $items->slice(9, 200)->map($row)->implode('') !!}</ul>
                @if ($items->count() > 209)
                    <p class="mt-1.5 text-xs text-slate-500">{{ __('… ve :n tane daha. Listeden tamamladıkça sıradakiler görünür.', ['n' => $items->count() - 209]) }}</p>
                @endif
            </details>
        @endif
    </div>
@endif
