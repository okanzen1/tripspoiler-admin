{{--
    Paylaşım görseli önizlemesi (4:5). Görsel kayıttaki adresinden doğrudan, tembel yüklenir (indirilmez / kopyalanmaz).
    Tıklanınca büyük görünür (resources/js/social-media.js). Adres açılmazsa üstünde hata göstergesi çıkar.
    $url, $alt, $class (isteğe bağlı), $small (takvim için küçük)
--}}
@php($small = $small ?? false)
@if ($url)
    <button type="button" data-social-image="{{ $url }}" data-social-title="{{ $alt }}" title="{{ __('Büyük görüntüle') }}"
        class="group/img relative block aspect-[4/5] w-full shrink-0 overflow-hidden bg-slate-100 ring-1 ring-slate-200 transition hover:ring-brand-300 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-500 {{ $small ? 'rounded-md' : 'rounded-xl' }} {{ $class ?? '' }}">
        <img src="{{ $url }}" alt="{{ $alt }}" loading="lazy" decoding="async" referrerpolicy="no-referrer"
            class="size-full object-cover transition duration-300 group-hover/img:scale-[1.03]" data-social-img />
        <span data-social-error hidden
            class="absolute inset-0 flex flex-col items-center justify-center gap-1 bg-rose-50 p-1 text-center font-semibold text-rose-700 {{ $small ? 'text-[9px]' : 'text-xs' }}">
            <svg class="{{ $small ? 'size-3.5' : 'size-6' }}" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 9v4M12 17h.01" /><path d="M10.3 3.9 1.8 18a2 2 0 0 0 1.7 3h17a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0Z" /></svg>
            @unless ($small)<span>{{ __('Görsel açılamadı') }}</span>@endunless
        </span>
        @unless ($small)
            <span class="pointer-events-none absolute bottom-2 right-2 grid size-8 place-items-center rounded-full bg-black/45 text-white opacity-0 backdrop-blur transition group-hover/img:opacity-100" aria-hidden="true">
                <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M15 3h6v6M9 21H3v-6M21 3l-7 7M3 21l7-7" /></svg>
            </span>
        @endunless
    </button>
@else
    <div class="grid aspect-[4/5] w-full shrink-0 place-items-center bg-slate-100 text-center text-slate-400 ring-1 ring-slate-200 {{ $small ? 'rounded-md text-[9px]' : 'rounded-xl text-xs' }} {{ $class ?? '' }}">
        {{ $small ? '—' : __('Görsel kaydedilmemiş') }}
    </div>
@endif
