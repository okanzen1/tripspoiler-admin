@props(['url', 'active' => true, 'toggle' => null])

{{-- Listelerde "Sitede göster": kaydı sitede yeni sekmede açar. Yayında değilken soluk ve tıklanmaz;
     satırdaki yayın anahtarı değişince sayfa yenilenmeden açılır/kapanır (resources/js/view-on-site.js) --}}
<a href="{{ $url }}" target="_blank" rel="noopener" data-view-site @if ($toggle) data-toggle-url="{{ $toggle }}" @endif
    data-on-title="{{ __('Sitede yeni sekmede aç') }}" data-off-title="{{ __('Yayında değil, sitede görünmüyor') }}"
    title="{{ $active ? __('Sitede yeni sekmede aç') : __('Yayında değil, sitede görünmüyor') }}" @unless ($active) aria-disabled="true" tabindex="-1" @endunless
    {{ $attributes->class(['inline-flex shrink-0 items-center gap-1.5 whitespace-nowrap rounded-lg bg-emerald-50 px-3 py-1.5 text-sm font-medium text-emerald-700 ring-1 ring-emerald-100 transition hover:bg-emerald-100 hover:ring-emerald-200 aria-disabled:pointer-events-none aria-disabled:opacity-40']) }}>
    <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12Z" /><circle cx="12" cy="12" r="3" /></svg>
    <span class="hidden xl:inline">{{ __('Sitede göster') }}</span>
</a>
