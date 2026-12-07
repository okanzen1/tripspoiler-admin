{{-- TAKVİM: ay görünümü (pazartesi başlar). Aynı gün aynı yazının Instagram + TikTok kaydı tek satırda. Telefonda yalnız paylaşım olan günler listelenir. --}}
@php
    $tz = config('app.timezone');
    $today = now($tz)->format('Y-m-d');
    $monthUrl = fn ($m) => request()->fullUrlWithQuery(['view' => 'calendar', 'month' => $m->format('Y-m'), 'page' => null]);
    $weekdays = collect(range(0, 6))->map(fn ($i) => \Illuminate\Support\Carbon::now($tz)->startOfWeek(\Illuminate\Support\Carbon::MONDAY)->addDays($i)->locale(app()->getLocale())->isoFormat('ddd'));
@endphp

<x-admin.card class="mt-6 overflow-hidden">
    <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 px-5 py-4">
        <div class="flex items-center gap-2">
            <a href="{{ $monthUrl($month->copy()->subMonth()) }}" aria-label="{{ __('Önceki ay') }}" class="grid size-9 place-items-center rounded-xl text-slate-500 ring-1 ring-slate-200 transition hover:bg-slate-50 hover:text-brand-900">
                <svg class="size-4 rtl:rotate-180" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m15 18-6-6 6-6" /></svg>
            </a>
            <h2 class="min-w-36 text-center text-base font-semibold capitalize text-slate-900">{{ $month->copy()->locale(app()->getLocale())->isoFormat('MMMM YYYY') }}</h2>
            <a href="{{ $monthUrl($month->copy()->addMonth()) }}" aria-label="{{ __('Sonraki ay') }}" class="grid size-9 place-items-center rounded-xl text-slate-500 ring-1 ring-slate-200 transition hover:bg-slate-50 hover:text-brand-900">
                <svg class="size-4 rtl:rotate-180" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m9 18 6-6-6-6" /></svg>
            </a>
            @unless ($month->format('Y-m') === now($tz)->format('Y-m'))
                <a href="{{ $monthUrl(now($tz)) }}" class="ml-1 rounded-xl px-3 py-2 text-xs font-semibold text-brand-700 ring-1 ring-slate-200 transition hover:bg-slate-50">{{ __('Bu ay') }}</a>
            @endunless
        </div>
        <p class="text-xs text-slate-500">{{ __('Bu ay :count paylaşım', ['count' => $resultCount]) }}</p>
    </div>

    {{-- masaüstü: 7 sütunlu ızgara --}}
    <div class="hidden md:block">
        <div class="grid grid-cols-7 border-b border-slate-100 bg-slate-50/70 text-center text-[11px] font-semibold uppercase tracking-wide text-slate-500">
            @foreach ($weekdays as $weekday)
                <div class="py-2">{{ $weekday }}</div>
            @endforeach
        </div>
        <div class="grid grid-cols-7">
            @foreach ($days as $day)
                @php($isToday = $day['date']->format('Y-m-d') === $today)
                <div @class(['min-h-32 border-b border-r border-slate-100 p-1.5 [&:nth-child(7n)]:border-r-0', 'bg-slate-50/60' => !$day['inMonth'], 'bg-brand-50/40' => $isToday])>
                    <div class="mb-1 flex justify-end">
                        <span @class(['grid size-6 place-items-center rounded-full text-xs tabular-nums', 'bg-brand-900 font-bold text-white' => $isToday, 'text-slate-300' => !$isToday && !$day['inMonth'], 'font-medium text-slate-600' => !$isToday && $day['inMonth']])>{{ $day['date']->day }}</span>
                    </div>
                    <div class="space-y-1">
                        @foreach ($day['groups'] as $group)
                            @include('admin.social-media._calendar-entry', ['group' => $group])
                        @endforeach
                    </div>
                </div>
            @endforeach
        </div>
    </div>

    {{-- telefon: sadece paylaşım olan günler --}}
    <div class="divide-y divide-slate-100 md:hidden">
        @php($busy = collect($days)->filter(fn ($d) => $d['inMonth'] && $d['groups']->isNotEmpty()))
        @forelse ($busy as $day)
            <div class="px-4 py-3">
                <p @class(['mb-2 text-xs font-semibold capitalize', 'text-brand-900' => $day['date']->format('Y-m-d') === $today, 'text-slate-500' => $day['date']->format('Y-m-d') !== $today])>
                    {{ $day['date']->copy()->locale(app()->getLocale())->isoFormat('dddd, D MMMM') }}
                </p>
                <div class="space-y-1.5">
                    @foreach ($day['groups'] as $group)
                        @include('admin.social-media._calendar-entry', ['group' => $group, 'wide' => true])
                    @endforeach
                </div>
            </div>
        @empty
            <p class="px-4 py-10 text-center text-sm text-slate-500">{{ __('Bu ay paylaşım yok.') }}</p>
        @endforelse
    </div>
</x-admin.card>

<div class="mt-3 flex flex-wrap items-center gap-x-4 gap-y-1.5 text-xs text-slate-500">
    @foreach (['bg-sky-500' => __('Planlandı'), 'bg-amber-500' => __('Saati geçti · doğrulanmadı'), 'bg-emerald-500' => __('Yayınlandı'), 'bg-rose-500' => __('Başarısız'), 'bg-slate-400' => __('İptal edildi')] as $dot => $label)
        <span class="inline-flex items-center gap-1.5"><span class="size-2 rounded-full {{ $dot }}"></span>{{ $label }}</span>
    @endforeach
</div>
