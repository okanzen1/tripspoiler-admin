{{-- Kartlar (Booking.com, Expedia…): resim, eksik uyarısı, resim düğmeleri. Şehir sayfasında ve genel resimler sayfasında ($city boş) --}}
@if ($canMakeImages)
    <tr class="bg-slate-50/60">
        <td colspan="2" class="px-6 py-3 text-sm text-slate-600">
            <b class="font-semibold text-slate-900">{{ __('Resim boyutu: 1600 × 900 piksel, yatay.') }}</b>
            {{ __('Kartta kenarlar kırpılır, önemli şey ortada olsun. JPG, PNG ya da WebP, en fazla :mb MB.', ['mb' => 15]) }}
        </td>
    </tr>
@endif
@foreach ($cards as $code => $name)
    @php
        $id = \App\Models\HotelChoice::CARD_PREFIX . $code;
        $own = $choices->get($id)?->imageUrl('sm');
        $blank = "data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 4 3'%3E%3Cpath fill='%231f2a4d' d='M0 0h4v3H0z'/%3E%3C/svg%3E";
        $shared = $general->get($id)?->imageUrl('sm'); // kendi resmi yoksa sitede genel resim görünür
    @endphp
    <tr class="bg-white transition hover:bg-slate-50/60">
        <td class="px-6 py-3">
            <div class="flex items-center gap-3.5">
                <img data-zoom data-image-thumb data-live-src="{{ $shared ?: $blank }}" src="{{ $own ?: $shared ?: $blank }}" alt="" loading="lazy" class="h-12 w-16 shrink-0 rounded-lg bg-slate-100 object-cover ring-1 ring-slate-200">
                <div>
                    <p class="font-semibold text-slate-900">{{ $name }}</p>
                    <span data-image-badge @class(['rounded-md bg-sky-50 px-1.5 py-0.5 text-[11px] font-semibold text-sky-700 ring-1 ring-sky-200' => $own, 'hidden' => !$own])>{{ __('Kapak resmi var') }}</span>
                    <span data-live="hotel-card-{{ $code }}">@if (!$own)<span data-image-gone class="inline-flex items-center gap-1 rounded-md bg-rose-50 px-1.5 py-0.5 text-[11px] font-semibold text-rose-700 ring-1 ring-rose-200"><svg class="size-3.5 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 9v4M12 17h.01M10.3 3.9 1.8 18a2 2 0 0 0 1.7 3h17a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0Z" /></svg>{{ __('Resim eksik') }}</span>@endif</span>
                </div>
            </div>
        </td>
        <td class="px-6 py-3">
            <div class="flex items-center justify-end gap-1.5">
                @if ($canMakeImages && $choices->has($id))
                    <span data-hotel-photo-holder data-card="{{ $shared ? 'general' : '' }}" data-url="{{ $city ? route('hotels.photo', ['city' => $city, 'otel' => $id]) : route('hotels.general-photo', ['otel' => $id]) }}">
                        @include('admin.hotels._photo', ['choice' => $choices->get($id)->setRelation('city', $city)])
                    </span>
                @endif
            </div>
        </td>
    </tr>
@endforeach
