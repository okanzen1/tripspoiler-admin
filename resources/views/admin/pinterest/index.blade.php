@extends('layouts.admin')

@section('title', 'Pinterest')

@php
    $field = 'mt-1.5 block w-full rounded-xl border border-slate-200 bg-white px-3.5 py-2.5 text-sm outline-none transition placeholder:text-slate-400 focus:border-brand-900 focus:ring-4 focus:ring-brand-900/10';
    $btn = 'inline-flex items-center justify-center gap-2 rounded-xl bg-brand-900 px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-brand-800';
    $red = 'inline-flex items-center justify-center gap-2 rounded-xl bg-[#e60023] px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-[#c8001f]';
    $boardReady = $connected && ($boardId || $canCreateBoards);
    $ready = $boardReady && $enabled;
    $steps = [
        [__('Uygulama'), $hasApp],
        [__('Hesap'), $connected],
        [__('Pano'), $boardReady],
        [__('Otomatik gönderim'), $ready],
    ];
    $thumb = fn ($blog) => $blog?->coverUrl('sm');
@endphp

@section('header')
    <x-admin.page-header :title="__('Pinterest')" :breadcrumb="['Yönetim' => route('management.index')]"
        :description="__('Yayındaki bloglar, yer sayfaları ve aktiviteler sırayla Pinterest\'e pin olarak gider (İngilizce başlık, resim ve sitedeki bağlantı). Önce yeniler; sonra her kayıt en fazla :max kez, her seferinde başka resim ve başka başlıkla, en az :gap gün arayla.', ['max' => $perItem, 'gap' => $minGap])">
        <x-slot:icon><circle cx="12" cy="12" r="9" /><path d="M10.5 8.5c3-1.5 6 0 5.5 3s-3 4-4.5 3M11.5 10l-2.5 11" /></x-slot:icon>
    </x-admin.page-header>
@endsection

