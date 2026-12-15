@props(['url', 'active' => true, 'toggle' => null])

{{-- Listelerde "Sitede göster" (ikon): kaydı sitede yeni sekmede açar. Yayında değilken soluk ve tıklanmaz;
     satırdaki yayın anahtarı değişince sayfa yenilenmeden açılır/kapanır (resources/js/view-on-site.js) --}}
<a href="{{ $url }}" target="_blank" rel="noopener" data-view-site @if ($toggle) data-toggle-url="{{ $toggle }}" @endif
    data-on-tip="{{ __('Sitede göster') }}" data-off-tip="{{ __('Yayında değil, sitede görünmüyor') }}"
    data-tip="{{ $active ? __('Sitede göster') : __('Yayında değil, sitede görünmüyor') }}" aria-label="{{ __('Sitede göster') }}" @unless ($active) aria-disabled="true" @endunless
    {{ $attributes->class(['grid size-9 shrink-0 place-items-center rounded-lg bg-emerald-50 text-emerald-700 ring-1 ring-emerald-100 transition hover:bg-emerald-100 hover:ring-emerald-200 aria-disabled:cursor-not-allowed aria-disabled:bg-slate-50 aria-disabled:text-slate-300 aria-disabled:ring-slate-100']) }}>
    <svg class="size-[18px]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12Z" /><circle cx="12" cy="12" r="3" /></svg>
</a>
