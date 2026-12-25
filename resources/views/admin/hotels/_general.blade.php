{{-- Genel kart resimleri: şehrin kendi resmi yoksa sitede bunlar görünür. Resim düğmeleri şehir sayfasındakiyle aynı (hotel-photo.js) --}}
<x-admin.card class="overflow-hidden">
    <div class="border-b border-slate-100 px-6 py-4">
        <p class="font-semibold text-slate-900">{{ __('Genel otel resimleri') }}</p>
        <p class="mt-0.5 text-sm text-slate-500">{{ __('Resmi olmayan şehirlerin kartlarında bunlar görünür. Şehre kendi resmini ekleyince onunki görünür.') }}</p>
    </div>
    <ul class="grid gap-4 p-6 sm:grid-cols-2 2xl:grid-cols-4">
        @foreach ($generalCards as $code => $name)
            @php
                $id = \App\Models\HotelChoice::CARD_PREFIX . $code;
                $own = $general->get($id)?->imageUrl('sm');
                $blank = "data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 4 3'%3E%3Cpath fill='%231f2a4d' d='M0 0h4v3H0z'/%3E%3C/svg%3E";
            @endphp
            <li class="flex flex-col gap-3 rounded-2xl p-3 ring-1 ring-slate-200">
                <div class="flex items-center gap-3.5">
                    <img data-zoom data-image-thumb data-live-src="{{ $blank }}" src="{{ $own ?: $blank }}" alt="" loading="lazy" class="h-14 w-20 shrink-0 rounded-lg bg-slate-100 object-cover ring-1 ring-slate-200">
                    <div>
                        <p class="font-semibold text-slate-900">{{ $name }}</p>
                        <span data-image-badge @class(['rounded-md bg-sky-50 px-1.5 py-0.5 text-[11px] font-semibold text-sky-700 ring-1 ring-sky-200' => $own, 'hidden' => !$own])>{{ __('Kapak resmi var') }}</span>
                        <span data-live="hotel-general-{{ $code }}">@if (!$own)<span data-image-gone class="rounded-md bg-rose-50 px-1.5 py-0.5 text-[11px] font-semibold text-rose-700 ring-1 ring-rose-200">{{ __('Resim eksik') }}</span>@endif</span>
                    </div>
                </div>
                <span data-hotel-photo-holder data-card data-url="{{ route('hotels.general-photo', ['otel' => $id]) }}">
                    <button type="button" data-hotel-photo class="whitespace-nowrap rounded-lg bg-blue-50 px-3 py-2 text-sm font-medium text-blue-700 ring-1 ring-blue-100 transition hover:bg-blue-100 disabled:opacity-60">{{ $own ? __('Resmi değiştir') : __('Resim ekle') }}</button>
                </span>
            </li>
        @endforeach
    </ul>
</x-admin.card>
