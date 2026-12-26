{{-- $partner: kazancı gördüğümüz sayfayı yeni sekmede açan düğme; adres yoksa görünmez --}}
@if ($partner->dashboard_url)
    <a href="{{ $partner->dashboard_url }}" target="_blank" rel="noopener noreferrer" title="{{ __(':name kazanç panelini yeni sekmede aç', ['name' => $partner->name]) }}"
        class="inline-flex items-center gap-1.5 whitespace-nowrap rounded-lg bg-emerald-50 px-3 py-1.5 text-sm font-medium text-emerald-700 ring-1 ring-emerald-200 transition hover:bg-emerald-100">
        <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M14 4h6v6M20 4l-9 9M18 14v5a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1V7a1 1 0 0 1 1-1h5" /></svg>
        {{ __('Kazanç paneli') }}
    </a>
@endif