@section('content')
    {{-- gönder / tekrar sıraya al sonrası sayfa yenilenmeden güncellenir (live-refresh.js); ayar formları dışarıda --}}
    <div data-live="pinterest-status">
    {{-- DURUM --}}
    <div class="relative isolate overflow-hidden rounded-3xl bg-gradient-to-br from-[#e60023] via-rose-600 to-pink-500 p-6 text-white shadow-[0_24px_50px_-30px_rgba(230,0,35,0.9)] sm:p-8">
        <div class="pointer-events-none absolute -right-16 -top-20 -z-10 size-72 rounded-full bg-white/10 blur-2xl" aria-hidden="true"></div>
        <div class="flex flex-wrap items-start justify-between gap-6">
            <div>
                @php
                    $chip = 'rounded-full px-3 py-1.5 text-xs font-semibold transition';
                    $on = 'bg-white text-[#e60023] shadow-sm';
                    $off = 'bg-white/15 text-white ring-1 ring-white/25 hover:bg-white/25';
                    $todayStr = now()->toDateString();
                    $tomorrowStr = now()->addDay()->toDateString();
                    $dayStr = $day?->toDateString();
                @endphp
                {{-- gün filtresi: varsayılan toplam; bir gün seçilince o günün gönderilenleri / gidecekleri --}}
                <form method="GET" action="{{ route('pinterest.index') }}" class="flex flex-wrap items-center gap-2">
                    <a href="{{ route('pinterest.index') }}" class="{{ $chip }} {{ !$day ? $on : $off }}">{{ __('Toplam') }}</a>
                    <a href="{{ route('pinterest.index', ['gun' => $todayStr]) }}" class="{{ $chip }} {{ $dayStr === $todayStr ? $on : $off }}">{{ __('Bugün') }}</a>
                    <a href="{{ route('pinterest.index', ['gun' => $tomorrowStr]) }}" class="{{ $chip }} {{ $dayStr === $tomorrowStr ? $on : $off }}">{{ __('Yarın') }}</a>
                    <input type="date" name="gun" value="{{ $dayStr }}" onchange="this.form.submit()"
                        class="{{ $chip }} {{ $day && !in_array($dayStr, [$todayStr, $tomorrowStr]) ? $on : $off }} [color-scheme:dark] outline-none" />
                </form>

                @if (!$day)
                    <p class="mt-4 text-xs font-bold uppercase tracking-[0.18em] text-white/70">{{ __('Toplam gönderilen') }}</p>
                    <p class="mt-2 text-4xl font-extrabold tracking-tight tabular-nums">{{ $sentPins }}
                        <span class="text-lg font-semibold text-white/80">· {{ __('bugün :sent / :daily', ['sent' => $sentToday, 'daily' => $daily]) }}</span></p>
                @else
                    @php
                        $daySent = $dayPins->whereNotNull('pin_id')->count();
                        $isToday = $day->isToday();
                    @endphp
                    <p class="mt-4 text-xs font-bold uppercase tracking-[0.18em] text-white/70">{{ $day->translatedFormat('d.m.Y, l') }}</p>
                    <p class="mt-2 text-4xl font-extrabold tracking-tight tabular-nums">
                        @if ($day->isFuture())
                            {{ count($dayPlan) }} <span class="text-lg font-semibold text-white/80">{{ __('pin gidecek') }}</span>
                        @elseif ($isToday)
                            {{ $daySent }} <span class="text-lg font-semibold text-white/80">{{ __('pin gitti') }} · {{ __(':count tane daha gidecek', ['count' => count($dayPlan)]) }}</span>
                        @else
                            {{ $daySent }} <span class="text-lg font-semibold text-white/80">{{ __('pin gitti') }}</span>
                        @endif
                    </p>
                @endif
                <p class="mt-1 text-sm text-white/85">
                    @if ($ready)
                        {{ $boardId ? __(':board panosuna, 09:00–21:00 arası yaklaşık saatte bir.', ['board' => $boardName]) : __('Her şehrin kendi panosuna, 09:00–21:00 arası yaklaşık saatte bir.') }}
                    @elseif ($connected && !$boardReady)
                        {{ __('Pano açma izni yok: aşağıda "Bağlantıyı kaldır" deyip yeniden bağlan.') }}
                    @elseif ($connected)
                        {{ __('Bağlı; otomatik gönderimi açınca başlar.') }}
                    @else
                        {{ __('Henüz bağlı değil; aşağıdaki adımları tamamla.') }}
                    @endif
                </p>
            </div>
            <ol class="flex flex-wrap gap-2">
                @foreach ($steps as $i => [$label, $done])
                    <li @class(['flex items-center gap-2 rounded-full px-3 py-1.5 text-xs font-semibold', 'bg-white text-[#e60023]' => $done, 'bg-white/15 text-white/85 ring-1 ring-white/25' => !$done])>
                        <span @class(['grid size-5 place-items-center rounded-full text-[11px]', 'bg-[#e60023] text-white' => $done, 'bg-white/20' => !$done])>{{ $done ? '✓' : $i + 1 }}</span>{{ $label }}
                    </li>
                @endforeach
            </ol>
        </div>
        <dl class="mt-6 grid grid-cols-2 gap-3 sm:grid-cols-4">
            @php
                $queueAll = $queueCount + ($attractionsEnabled ? $attractionQueueCount : 0) + ($activitiesEnabled ? $activityQueueCount : 0);
                // "3 blog · 2 yer · 4 aktivite"
                $split = fn ($blogs, $attractions, $activities) => __(':blogs blog · :attractions yer · :activities aktivite', ['blogs' => $blogs, 'attractions' => $attractions, 'activities' => $activities]);
                if ($day) {
                    $planItems = collect($dayPlan)->pluck('item');
                    $planActs = $planItems->filter(fn ($i) => $i instanceof \App\Models\Activity)->count();
                    $planAttrs = $planItems->filter(fn ($i) => $i instanceof \App\Models\Attraction)->count();
                    $okPins = $dayPins->whereNotNull('pin_id');
                    $okActs = $okPins->whereNotNull('activity_id')->count();
                    $okAttrs = $okPins->whereNotNull('attraction_id')->count();
                    $times = collect($dayPlan)->pluck('at');
                    // sıra bitişi: bugün kalanlar + sonrası günde $daily
                    $todayLeft = $day->isToday() ? count($dayPlan) : max(0, $daily - $sentToday);
                    $finish = now()->addDays((int) ceil(max(0, $queueAll - $todayLeft) / max(1, $daily)));
                }
                $cards = !$day ? [
                    [__('Sırada (yeni)'), $queueAll, ($activitiesEnabled || $attractionsEnabled ? $split($queueCount, $attractionsEnabled ? $attractionQueueCount : 0, $activitiesEnabled ? $activityQueueCount : 0) : __('yayında, kapaklı')) . ($perItem > 1 ? ' · ' . __(':count tekrar pin hazır', ['count' => $repinDue]) : '')],
                    [__('Gönderilen pin'), $sentPins, $split($sentPinsBy['blog'] ?? 0, $sentPinsBy['attraction'] ?? 0, $sentPinsBy['activity'] ?? 0) . ' · ' . __(':count kayıt', ['count' => $sentBlogs + $sentAttractions + $sentActivities])],
                    [__('Gönderilemeyen'), $failing->count(), __('aşağıda listede')],
                    [__('Kapak resmi yok'), $noCover, __('resim eklenince sıraya girer')],
                ] : ($day->isFuture() ? [
                    [__('O gün gidecek'), count($dayPlan), $split(count($dayPlan) - $planActs - $planAttrs, $planAttrs, $planActs)],
                    [__('Saatler'), $times->isNotEmpty() ? $times->first()->format('H:i') . '–' . $times->last()->format('H:i') : '—', __('yaklaşık saatte bir')],
                    [__('O güne kadar gidecek'), $planBefore, __('bugünden o güne kadar, o gün hariç')],
                    [__('O günden sonra sırada'), max(0, $queueAll - $planBefore - count($dayPlan)), __('sıra :date bitiyor', ['date' => $finish->format('d.m.Y')])],
                ] : [
                    [__('Gitti'), $okPins->count(), $split($okPins->count() - $okActs - $okAttrs, $okAttrs, $okActs)],
                    [__('Bugün daha gidecek'), $day->isToday() ? count($dayPlan) : '—', $day->isToday() ? __('aşağıda saatleriyle') : __('geçmiş gün')],
                    [__('Hata'), $dayPins->whereNull('pin_id')->count(), __('o gün gönderilemeyen')],
                    [__('Elle gönderilen'), $dayPins->where('manual', true)->whereNotNull('pin_id')->count(), __('sırayı beklemeden')],
                ]);
            @endphp
            @foreach ($cards as [$label, $value, $hint])
                <div class="rounded-2xl bg-white/12 px-4 py-3 ring-1 ring-white/20 backdrop-blur-sm">
                    <dt class="text-xs font-semibold text-white/75">{{ $label }}</dt>
                    <dd class="mt-0.5 text-2xl font-extrabold tabular-nums">{{ $value }}</dd>
                    <dd class="text-[11px] text-white/70">{{ $hint }}</dd>
                </div>
            @endforeach
        </dl>
    </div>

    @if ($day)
        @php
            $rows = collect($dayPins)->map(fn ($pin) => ['at' => $pin->created_at, 'title' => $pin->title(), 'thumb' => $pin->thumb(), 'kind' => $pin->kind(), 'status' => $pin->pin_id ? 'sent' : 'failed', 'manual' => $pin->manual, 'url' => $pin->url(), 'error' => $pin->error])
                ->concat(collect($dayPlan)->map(fn ($row) => ['at' => $row['at'], 'status' => 'planned', 'manual' => false, 'url' => null, 'error' => null] + match (true) {
                    $row['item'] instanceof \App\Models\Activity => ['title' => $row['item']->getTranslation('name', 'en', false), 'thumb' => $row['item']->cover?->url('sm'), 'kind' => __('Aktivite')],
                    $row['item'] instanceof \App\Models\Attraction => ['title' => $row['item']->getTranslation('name', 'en', false), 'thumb' => $row['item']->imageUrl('sm'), 'kind' => __('Yer')],
                    default => ['title' => $row['item']->getTranslation('title', 'en', false), 'thumb' => $row['item']->coverUrl('sm'), 'kind' => __('Blog')],
                })->map(fn ($r, $i) => ($dayPlan[$i]['round'] ?? 1) > 1 ? ['kind' => $r['kind'] . ' · ' . __(':n. pin (yeni resim ve başlık)', ['n' => $dayPlan[$i]['round']])] + $r : $r));
        @endphp
        <x-admin.card class="mt-6 overflow-hidden">
            <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 px-6 py-4">
                <div>
                    <h2 class="text-sm font-semibold text-slate-900">{{ __(':date günü', ['date' => $day->format('d.m.Y')]) }}</h2>
                    <p class="text-xs text-slate-500">{{ $dayPlan ? __('Sıradakiler bu sırayla ve bu saatlerde gider.') : __('O gün yapılan gönderimler.') }}</p>
                </div>
                <span class="rounded-full bg-slate-100 px-2.5 py-1 text-xs font-semibold tabular-nums text-slate-600">{{ $rows->count() }}</span>
            </div>
            <ul class="max-h-[26rem] divide-y divide-slate-100 overflow-y-auto overscroll-contain">
                @forelse ($rows as $row)
                    <li class="flex items-center gap-3 px-6 py-3">
                        <span class="w-12 shrink-0 text-sm font-semibold tabular-nums text-slate-500">{{ $row['at']->format('H:i') }}</span>
                        @if ($row['thumb'])
                            <img data-zoom src="{{ $row['thumb'] }}" alt="" loading="lazy" class="h-11 w-14 shrink-0 rounded-lg object-cover ring-1 ring-slate-200" />
                        @endif
                        <div class="min-w-0 flex-1">
                            <p class="line-clamp-1 text-sm font-medium text-slate-800">{{ $row['title'] ?? '—' }}</p>
                            <p class="text-[11px] text-slate-400">{{ $row['kind'] }}@if ($row['status'] !== 'planned') · {{ $row['manual'] ? __('elle') : __('otomatik') }}@endif</p>
                            @if ($row['status'] === 'failed' && $row['error'])
                                <p class="line-clamp-1 text-[11px] text-red-600">{{ $row['error'] }}</p>
                            @endif
                        </div>
                        @if ($row['status'] === 'sent')
                            <a href="{{ $row['url'] }}" target="_blank" rel="noopener" class="shrink-0 rounded-full bg-emerald-50 px-2.5 py-1 text-xs font-semibold text-emerald-700 hover:underline">{{ __('Gitti') }} ↗</a>
                        @elseif ($row['status'] === 'failed')
                            <span class="shrink-0 rounded-full bg-red-50 px-2.5 py-1 text-xs font-semibold text-red-700">{{ __('Hata') }}</span>
                        @else
                            <span class="shrink-0 rounded-full bg-amber-50 px-2.5 py-1 text-xs font-semibold text-amber-700">{{ __('Sırada') }}</span>
                        @endif
                    </li>
                @empty
                    <li class="px-6 py-8 text-center text-sm text-slate-500">
                        {{ $day->isFuture() && !$enabled ? __('Otomatik gönderim kapalı; bu gün bir şey gitmez.') : __('Bu gün için gönderim yok.') }}
                    </li>
                @endforelse
            </ul>
        </x-admin.card>
    @endif

    @if ($pausedUntil)
        <div class="mt-6 flex flex-wrap items-start justify-between gap-4 rounded-2xl bg-amber-50 p-5 ring-1 ring-amber-200">
            <div class="min-w-0 flex-1">
                <p class="text-sm font-semibold text-amber-900">{{ __('Pinterest uyardı: sıra :date saatine kadar bekliyor', ['date' => $pausedUntil->format('d.m H:i')]) }}</p>
                <p class="mt-1 text-sm text-amber-800">{{ __('Pinterest çok hızlı ya da spam gibi bulduğunu söyledi; hesabı korumak için otomatik gönderim kendiliğinden durdu ve süre bitince devam edecek. Tekrar olursa bekleme uzar.') }}</p>
                @if ($pauseReason)
                    <p class="mt-1 line-clamp-2 text-xs text-amber-700">{{ $pauseReason }}</p>
                @endif
            </div>
            <form method="POST" action="{{ route('pinterest.resume') }}" data-confirm="{{ __('Beklemeden devam edilsin mi? Pinterest uyarısı sürüyorsa hesap kısıtlanabilir.') }}">
                @csrf
                <button type="submit" class="inline-flex items-center gap-2 rounded-xl bg-white px-3.5 py-2 text-sm font-semibold text-amber-800 ring-1 ring-amber-200 transition hover:bg-amber-100">{{ __('Şimdi devam et') }}</button>
            </form>
        </div>
    @endif

    @if ($trialBlocked)
        <div class="mt-6 rounded-2xl bg-amber-50 p-5 ring-1 ring-amber-200">
            <p class="text-sm font-semibold text-amber-900">{{ __('Pinterest onayı bekleniyor: uygulama "Trial" erişimde') }}</p>
            <p class="mt-1 text-sm text-amber-800">{{ __('Pinterest bu seviyede gerçek pin açtırmıyor. developers.pinterest.com › Uygulamalarım › uygulaman › "Erişimi yükseltin" ile Standard erişim iste. Otomatik gönderim durduruldu; bloglar deneme hakkı harcamadan sırada bekliyor. Onay gelince aşağıda "Otomatik gönderim açık"ı işaretleyip kaydet.') }}</p>
        </div>
    @endif

    {{-- GÖNDERİLEMEYENLER --}}
    @if ($failing->isNotEmpty())
        <x-admin.card class="mt-6 overflow-hidden">
            <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 bg-red-50/60 px-6 py-4">
                <div>
                    <h2 class="text-sm font-semibold text-red-800">{{ __('Gönderilemeyenler (:count)', ['count' => $failing->count()]) }}</h2>
                    <p class="text-xs text-red-700/80">{{ __(':hours saat sonra kendiliğinden yeniden denenir (en fazla :max kez). İstersen hemen gönder.', ['hours' => $retryHours, 'max' => $maxTries]) }}</p>
                </div>
                <form method="POST" action="{{ route('pinterest.retry') }}">
                    @csrf
                    <button type="submit" class="inline-flex items-center gap-2 rounded-xl bg-white px-3.5 py-2 text-sm font-semibold text-red-700 ring-1 ring-red-200 transition hover:bg-red-50">{{ __('Hepsini yeniden sıraya al') }}</button>
                </form>
            </div>
            <ul class="divide-y divide-slate-100">
                @foreach ($failing as $blog)
                    @php
                        $last = $blog->pinterestPins->first();
                    @endphp
                    <li class="flex flex-wrap items-center gap-4 px-6 py-3.5">
                        @if ($url = $thumb($blog))
                            <img data-zoom src="{{ $url }}" alt="" loading="lazy" class="h-12 w-16 shrink-0 rounded-lg object-cover ring-1 ring-slate-200" />
                        @else
                            <span class="grid h-12 w-16 shrink-0 place-items-center rounded-lg bg-slate-100 text-[10px] font-semibold text-slate-400">{{ __('Resim yok') }}</span>
                        @endif
                        <div class="min-w-0 flex-1">
                            <a href="{{ route('blogs.edit', $blog) }}" class="line-clamp-1 text-sm font-semibold text-slate-900 hover:text-brand-900 hover:underline">{{ $blog->getTranslation('title', 'en', false) }}</a>
                            <p class="mt-0.5 line-clamp-2 text-xs text-red-600">{{ $last?->error }}</p>
                            <p class="text-[11px] text-slate-400">{{ __(':count deneme · son: :date', ['count' => $blog->pinterest_pins_count, 'date' => $last?->created_at->format('d.m H:i')]) }}</p>
                        </div>
                        @if ($blog->cover_path && $connected)
                            <form method="POST" action="{{ route('pinterest.send', $blog) }}">
                                @csrf
                                <button type="submit" class="{{ $red }} !px-3.5 !py-2">{{ __('Şimdi gönder') }}</button>
                            </form>
                        @endif
                    </li>
                @endforeach
            </ul>
        </x-admin.card>
    @endif

    <div class="mt-6 grid gap-6 lg:grid-cols-2">
        {{-- SIRADAKİLER --}}
        <x-admin.card class="overflow-hidden">
            <div class="flex items-center justify-between gap-3 border-b border-slate-100 px-6 py-4">
                <div>
                    <h2 class="text-sm font-semibold text-slate-900">{{ __('Sıradaki bloglar') }}</h2>
                    <p class="text-xs text-slate-500">{{ __('Yayın tarihine göre eskiden yeniye.') }}</p>
                </div>
                <span class="rounded-full bg-slate-100 px-2.5 py-1 text-xs font-semibold tabular-nums text-slate-600">{{ $queueCount }}</span>
            </div>
            <ul class="max-h-[26rem] divide-y divide-slate-100 overflow-y-auto overscroll-contain">
                @forelse ($next as $blog)
                    <li class="flex items-center gap-3 px-6 py-3">
                        <img data-zoom src="{{ $thumb($blog) }}" alt="" loading="lazy" class="h-11 w-14 shrink-0 rounded-lg object-cover ring-1 ring-slate-200" />
                        <div class="min-w-0 flex-1">
                            <a href="{{ route('blogs.edit', $blog) }}" class="line-clamp-1 text-sm font-medium text-slate-800 hover:text-brand-900 hover:underline">{{ $blog->getTranslation('title', 'en', false) }}</a>
                            <p class="text-[11px] text-slate-400">{{ $blog->published_at?->format('d.m.Y') }}</p>
                        </div>
                        @if ($connected)
                            <form method="POST" action="{{ route('pinterest.send', $blog) }}">
                                @csrf
                                <button type="submit" class="rounded-lg px-2.5 py-1.5 text-xs font-semibold text-[#e60023] ring-1 ring-[#e60023]/25 transition hover:bg-red-50">{{ __('Şimdi gönder') }}</button>
                            </form>
                        @endif
                    </li>
                @empty
                    <li class="px-6 py-8 text-center text-sm text-slate-500">{{ $noCover ? __('Sırada blog yok. :count yayındaki blogun kapak resmi eksik.', ['count' => $noCover]) : __('Sırada blog yok.') }}</li>
                @endforelse
            </ul>
        </x-admin.card>

        {{-- SIRADAKİ YERLER --}}
        @if ($attractionsEnabled)
            <x-admin.card class="overflow-hidden">
                <div class="flex items-center justify-between gap-3 border-b border-slate-100 px-6 py-4">
                    <div>
                        <h2 class="text-sm font-semibold text-slate-900">{{ __('Sıradaki yerler') }}</h2>
                        <p class="text-xs text-slate-500">{{ __('Sitede görünen, resimli yer sayfaları; şehir şehir. Sıra: blog, yer, blog, aktivite.') }}</p>
                    </div>
                    <span class="rounded-full bg-slate-100 px-2.5 py-1 text-xs font-semibold tabular-nums text-slate-600">{{ $attractionQueueCount }}</span>
                </div>
                <ul class="max-h-[26rem] divide-y divide-slate-100 overflow-y-auto overscroll-contain">
                    @forelse ($nextAttractions as $attraction)
                        <li class="flex items-center gap-3 px-6 py-3">
                            <img data-zoom src="{{ $attraction->imageUrl('sm') }}" alt="" loading="lazy" class="h-11 w-14 shrink-0 rounded-lg object-cover ring-1 ring-slate-200" />
                            <div class="min-w-0 flex-1">
                                <a href="{{ route('attractions.edit', $attraction) }}" class="line-clamp-1 text-sm font-medium text-slate-800 hover:text-brand-900 hover:underline">{{ $attraction->getTranslation('name', 'en', false) }}</a>
                                <p class="text-[11px] text-slate-400">{{ $attraction->city?->name }}</p>
                            </div>
                            @if ($connected)
                                <form method="POST" action="{{ route('pinterest.send-attraction', $attraction) }}">
                                    @csrf
                                    <button type="submit" class="rounded-lg px-2.5 py-1.5 text-xs font-semibold text-[#e60023] ring-1 ring-[#e60023]/25 transition hover:bg-red-50">{{ __('Şimdi gönder') }}</button>
                                </form>
                            @endif
                        </li>
                    @empty
                        <li class="px-6 py-8 text-center text-sm text-slate-500">{{ __('Sırada yer yok.') }}</li>
                    @endforelse
                </ul>
            </x-admin.card>
        @endif

        {{-- SIRADAKİ AKTİVİTELER --}}
        @if ($activitiesEnabled)
            <x-admin.card class="overflow-hidden">
                <div class="flex items-center justify-between gap-3 border-b border-slate-100 px-6 py-4">
                    <div>
                        <h2 class="text-sm font-semibold text-slate-900">{{ __('Sıradaki aktiviteler') }}</h2>
                        <p class="text-xs text-slate-500">{{ __('Sitede görünen, resimli aktiviteler; popülerler önce. Sıra: blog, yer, blog, aktivite.') }}</p>
                    </div>
                    <span class="rounded-full bg-slate-100 px-2.5 py-1 text-xs font-semibold tabular-nums text-slate-600">{{ $activityQueueCount }}</span>
                </div>
                <ul class="max-h-[26rem] divide-y divide-slate-100 overflow-y-auto overscroll-contain">
                    @forelse ($nextActivities as $activity)
                        <li class="flex items-center gap-3 px-6 py-3">
                            <img data-zoom src="{{ $activity->cover?->url('sm') }}" alt="" loading="lazy" class="h-11 w-14 shrink-0 rounded-lg object-cover ring-1 ring-slate-200" />
                            <div class="min-w-0 flex-1">
                                <a href="{{ route('activities.edit', $activity) }}" class="line-clamp-1 text-sm font-medium text-slate-800 hover:text-brand-900 hover:underline">{{ $activity->getTranslation('name', 'en', false) }}</a>
                                <p class="text-[11px] text-slate-400">{{ $activity->city?->name }}@if ($activity->is_popular) · {{ __('popüler') }}@endif</p>
                            </div>
                            @if ($connected)
                                <form method="POST" action="{{ route('pinterest.send-activity', $activity) }}">
                                    @csrf
                                    <button type="submit" class="rounded-lg px-2.5 py-1.5 text-xs font-semibold text-[#e60023] ring-1 ring-[#e60023]/25 transition hover:bg-red-50">{{ __('Şimdi gönder') }}</button>
                                </form>
                            @endif
                        </li>
                    @empty
                        <li class="px-6 py-8 text-center text-sm text-slate-500">{{ __('Sırada aktivite yok.') }}</li>
                    @endforelse
                </ul>
            </x-admin.card>
        @endif

        {{-- TEKRAR PİN SIRASI --}}
        @if ($perItem > 1)
            <x-admin.card class="overflow-hidden">
                <div class="flex items-center justify-between gap-3 border-b border-slate-100 px-6 py-4">
                    <div>
                        <h2 class="text-sm font-semibold text-slate-900">{{ __('Tekrar pin sırası') }}</h2>
                        <p class="text-xs text-slate-500">{{ __('Yeniler bitince gider: her seferinde başka resim ve başka başlık, aynı kayıt en az :gap gün arayla (tek resimli kayıt en fazla 2 pin, :single gün arayla).', ['gap' => $minGap, 'single' => $singleGap]) }}</p>
                    </div>
                    <span class="rounded-full bg-slate-100 px-2.5 py-1 text-xs font-semibold tabular-nums text-slate-600">{{ $repins->count() }}</span>
                </div>
                <ul class="max-h-[26rem] divide-y divide-slate-100 overflow-y-auto overscroll-contain">
                    @forelse ($repins as $row)
                        @php
                            $item = $row['item'];
                            [$title, $img, $edit, $sendRoute] = match ($row['type']) {
                                'activity' => [$item->getTranslation('name', 'en', false), $item->cover?->url('sm'), route('activities.edit', $item), route('pinterest.send-activity', $item)],
                                'attraction' => [$item->getTranslation('name', 'en', false), $item->imageUrl('sm'), route('attractions.edit', $item), route('pinterest.send-attraction', $item)],
                                default => [$item->getTranslation('title', 'en', false), $item->coverUrl('sm'), route('blogs.edit', $item), route('pinterest.send', $item)],
                            };
                            $due = !$row['next']->isFuture();
                        @endphp
                        <li class="flex items-center gap-3 px-6 py-3">
                            @if ($img)
                                <img data-zoom src="{{ $img }}" alt="" loading="lazy" class="h-11 w-14 shrink-0 rounded-lg object-cover ring-1 ring-slate-200" />
                            @endif
                            <div class="min-w-0 flex-1">
                                <a href="{{ $edit }}" class="line-clamp-1 text-sm font-medium text-slate-800 hover:text-brand-900 hover:underline">{{ $title }}</a>
                                <p class="text-[11px] text-slate-400">{{ $row['kind'] }} · {{ __(':count pin gitti (son :date)', ['count' => $row['count'], 'date' => $row['last']->format('d.m.Y')]) }} · {{ __(':left pin daha', ['left' => $row['left']]) }}</p>
                            </div>
                            @if ($due)
                                <span class="shrink-0 rounded-full bg-emerald-50 px-2.5 py-1 text-xs font-semibold text-emerald-700">{{ __(':n. pin hazır', ['n' => $row['count'] + 1]) }}</span>
                                @if ($connected)
                                    <form method="POST" action="{{ $sendRoute }}">
                                        @csrf
                                        <button type="submit" class="rounded-lg px-2.5 py-1.5 text-xs font-semibold text-[#e60023] ring-1 ring-[#e60023]/25 transition hover:bg-red-50">{{ __('Şimdi gönder') }}</button>
                                    </form>
                                @endif
                            @else
                                <span class="shrink-0 rounded-full bg-slate-100 px-2.5 py-1 text-xs font-semibold tabular-nums text-slate-600">{{ __(':n. pin en erken :date', ['n' => $row['count'] + 1, 'date' => $row['next']->format('d.m.Y')]) }}</span>
                            @endif
                        </li>
                    @empty
                        <li class="px-6 py-8 text-center text-sm text-slate-500">{{ __('Henüz tekrar pinlenecek kayıt yok.') }}</li>
                    @endforelse
                </ul>
            </x-admin.card>
        @endif

        {{-- GÖNDERİLENLER --}}
        <x-admin.card class="overflow-hidden">
            <div class="flex items-center justify-between gap-3 border-b border-slate-100 px-6 py-4">
                <div>
                    <h2 class="text-sm font-semibold text-slate-900">{{ __('Gönderilenler') }}</h2>
                    <p class="text-xs text-slate-500">{{ __('Her pin; tekrar pinler yeni resim ve yeni başlıkla gider.') }}</p>
                </div>
                <span class="rounded-full bg-emerald-50 px-2.5 py-1 text-xs font-semibold tabular-nums text-emerald-700">{{ $sentPins }}</span>
            </div>
            <ul class="max-h-[26rem] divide-y divide-slate-100 overflow-y-auto overscroll-contain">
                @forelse ($sent as $pin)
                    <li class="flex items-center gap-3 px-6 py-3">
                        @if ($url = $pin->thumb())
                            <img data-zoom src="{{ $url }}" alt="" loading="lazy" class="h-11 w-14 shrink-0 rounded-lg object-cover ring-1 ring-slate-200" />
                        @endif
                        <div class="min-w-0 flex-1">
                            <p class="line-clamp-1 text-sm font-medium text-slate-800">{{ $pin->title() ?? '—' }}</p>
                            <p class="text-[11px] text-slate-400">{{ $pin->kind() }} · {{ $pin->created_at->format('d.m.Y H:i') }} · {{ $pin->manual ? __('elle') : __('otomatik') }}@if ($pin->angle) · {{ __('açı: :a', ['a' => \App\Services\PinterestCreative::label($pin->angle)]) }}@endif</p>
                        </div>
                        <a href="{{ $pin->url() }}" target="_blank" rel="noopener" class="shrink-0 text-xs font-semibold text-emerald-700 hover:underline">{{ __('Pini aç') }} ↗</a>
                    </li>
                @empty
                    <li class="px-6 py-8 text-center text-sm text-slate-500">{{ __('Henüz gönderim yok.') }}</li>
                @endforelse
            </ul>
        </x-admin.card>
    </div>

    @if ($boardMap && !$boardId)
        <x-admin.card class="mt-6 p-6">
            <h2 class="text-sm font-semibold text-slate-900">{{ __('Panolar (:count)', ['count' => count($boardMap)]) }}</h2>
            <p class="text-xs text-slate-500">{{ __('Her şehrin blogları kendi panosuna gider.') }}</p>
            <div class="mt-3 flex flex-wrap gap-2">
                @foreach (collect($boardMap)->sortBy('name') as $board)
                    <span class="inline-flex items-center gap-1.5 rounded-full bg-red-50 px-3 py-1 text-xs font-semibold text-[#e60023] ring-1 ring-red-100">
                        <span class="size-1.5 rounded-full bg-[#e60023]"></span>{{ $board['name'] }}
                    </span>
                @endforeach
            </div>
        </x-admin.card>
    @endif

    </div>

    {{-- AYARLAR --}}
    <h2 class="mt-10 text-sm font-bold uppercase tracking-wide text-slate-500">{{ __('Ayarlar') }}</h2>
    <div class="mt-3 grid gap-6 lg:grid-cols-3">
        {{-- 1. UYGULAMA --}}
        <x-admin.card class="p-6">
            <p class="text-xs font-bold text-slate-400">1</p>
            <h3 class="text-sm font-semibold text-slate-900">{{ __('Pinterest uygulaması') }}</h3>
            <p class="mt-1 text-xs leading-relaxed text-slate-500">
                {{ __('developers.pinterest.com › My apps › Connect app ile bir uygulama aç. Uygulamanın ayarlarında "Redirect URI" olarak aşağıdaki adresi ekle; sonra App ID ve App secret key\'i buraya yaz.') }}
            </p>
            <div class="mt-3 flex items-center gap-2 rounded-xl bg-slate-50 px-3 py-2 ring-1 ring-slate-200">
                <code class="min-w-0 flex-1 truncate text-xs text-slate-700">{{ $redirectUri }}</code>
                <button type="button" class="shrink-0 text-xs font-semibold text-brand-900 hover:underline"
                    onclick="navigator.clipboard.writeText(this.previousElementSibling.textContent); this.textContent = @js(__('Kopyalandı ✓'))">{{ __('Kopyala') }}</button>
            </div>
            <form method="POST" action="{{ route('pinterest.app') }}" class="mt-4 space-y-3">
                @csrf @method('PUT')
                <x-admin.input name="app_id" :label="__('App ID')" :value="$appId" required autocomplete="off" />
                <x-admin.input name="app_secret" type="password" :label="__('App secret key')" autocomplete="new-password"
                    :hint="$hasApp ? __('Kayıtlı (şifreli). Değiştirmek istemiyorsan boş bırak.') : __('Şifreli saklanır, bir daha gösterilmez.')" />
                <button type="submit" class="{{ $btn }}">{{ __('Kaydet') }}</button>
            </form>
        </x-admin.card>

        {{-- 2. HESAP --}}
        <x-admin.card class="p-6">
            <p class="text-xs font-bold text-slate-400">2</p>
            <h3 class="text-sm font-semibold text-slate-900">{{ __('Pinterest hesabı') }}</h3>
            @if ($connected)
                <p class="mt-3 inline-flex items-center gap-2 rounded-xl bg-emerald-50 px-3 py-2 text-sm font-semibold text-emerald-700">
                    <span class="size-2 rounded-full bg-emerald-500"></span>{{ $account ? __('Bağlı: @:name', ['name' => $account]) : __('Bağlı') }}
                </p>
                <form method="POST" action="{{ route('pinterest.disconnect') }}" class="mt-3" data-confirm="{{ __('Pinterest bağlantısı kaldırılsın mı? Otomatik gönderim durur.') }}">
                    @csrf @method('DELETE')
                    <button type="submit" class="text-xs font-semibold text-red-600 hover:underline">{{ __('Bağlantıyı kaldır') }}</button>
                </form>
            @else
                <p class="mt-1 text-xs leading-relaxed text-slate-500">{{ __('Düğmeye basınca Pinterest açılır; hesabına sen girip izin verirsin, sonra buraya dönersin.') }}</p>
                @if ($hasApp)
                    <a href="{{ route('pinterest.connect') }}" class="mt-4 {{ $red }}">{{ __('Pinterest\'e bağlan') }}</a>
                @else
                    <p class="mt-3 text-xs font-medium text-amber-700">{{ __('Önce 1. adımdaki uygulama bilgilerini kaydet.') }}</p>
                @endif
            @endif
        </x-admin.card>

        {{-- 3. PANO --}}
        <x-admin.card class="p-6">
            <p class="text-xs font-bold text-slate-400">3</p>
            <h3 class="text-sm font-semibold text-slate-900">{{ __('Pano ve günlük sayı') }}</h3>
            @if ($connected && !$boardReady)
                <p class="mt-2 rounded-xl bg-amber-50 px-3 py-2 text-xs font-medium text-amber-800 ring-1 ring-amber-200">{{ __('Pano açma izni yok: 2. kutuda "Bağlantıyı kaldır" deyip yeniden bağlan; pano otomatik açılır.') }}</p>
            @endif
            @if (!$connected)
                <p class="mt-1 text-xs text-slate-500">{{ __('Bağlandıktan sonra panolarını burada seçersin.') }}</p>
            @elseif ($boardsError)
                <p class="mt-2 text-xs font-medium text-red-600">{{ $boardsError }}</p>
            @else
                <form method="POST" action="{{ route('pinterest.settings') }}" class="mt-3 space-y-3">
                    @csrf @method('PUT')
                    <label class="block">
                        <span class="text-sm font-medium text-slate-700">{{ __('Pano') }}</span>
                        <select name="board_id" class="{{ $field }}">
                            <option value="">{{ __('Otomatik: her şehre kendi panosu') }}</option>
                            @foreach ($boards as $board)
                                <option value="{{ $board['id'] }}" @selected($boardId === $board['id'])>{{ $board['name'] }}</option>
                            @endforeach
                        </select>
                    </label>
                    <p class="-mt-1 text-[11px] text-slate-500">{{ __('Otomatikte "Rome Travel Guide" gibi şehir panoları kullanılır; yoksa Pinterest\'te açılır. Şehri olmayan yazılar ":name" panosuna gider. Bir pano seçersen hepsi o panoya gider.', ['name' => $autoBoard]) }}</p>
                    <x-admin.input name="daily" type="number" :label="__('Günde kaç gönderim')" :value="$daily" min="1" :max="$dailyMax" required
                        :hint="__('Bloglar, yerler ve aktiviteler toplamı; 09:00–21:00 arasına yayılır. Önerilen :default, en fazla :max (fazlası Pinterest\'te spam gibi görünür).', ['default' => $dailyDefault, 'max' => $dailyMax])" />
                    <label class="block">
                        <span class="text-sm font-medium text-slate-700">{{ __('Bir kayıt en fazla kaç kez pinlensin') }}</span>
                        <select name="per_item" class="{{ $field }}">
                            @for ($i = 1; $i <= $perItemMax; $i++)
                                <option value="{{ $i }}" @selected($perItem === $i)>{{ $i === 1 ? __('1 (sadece bir kez)') : $i }}</option>
                            @endfor
                        </select>
                    </label>
                    <p class="-mt-1 text-[11px] text-slate-500">{{ __('Önce hiç gitmemişler gider. Sonraki pinler her seferinde başka resim ve kaydın kendi metninden başka başlıkla, aynı kayıt en az :gap gün arayla. Tek resimli kayıt en fazla 2 pin.', ['gap' => $minGap]) }}</p>
                    <label class="flex items-center gap-2 text-sm font-medium text-slate-700">
                        <input type="hidden" name="country_boards" value="0">
                        <input type="checkbox" name="country_boards" value="1" @checked($countryBoards) class="size-4 accent-[#e60023]">
                        {{ __('Tekrar pinlerin bir kısmı ülke panosuna gitsin ("Italy Travel Guide")') }}
                    </label>
                    <label class="flex items-center gap-2 text-sm font-medium text-slate-700">
                        <input type="hidden" name="attractions" value="0">
                        <input type="checkbox" name="attractions" value="1" @checked($attractionsEnabled) class="size-4 accent-[#e60023]">
                        {{ __('Yer sayfalarını da gönder') }}
                    </label>
                    <label class="flex items-center gap-2 text-sm font-medium text-slate-700">
                        <input type="hidden" name="activities" value="0">
                        <input type="checkbox" name="activities" value="1" @checked($activitiesEnabled) class="size-4 accent-[#e60023]">
                        {{ __('Aktiviteleri de gönder') }}
                    </label>
                    <p class="-mt-1 text-[11px] text-slate-500">{{ __('Sıra: blog, yer, blog, aktivite… Bloglar her zaman önce; bir tür biterse sıradaki devam eder, günlük toplam değişmez.') }}</p>
                    <label class="flex items-center gap-2 text-sm font-medium text-slate-700">
                        <input type="hidden" name="enabled" value="0">
                        <input type="checkbox" name="enabled" value="1" @checked($enabled) class="size-4 accent-[#e60023]">
                        {{ __('Otomatik gönderim açık') }}
                    </label>
                    <button type="submit" class="{{ $btn }}">{{ __('Kaydet') }}</button>
                </form>
            @endif
        </x-admin.card>
    </div>
@endsection
