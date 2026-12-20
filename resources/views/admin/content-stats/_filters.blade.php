{{-- İçerik performansı filtre çubuğu: dönem, takvim, cihaz (+ listede tür). $action: formun gideceği adres, $keep: korunacak ek alanlar --}}
@php($keep = $keep ?? [])
<form method="GET" action="{{ $action }}" data-content-filters data-no-ajax @if ($filters['custom']) data-custom @endif
    class="sticky top-0 z-20 -mx-1 mb-6 rounded-2xl bg-gradient-to-r from-indigo-600 via-violet-600 to-fuchsia-600 p-3 shadow-[0_18px_40px_-22px_rgba(124,58,237,0.9)] sm:p-4">
    @foreach ($keep as $name => $value)
        @if (filled($value))
            <input type="hidden" name="{{ $name }}" value="{{ $value }}">
        @endif
    @endforeach
    <div class="flex flex-wrap items-center gap-2.5">
        <div class="inline-flex h-10 items-center rounded-xl bg-white/15 p-1 ring-1 ring-white/20" role="radiogroup" aria-label="{{ __('Dönem') }}">
            @foreach (\App\Http\Controllers\ContentStatsController::RANGES as $days => $label)
                <label class="cursor-pointer">
                    <input type="radio" name="range" value="{{ $days }}" class="peer sr-only" data-period @checked($filters['range'] === $days)>
                    <span class="block rounded-lg px-3 py-1.5 text-xs font-semibold text-white/80 transition hover:text-white peer-checked:bg-white peer-checked:text-violet-700 peer-checked:shadow-sm">{{ __($label) }}</span>
                </label>
            @endforeach
        </div>

        <div @class(['inline-flex h-10 items-center gap-1 rounded-xl px-2 ring-1 transition', 'bg-white text-violet-700 ring-white' => $filters['custom'], 'bg-white/15 text-white ring-white/20' => !$filters['custom']])>
            <svg class="size-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="5" width="18" height="16" rx="2" /><path d="M3 10h18M8 3v4M16 3v4" /></svg>
            <input type="date" name="from" value="{{ $filters['from'] }}" max="{{ now()->toDateString() }}" aria-label="{{ __('Başlangıç') }}" data-date
                class="h-8 w-[8.5rem] rounded-lg border-0 bg-transparent px-1 text-xs font-semibold text-current outline-none focus:ring-2 focus:ring-white/60">
            <span class="opacity-50">–</span>
            <input type="date" name="to" value="{{ $filters['to'] }}" max="{{ now()->toDateString() }}" aria-label="{{ __('Bitiş') }}" data-date
                class="h-8 w-[8.5rem] rounded-lg border-0 bg-transparent px-1 text-xs font-semibold text-current outline-none focus:ring-2 focus:ring-white/60">
        </div>

        <div class="inline-flex h-10 items-center rounded-xl bg-white/15 p-1 ring-1 ring-white/20" role="radiogroup" aria-label="{{ __('Cihaz') }}">
            @foreach (['' => ['Hepsi', null], 'desktop' => ['Bilgisayar', '<rect x="2.5" y="4.5" width="19" height="12" rx="2" /><path d="M8 20h8M12 16.5V20" />'], 'mobile' => ['Telefon', '<rect x="7" y="2.5" width="10" height="19" rx="2" /><path d="M11 18.5h2" />'], 'tablet' => ['Tablet', '<rect x="4.5" y="2.5" width="15" height="19" rx="2" /><path d="M11 18.5h2" />']] as $value => [$label, $icon])
                <label class="cursor-pointer" title="{{ __($label) }}">
                    <input type="radio" name="device" value="{{ $value }}" class="peer sr-only" @checked(($filters['device'] ?? '') === $value)>
                    <span class="flex items-center gap-1.5 rounded-lg px-2.5 py-1.5 text-xs font-semibold text-white/80 transition hover:text-white peer-checked:bg-white peer-checked:text-violet-700 peer-checked:shadow-sm">
                        @if ($icon)
                            <svg class="size-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">{!! $icon !!}</svg>
                            <span class="hidden xl:inline">{{ __($label) }}</span>
                        @else
                            {{ __($label) }}
                        @endif
                    </span>
                </label>
            @endforeach
        </div>

        @if (!empty($withList))
            {{-- tür: kartlar, grafik ve tablo buna göre --}}
            <div class="inline-flex h-10 items-center rounded-xl bg-white/15 p-1 ring-1 ring-white/20" role="radiogroup" aria-label="{{ __('Tür') }}">
                @foreach (['' => 'Hepsi'] + collect(\App\Services\ContentStats::TYPES)->map(fn ($t) => $t['label'])->all() as $value => $label)
                    <label class="cursor-pointer">
                        <input type="radio" name="type" value="{{ $value }}" class="peer sr-only" @checked(($filters['type'] ?? '') === $value)>
                        <span class="block rounded-lg px-3 py-1.5 text-xs font-semibold text-white/80 transition hover:text-white peer-checked:bg-white peer-checked:text-violet-700 peer-checked:shadow-sm">{{ __($label) }}</span>
                    </label>
                @endforeach
            </div>

            <label class="relative min-w-[14rem] flex-1">
                <svg class="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-white/70" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" stroke-linecap="round"><circle cx="11" cy="11" r="7" /><path d="M20 20l-3.5-3.5" /></svg>
                <input type="search" name="q" value="{{ $filters['q'] }}" placeholder="{{ __('Blog, aktivite, yer, şehir ara… (Enter)') }}" autocomplete="off"
                    class="h-10 w-full rounded-xl border-0 bg-white/15 pl-9 pr-3 text-sm text-white outline-none ring-1 ring-white/20 transition placeholder:text-white/60 focus:bg-white focus:text-slate-900 focus:ring-2 focus:ring-white focus:placeholder:text-slate-400">
            </label>
            <input type="hidden" name="sort" value="{{ $filters['sort'] !== 'views' ? $filters['sort'] : '' }}">

            @if ($filters['q'] || $filters['type'] || $filters['device'] || $filters['custom'] || $filters['range'] !== 30 || $filters['sort'] !== 'views')
                <a href="{{ route('content-stats.index') }}" class="inline-flex h-10 items-center gap-1 rounded-xl px-3 text-xs font-semibold text-white/85 transition hover:bg-white/15 hover:text-white">
                    <svg class="size-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round"><path d="M18 6 6 18M6 6l12 12" /></svg>
                    {{ __('Temizle') }}
                </a>
            @endif
        @endif
    </div>
</form>

@once
    @push('scripts')
        <script>
            // Seçim değişince sayfa yenilenir; dönem düğmesi takvimi, takvim dönem düğmesini kaldırır (Analitik sayfasıyla aynı)
            (() => {
                const form = document.querySelector('[data-content-filters]');
                if (!form) return;
                let useDates = form.hasAttribute('data-custom');
                const send = () => {
                    form.querySelectorAll('[data-date]').forEach((d) => d.disabled = !useDates);
                    form.querySelectorAll('[data-period]').forEach((r) => r.disabled = useDates);
                    form.querySelectorAll('input, select').forEach((el) => { if (el.name && el.value === '') el.disabled = true; });
                };
                form.addEventListener('change', (e) => {
                    if (e.target.type === 'search') return;
                    if (e.target.matches('[data-period]')) useDates = false;
                    if (e.target.matches('[data-date]')) useDates = true;
                    send();
                    form.submit();
                });
                form.addEventListener('submit', send);
            })();
        </script>
    @endpush
@endonce
