@props(['status'])

{{--
    Çeviri sırasının durumu (App\Support\TranslationQueue::status): sırada kaç kayıt, saatte kaç kayıt çevriliyor, ne zaman
    biter, Google bekletiyor mu, olmayanlar ve sebepleri. Sıra sessizce durmasın diye: 2 saattir çeviri yoksa kırmızı.
--}}
@php
    $s = $status;
    $throttleLeft = max(0, ($s['throttle']['until'] ?? 0) - now()->getTimestamp());
    $max = max(1, max(array_column($s['perHour'], 'records') ?: [0]));
    $eta = $s['eta_hours'];
    $etaText = $eta === null ? '—' : ($eta < 1 ? __(':m dk', ['m' => max(1, (int) round($eta * 60))]) : ($eta < 48 ? __(':h saat', ['h' => round($eta, 1)]) : __(':d gün', ['d' => round($eta / 24, 1)])));
    $lastDone = $s['last_done'] ? \Illuminate\Support\Carbon::createFromTimestamp($s['last_done'])->diffForHumans() : __('henüz yok');
@endphp

@if ($s['ready'])
    <x-admin.card {{ $attributes->class(['mb-6 p-5 sm:p-6', 'ring-2 ring-red-300' => $s['stalled']]) }} data-live="translation-queue-status">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div>
                <h2 class="text-base font-semibold text-slate-900">{{ __('Çeviri sırası') }}</h2>
                <p class="mt-1 text-sm text-slate-500">{{ __('Her kayıt sırada bir kez durur; dakikada en fazla 40 sn çevrilir (sunucu yorulmasın). Son çeviri: :when', ['when' => $lastDone]) }}</p>
            </div>
            @if ($s['stalled'])
                <span class="rounded-full bg-red-100 px-3 py-1 text-xs font-semibold text-red-700">{{ __('Durdu: 2 saattir çeviri yok') }}</span>
            @elseif ($throttleLeft > 0)
                <span class="rounded-full bg-amber-100 px-3 py-1 text-xs font-semibold text-amber-800">{{ __('Google bekletiyor: :m dk', ['m' => (int) ceil($throttleLeft / 60)]) }}</span>
            @elseif ($s['pending'])
                <span class="rounded-full bg-purple-100 px-3 py-1 text-xs font-semibold text-purple-700">{{ __('Çalışıyor') }}</span>
            @else
                <span class="rounded-full bg-emerald-100 px-3 py-1 text-xs font-semibold text-emerald-700">{{ __('Sıra boş') }}</span>
            @endif
        </div>

        <dl class="mt-4 grid grid-cols-2 gap-3 sm:grid-cols-4">
            <div class="rounded-xl bg-slate-50 px-4 py-3">
                <dt class="text-xs text-slate-500">{{ __('Sırada') }}</dt>
                <dd class="mt-1 text-2xl font-semibold tabular-nums text-slate-900">{{ number_format($s['pending'], 0, ',', '.') }}</dd>
                <dd class="text-xs text-slate-500">{{ __(':h öncelikli · :w beklemede', ['h' => $s['high'], 'w' => $s['waiting']]) }}</dd>
            </div>
            <div class="rounded-xl bg-slate-50 px-4 py-3">
                <dt class="text-xs text-slate-500">{{ __('Son 24 saat') }}</dt>
                <dd class="mt-1 text-2xl font-semibold tabular-nums text-slate-900">{{ number_format($s['last24'], 0, ',', '.') }}</dd>
                <dd class="text-xs text-slate-500">{{ __('kayıt · :n dil', ['n' => number_format($s['locales24'], 0, ',', '.')]) }}</dd>
            </div>
            <div class="rounded-xl bg-slate-50 px-4 py-3">
                <dt class="text-xs text-slate-500">{{ __('Hız') }}</dt>
                <dd class="mt-1 text-2xl font-semibold tabular-nums text-slate-900">{{ $s['rate'] }}</dd>
                <dd class="text-xs text-slate-500">{{ __('kayıt / saat') }}</dd>
            </div>
            <div class="rounded-xl bg-slate-50 px-4 py-3">
                <dt class="text-xs text-slate-500">{{ __('Tahmini bitiş') }}</dt>
                <dd class="mt-1 text-2xl font-semibold tabular-nums text-slate-900">{{ $s['pending'] ? $etaText : '—' }}</dd>
                <dd @class(['text-xs', 'text-red-600 font-semibold' => $s['failed'], 'text-slate-500' => !$s['failed']])>{{ __(':n kayıt olmadı', ['n' => $s['failed']]) }}</dd>
            </div>
        </dl>

        {{-- Saat saat çevrilen kayıt (son 24 saat) --}}
        <div class="mt-4">
            <div class="flex h-16 items-end gap-0.5" role="img" aria-label="{{ __('Son 24 saatte saat saat çevrilen kayıt') }}">
                @foreach ($s['perHour'] as $h)
                    <div class="flex-1 rounded-sm {{ $h['throttled'] ? 'bg-amber-400' : 'bg-purple-400' }}"
                        style="height: {{ $h['records'] ? max(4, (int) round($h['records'] / $max * 100)) : 2 }}%"
                        title="{{ $h['hour'] }} · {{ __(':r kayıt, :l dil', ['r' => $h['records'], 'l' => $h['locales']]) }}{{ $h['errors'] ? ' · ' . __(':e hata', ['e' => $h['errors']]) : '' }}{{ $h['throttled'] ? ' · ' . __('Google yavaşlattı') : '' }}"></div>
                @endforeach
            </div>
            <div class="mt-1 flex justify-between text-[10px] text-slate-400"><span>{{ $s['perHour'][0]['hour'] ?? '' }}</span><span>{{ __('şimdi') }}</span></div>
        </div>

        @if ($s['throttle']['reason'] ?? null)
            <p class="mt-3 text-xs text-slate-500">{{ __('Google son yavaşlatma: :when (:reason)', ['when' => \Illuminate\Support\Carbon::createFromTimestamp($s['throttle']['at'])->diffForHumans(), 'reason' => \Illuminate\Support\Str::limit($s['throttle']['reason'], 90)]) }}</p>
        @endif

        @if ($s['failures']->isNotEmpty())
            <details class="mt-3">
                <summary class="cursor-pointer text-xs font-semibold text-slate-700 hover:underline">{{ __('Hatalar ve olmayanlar (:n)', ['n' => $s['failures']->count()]) }}</summary>
                <ul class="mt-2 space-y-1 text-xs">
                    @foreach ($s['failures'] as $f)
                        <li class="flex gap-2">
                            <span @class(['shrink-0 rounded px-1.5 font-semibold', 'bg-red-100 text-red-700' => $f->status === 'failed', 'bg-amber-100 text-amber-800' => $f->status !== 'failed'])>{{ $f->status === 'failed' ? __('olmadı') : __('tekrar denenecek') }}</span>
                            <span class="shrink-0 font-medium text-slate-700">{{ $f->type }}:{{ $f->record_id }}</span>
                            <span class="min-w-0 truncate text-slate-500" title="{{ $f->last_error }}">{{ $f->last_error }}</span>
                        </li>
                    @endforeach
                </ul>
            </details>
        @endif
    </x-admin.card>
@endif
