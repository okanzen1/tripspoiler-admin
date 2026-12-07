{{-- Büyük görsel penceresi (resources/js/social-media.js açar; Esc ya da dışarı tıklama kapatır) --}}
<dialog data-social-lightbox class="m-auto max-h-[94vh] w-auto max-w-[94vw] overflow-visible bg-transparent p-0 backdrop:bg-slate-950/85 backdrop:backdrop-blur-sm">
    <div class="relative flex flex-col items-center gap-3">
        <img data-social-lightbox-img alt="" class="max-h-[82vh] w-auto rounded-2xl bg-slate-800 object-contain shadow-2xl" />
        <div data-social-lightbox-error hidden class="grid h-[60vh] w-[48vh] max-w-[90vw] place-items-center rounded-2xl bg-rose-50 p-6 text-center text-sm font-semibold text-rose-700">{{ __('Görsel açılamadı: adres çalışmıyor ya da dosya kaldırılmış.') }}</div>
        <div class="flex max-w-[90vw] flex-wrap items-center justify-center gap-3 text-sm text-white">
            <span data-social-lightbox-title class="max-w-xl truncate font-medium"></span>
            <a data-social-lightbox-link href="#" target="_blank" rel="noopener" class="rounded-lg bg-white/15 px-3 py-1.5 text-xs font-semibold ring-1 ring-white/25 transition hover:bg-white/25">{{ __('Yeni sekmede aç') }}</a>
        </div>
        <button type="button" data-social-lightbox-close aria-label="{{ __('Kapat') }}"
            class="absolute -right-3 -top-3 grid size-10 place-items-center rounded-full bg-white text-slate-700 shadow-lg transition hover:bg-slate-100">
            <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" aria-hidden="true"><path d="M6 6l12 12M18 6 6 18" /></svg>
        </button>
    </div>
</dialog>
