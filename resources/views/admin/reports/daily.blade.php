@extends('layouts.admin')

@section('title', 'Günlük rapor')

@php
    use App\Http\Controllers\ActivityLogController;
    use App\Support\ActivityLogger;

    $pill = [
        'ok' => ['Tamam', 'bg-emerald-50 text-emerald-700 ring-emerald-200', 'bg-emerald-500'],
        'warn' => ['Uyarı', 'bg-amber-50 text-amber-800 ring-amber-200', 'bg-amber-500'],
        'partial' => ['Eksik', 'bg-amber-50 text-amber-800 ring-amber-200', 'bg-amber-500'],
        'missing' => ['Hiç çalışmadı', 'bg-red-50 text-red-700 ring-red-200', 'bg-red-500'],
        'error' => ['Hata', 'bg-red-50 text-red-700 ring-red-200', 'bg-red-500'],
        'notyet' => ['Henüz kurulmamıştı', 'bg-slate-100 text-slate-600 ring-slate-200', 'bg-slate-300'],
        'none' => ['Paylaşım yok', 'bg-slate-100 text-slate-600 ring-slate-200', 'bg-slate-300'],
        'paused' => ['Kapalı', 'bg-slate-100 text-slate-600 ring-slate-200', 'bg-slate-300'],
        'off' => ['Bağlı değil', 'bg-slate-100 text-slate-500 ring-slate-200', 'bg-slate-300'],
    ];
    $badge = [
        'emerald' => 'bg-emerald-50 text-emerald-700 ring-emerald-200',
        'sky' => 'bg-sky-50 text-sky-700 ring-sky-200',
        'rose' => 'bg-rose-50 text-rose-700 ring-rose-200',
        'purple' => 'bg-purple-50 text-purple-700 ring-purple-200',
        'slate' => 'bg-slate-100 text-slate-600 ring-slate-200',
        'amber' => 'bg-amber-50 text-amber-800 ring-amber-200',
        'indigo' => 'bg-indigo-50 text-indigo-700 ring-indigo-200',
    ];
    $actions = ActivityLogController::ACTIONS;
    $isToday = $day->isToday();
    $dayName = $isToday ? __('Bugün') : ($day->isYesterday() ? __('Dün') : $day->translatedFormat('l'));

    $tasksOk = $tasks->where('status', 'ok')->count();
    $tasksBad = $tasks->whereIn('status', ['error', 'missing'])->count();
    $active = $channels->whereNotIn('status', ['off', 'paused']);
    $sentTotal = $channels->sum('sent');
    $errorTotal = $channels->sum('errors');
    $workTotal = $team->sum('total');
    $problems = $tasksBad + $active->whereIn('status', ['error', 'missing'])->count() + $failedJobs->count() + (($translation['stalled'] ?? false) ? 1 : 0);
@endphp

@section('header')
    <x-admin.page-header :title="__('Günlük rapor')" :breadcrumb="['Yönetim' => route('management.index')]"
        :description="__('Seçilen günde görevler (cron) çalıştı mı, sosyal medyaya ne gitti, ekip panelde ne yaptı. Her gün açılınca dünü gösterir.')">
        <x-slot:icon><path d="M9 4h6a1 1 0 0 1 1 1v1H8V5a1 1 0 0 1 1-1Z" /><path d="M8 5H6a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V7a2 2 0 0 0-2-2h-2" /><path d="m8.5 12.5 2 2 4-4M8.5 17h7" /></x-slot:icon>

        <form method="GET" action="{{ route('reports.daily') }}" class="flex items-center gap-2">
            <a href="{{ route('reports.daily', ['tarih' => $prev->toDateString()]) }}" class="grid size-10 place-items-center rounded-xl border border-slate-200 bg-white text-slate-600 transition hover:bg-slate-50" title="{{ __('Önceki gün') }}">
                <svg class="size-4 rtl:rotate-180" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m15 18-6-6 6-6" /></svg>
            </a>
            <input type="date" name="tarih" value="{{ $day->toDateString() }}" max="{{ now()->toDateString() }}" onchange="this.form.submit()"
                class="h-10 rounded-xl border border-slate-200 bg-white px-3 text-sm text-slate-700 outline-none focus:border-brand-900 focus:ring-4 focus:ring-brand-900/10">
            @if ($next)
                <a href="{{ route('reports.daily', ['tarih' => $next->toDateString()]) }}" class="grid size-10 place-items-center rounded-xl border border-slate-200 bg-white text-slate-600 transition hover:bg-slate-50" title="{{ __('Sonraki gün') }}">
                    <svg class="size-4 rtl:rotate-180" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m9 18 6-6-6-6" /></svg>
                </a>
            @endif
            @unless ($isToday)
                <a href="{{ route('reports.daily', ['tarih' => now()->toDateString()]) }}" class="inline-flex h-10 items-center rounded-xl border border-slate-200 bg-white px-3 text-sm font-medium text-slate-600 transition hover:bg-slate-50">{{ __('Bugün') }}</a>
            @endunless
        </form>
    </x-admin.page-header>
@endsection

@section('content')
    <div class="space-y-6">

        {{-- Günün özeti --}}
        <div @class(['rounded-2xl px-5 py-4 text-sm ring-1', 'bg-emerald-50 text-emerald-800 ring-emerald-200' => !$problems, 'bg-red-50 text-red-800 ring-red-200' => $problems])>
            <p class="font-semibold">
                {{ $dayName }} · {{ $day->translatedFormat('j F Y') }}
                @if ($isToday) <span class="font-normal">{{ __('(şu ana kadar)') }}</span> @endif
            </p>
            <p class="mt-1">
                @if ($problems)
                    {{ __('Bakılması gereken :n konu var; kırmızı satırlara bak.', ['n' => $problems]) }}
                @else
                    {{ __('Her şey yolunda: görevler çalıştı, hata yok.') }}
                @endif
            </p>
        </div>

        {{-- Gömülü araçlar: o gün ilk kez görülen siteler (App\Services\EmbedUsageStats) --}}
        @if ($embeds['new']->isNotEmpty())
            <a href="{{ route('embed-usage.index') }}" class="block rounded-2xl bg-gradient-to-r from-amber-50 to-orange-50 px-5 py-4 text-sm text-amber-900 ring-1 ring-amber-200 transition hover:ring-amber-300">
                <span class="font-semibold">{{ __('Yeni widget kullanan site') }}:</span> {{ $embeds['new']->pluck('host')->implode(', ') }}
                <span class="text-amber-700">· {{ __('o gün :n görüntüleme', ['n' => number_format($embeds['views'], 0, ',', '.')]) }} →</span>
            </a>
        @endif

        {{-- Robotlar: Googlebot ve en çok okuyan yapay zekâ botu (App\Services\BotTrafficStats); trafiğe eklenmez --}}
        @if ($bots['total'] > 0)
            <a href="{{ route('bot-traffic.index') }}" class="flex flex-wrap items-center gap-x-2 gap-y-1 rounded-2xl bg-gradient-to-r from-sky-50 to-indigo-50 px-5 py-3 text-sm text-sky-900 ring-1 ring-sky-200 transition hover:ring-sky-300">
                <span class="font-semibold">{{ __('Robotlar') }}:</span>
                <span>{{ __('Googlebot :n istek', ['n' => number_format($bots['google'], 0, ',', '.')]) }}@if ($bots['google_verified'] + $bots['google_fake'] > 0) ({{ __(':v doğrulandı', ['v' => number_format($bots['google_verified'], 0, ',', '.')]) }}@if ($bots['google_fake']), <span class="font-semibold text-rose-700">{{ __(':f sahte', ['f' => number_format($bots['google_fake'], 0, ',', '.')]) }}</span>@endif)@endif</span>
                @if ($bots['top_ai'])
                    <span>· {{ __('en çok okuyan yapay zekâ: :bot (:n)', ['bot' => $bots['top_ai'], 'n' => number_format($bots['top_ai_hits'], 0, ',', '.')]) }}</span>
                @endif
                <span class="text-sky-700">· {{ __('toplam :n robot isteği, trafiğe eklenmez', ['n' => number_format($bots['total'], 0, ',', '.')]) }} →</span>
            </a>
        @endif

        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-6">
            <x-admin.card class="p-5">
                <p class="text-sm font-medium text-slate-500">{{ __('Görevler (cron)') }}</p>
                <p class="mt-2 text-3xl font-semibold tabular-nums {{ $tasksBad ? 'text-red-700' : 'text-slate-900' }}">{{ $tasksOk }}<span class="text-lg text-slate-400">/{{ $tasks->count() }}</span></p>
                <p class="mt-1 text-xs text-slate-500">{{ $tasksBad ? __(':n görevde sorun', ['n' => $tasksBad]) : __('Sorunsuz çalıştı') }}</p>
            </x-admin.card>
            <x-admin.card class="p-5">
                <p class="text-sm font-medium text-slate-500">{{ __('Sosyal medya') }}</p>
                <p class="mt-2 text-3xl font-semibold tabular-nums text-slate-900">{{ $sentTotal }}</p>
                <p class="mt-1 text-xs {{ $errorTotal ? 'text-red-600' : 'text-slate-500' }}">{{ $errorTotal ? __(':n paylaşım · :e hata', ['n' => $sentTotal, 'e' => $errorTotal]) : __('paylaşım gitti') }}</p>
            </x-admin.card>
            <x-admin.card class="p-5">
                <p class="text-sm font-medium text-slate-500">{{ __('Ekibin işleri') }}</p>
                <p class="mt-2 text-3xl font-semibold tabular-nums text-slate-900">{{ $workTotal }}</p>
                <p class="mt-1 text-xs text-slate-500">{{ __(':n kişi · ekleme, değişiklik, çeviri', ['n' => $team->where('total', '>', 0)->count()]) }}</p>
            </x-admin.card>
            <x-admin.card class="p-5">
                <p class="text-sm font-medium text-slate-500">{{ __('Ziyaretçi') }}</p>
                <p class="mt-2 text-3xl font-semibold tabular-nums text-slate-900">{{ number_format($visitors, 0, ',', '.') }}</p>
                <p class="mt-1 text-xs text-slate-500">{{ __(':n sayfa görüntüleme', ['n' => number_format($visits, 0, ',', '.')]) }}</p>
            </x-admin.card>
            <x-admin.card class="p-5">
                <p class="text-sm font-medium text-slate-500">{{ __('Partner tıklaması') }}</p>
                <p class="mt-2 text-3xl font-semibold tabular-nums text-slate-900">{{ number_format($clicks, 0, ',', '.') }}</p>
                <p class="mt-1 text-xs text-slate-500">{{ __('satın alma sayfasına gidiş') }}</p>
                @if ($clicks) <p class="mt-0.5 text-xs text-slate-500">{{ \App\Models\AffiliateClick::typeSummary($clickTypes) }}</p> @endif
                @if ($hotelClicks['sites'])
                    <p class="mt-0.5 text-xs text-slate-500">{{ __('Otelde en çok') }}: {{ array_key_first($hotelClicks['cities']) }} ({{ reset($hotelClicks['cities']) }}) · {{ array_key_first($hotelClicks['sites']) }} ({{ reset($hotelClicks['sites']) }})</p>
                @endif
            </x-admin.card>
            {{-- Çeviri: o gün çevrilen kayıt / dil, şu an sırada olan ve tahmini bitiş (App\Support\TranslationQueue) --}}
            @if ($translation)
                <a href="{{ route('translations.index') }}" class="group block">
                    <x-admin.card @class(['h-full p-5 transition group-hover:ring-1 group-hover:ring-purple-200', 'ring-2 ring-red-300' => $translation['stalled']])>
                        <p class="text-sm font-medium text-slate-500">{{ __('Çeviri') }}</p>
                        <p class="mt-2 text-3xl font-semibold tabular-nums text-slate-900">{{ number_format($translation['records'], 0, ',', '.') }}</p>
                        <p class="mt-1 text-xs text-slate-500">{{ __('kayıt çevrildi · :l dil', ['l' => number_format($translation['locales'], 0, ',', '.')]) }}</p>
                        <p @class(['mt-0.5 text-xs', 'font-semibold text-red-600' => $translation['stalled'], 'text-slate-500' => !$translation['stalled']])>
                            {{ $translation['stalled'] ? __('Sıra durdu! :n kayıt bekliyor', ['n' => $translation['pending']]) : __('sırada :n · saatte :r', ['n' => number_format($translation['pending'], 0, ',', '.'), 'r' => $translation['rate']]) }}
                            @if ($translation['errors'] || $translation['throttled']) · {{ __(':e hata, :t Google yavaşlatma', ['e' => $translation['errors'], 't' => $translation['throttled']]) }} @endif
                        </p>
                    </x-admin.card>
                </a>
            @endif
            {{-- Yapay zekâ: botların okuduğu sayfa (soru üzerine olanlar ayrı) ve ChatGPT, Perplexity… gönderdiği kişiler --}}
            <a href="{{ route('ai-visibility.index') }}" class="group block" title="{{ $ai['bots']->map(fn ($h, $b) => $b . ': ' . $h)->implode(' · ') }}">
                <x-admin.card class="h-full p-5 transition group-hover:ring-1 group-hover:ring-fuchsia-200">
                    <p class="text-sm font-medium text-slate-500">{{ __('Yapay zekâ') }}</p>
                    <p class="mt-2 text-3xl font-semibold tabular-nums text-slate-900">{{ number_format($ai['hits'], 0, ',', '.') }}</p>
                    <p class="mt-1 text-xs text-slate-500">{{ __('bot okuması (:u soru üzerine)', ['u' => number_format($ai['kinds']['user'], 0, ',', '.')]) }}</p>
                    <p class="mt-0.5 text-xs {{ $ai['visitors'] ? 'font-medium text-fuchsia-700' : 'text-slate-500' }}">{{ __(':n kişi asistandan geldi · :c tıklama', ['n' => $ai['visitors'], 'c' => $ai['clicks']]) }}</p>
                </x-admin.card>
            </a>
        </div>

        {{-- 1. Görevler: kontrol listesi --}}
        <x-admin.card class="overflow-hidden">
            <div class="flex flex-wrap items-end justify-between gap-2 px-6 pb-3 pt-6">
                <div>
                    <h2 class="text-sm font-semibold text-slate-900">{{ __('1. Otomatik görevler (cron) — kontrol listesi') }}</h2>
                    <p class="mt-0.5 text-xs text-slate-500">{{ __('Her görev o gün kaç kez çalışmalıydı, kaç kez çalıştı. "Son çıktı" görevin en son ne yaptığını söyler.') }}</p>
                </div>
                <a href="{{ route('queue.index') }}" class="text-xs font-medium text-brand-900 hover:underline">{{ __('Arka plan işleri') }} →</a>
            </div>
            @if (!$tasksSince || $day->lt($tasksSince))
                <p class="border-t border-slate-100 px-6 py-5 text-sm text-slate-500">
                    {{ $tasksSince ? __('Görev kaydı :date tarihinden beri tutuluyor; bu güne ait kayıt yok.', ['date' => $tasksSince->translatedFormat('j F Y')]) : __('Görev kaydı yeni başladı: ilk kayıtlar zamanlayıcı bir sonraki çalıştığında (en geç 1 dakika) gelir.') }}
                </p>
            @else
                @if ($day->isSameDay($tasksSince))
                    <p class="border-t border-slate-100 bg-amber-50 px-6 py-2 text-xs text-amber-800">{{ __('Kayıt bu gün başladı; beklenen sayılar ilk kayıt saatinden itibaren hesaplandı.') }}</p>
                @endif
                <ul class="divide-y divide-slate-100 border-t border-slate-100">
                    @foreach ($tasks as $t)
                        @php [$text, $cls, $dot] = $pill[$t['status']]; @endphp
                        <li class="flex items-start gap-3 px-6 py-3">
                            <span class="mt-1 grid size-5 shrink-0 place-items-center rounded-full {{ $t['status'] === 'ok' ? 'bg-emerald-500 text-white' : (in_array($t['status'], ['partial', 'warn']) ? 'bg-amber-500 text-white' : 'bg-red-500 text-white') }}">
                                @if ($t['status'] === 'ok')
                                    <svg class="size-3" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><path d="m5 12 5 5 9-10" /></svg>
                                @elseif (in_array($t['status'], ['partial', 'warn']))
                                    <svg class="size-3" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round"><path d="M12 7v6M12 17h.01" /></svg>
                                @else
                                    <svg class="size-3" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round"><path d="M7 7l10 10M17 7 7 17" /></svg>
                                @endif
                            </span>
                            <div class="min-w-0 flex-1">
                                <p class="text-sm">
                                    <span class="font-semibold text-slate-900">{{ __($t['label']) }}</span>
                                    <span class="ml-1 inline-flex items-center rounded-md px-1.5 py-0.5 text-xs font-semibold ring-1 {{ $cls }}">{{ __($text) }}</span>
                                </p>
                                @if ($t['hint'])
                                    <p class="text-xs text-slate-500">{{ __($t['hint']) }}</p>
                                @endif
                                @if ($t['error'])
                                    <p class="mt-1 break-words rounded-lg bg-red-50 px-2 py-1 font-mono text-xs text-red-700">{{ $t['error'] }}</p>
                                @elseif ($t['output'])
                                    <p class="mt-1 break-words text-xs text-slate-600"><span class="text-slate-400">{{ __('Son çıktı:') }}</span> {{ $t['output'] }}</p>
                                @endif
                            </div>
                            <div class="shrink-0 text-right text-xs text-slate-500">
                                <p class="text-sm font-semibold tabular-nums text-slate-900">
                                    {{ $t['runs'] }}@if ($t['expected'] !== null)<span class="font-normal text-slate-400">/{{ $t['expected'] }}</span>@endif
                                </p>
                                <p>{{ __('kez çalıştı') }}</p>
                                @if ($t['skipped'])
                                    <p title="{{ __('Önceki çalışma sürerken sıradaki atlandı (normal)') }}">{{ __(':n atlandı', ['n' => $t['skipped']]) }}</p>
                                @endif
                                @if ($t['failed'])
                                    <p class="font-semibold text-red-600">{{ __(':n hata', ['n' => $t['failed']]) }}</p>
                                @endif
                                @if ($t['last_at'])
                                    <p>{{ __('son: :time', ['time' => $t['last_at']->format('H:i')]) }}</p>
                                @endif
                            </div>
                        </li>
                    @endforeach
                </ul>
            @endif
        </x-admin.card>

        {{-- 2. Sosyal medya --}}
        <x-admin.card class="overflow-hidden">
            <div class="px-6 pb-3 pt-6">
                <h2 class="text-sm font-semibold text-slate-900">{{ __('2. Sosyal medya paylaşımları') }}</h2>
                <p class="mt-0.5 text-xs text-slate-500">{{ __('Her kanalda o gün kaç paylaşım gitti; hedef = Yönetim\'deki günlük sayı. Satıra tıkla, gidenlerin listesi açılır.') }}</p>
            </div>
            <ul class="divide-y divide-slate-100 border-t border-slate-100">
                @foreach ($channels->sortBy(fn ($c) => [['error' => 0, 'missing' => 1, 'partial' => 2, 'warn' => 3, 'ok' => 4, 'none' => 5, 'notyet' => 6, 'paused' => 7, 'off' => 8][$c['status']], $c['name']]) as $c)
                    @php [$text, $cls, $dot] = $pill[$c['status']]; @endphp
                    <li>
                        <details>
                            <summary @class(['flex list-none items-center gap-3 px-6 py-3', 'cursor-pointer hover:bg-slate-50' => $c['items']->isNotEmpty()])>
                                <span class="size-2.5 shrink-0 rounded-full {{ $dot }}"></span>
                                <span class="min-w-0 flex-1 text-sm">
                                    <span class="font-semibold text-slate-900">{{ $c['name'] }}</span>
                                    <span class="ml-1 inline-flex items-center rounded-md px-1.5 py-0.5 text-xs font-semibold ring-1 {{ $cls }}">{{ __($text) }}</span>
                                    @if ($c['reason'])
                                        <span @class(['block text-xs', 'text-red-600' => in_array($c['status'], ['error', 'missing']), 'text-slate-500' => !in_array($c['status'], ['error', 'missing'])])>{{ $c['reason'] }}</span>
                                    @endif
                                </span>
                                <span class="shrink-0 text-right text-sm tabular-nums">
                                    <span class="font-semibold text-slate-900">{{ $c['sent'] }}</span>@if ($c['target'] && !in_array($c['status'], ['off', 'paused', 'notyet']))<span class="text-slate-400">/{{ $c['target'] }}</span>@endif
                                    <span class="text-xs text-slate-500">{{ __('gitti') }}</span>
                                    @if ($c['errors'])
                                        <span class="ml-2 text-xs font-semibold text-red-600">{{ __(':n hata', ['n' => $c['errors']]) }}</span>
                                    @endif
                                </span>
                                <a href="{{ $c['url'] }}" class="shrink-0 text-xs font-medium text-brand-900 hover:underline" onclick="event.stopPropagation()">{{ __('Aç') }}</a>
                            </summary>
                            @if ($c['items']->isNotEmpty())
                                <ul class="space-y-1 bg-slate-50/70 px-6 py-3 text-xs">
                                    @foreach ($c['items'] as $item)
                                        <li class="flex items-start gap-2">
                                            <span class="w-10 shrink-0 tabular-nums text-slate-400">{{ $item['at']?->format('H:i') }}</span>
                                            <span class="w-16 shrink-0 text-slate-500">{{ $item['kind'] }}</span>
                                            <span class="min-w-0 flex-1">
                                                @if ($item['url'] && !$item['error'])
                                                    <a href="{{ $item['url'] }}" target="_blank" rel="noopener" class="font-medium text-brand-900 hover:underline">{{ $item['title'] }}</a>
                                                @else
                                                    <span class="font-medium text-slate-800">{{ $item['title'] }}</span>
                                                @endif
                                                @if ($item['manual'])
                                                    <span class="text-slate-400">· {{ __('elle') }}</span>
                                                @endif
                                                @if ($item['error'])
                                                    <span class="block break-words text-red-600">{{ \Illuminate\Support\Str::limit($item['error'], 200) }}</span>
                                                @endif
                                            </span>
                                        </li>
                                    @endforeach
                                </ul>
                            @endif
                        </details>
                    </li>
                @endforeach
            </ul>
        </x-admin.card>

        {{-- 3. Ekip --}}
        <x-admin.card class="overflow-hidden">
            <div class="flex flex-wrap items-end justify-between gap-2 px-6 pb-3 pt-6">
                <div>
                    <h2 class="text-sm font-semibold text-slate-900">{{ __('3. Ekip: panelde kim ne yaptı') }}</h2>
                    <p class="mt-0.5 text-xs text-slate-500">{{ __('Ekleme, değişiklik, silme ve çeviriler kişi kişi. Claude bağlantısıyla yapılanlar da bağlanan kişinin adına yazılır.') }}</p>
                </div>
                <a href="{{ route('activity-logs.index') }}" class="text-xs font-medium text-brand-900 hover:underline">{{ __('İşlem kaydı') }} →</a>
            </div>
            @if ($team->isEmpty())
                <p class="border-t border-slate-100 px-6 py-5 text-sm text-slate-500">{{ __('Bu gün panelde kimse bir şey yapmamış.') }}</p>
            @else
                <ul class="divide-y divide-slate-100 border-t border-slate-100">
                    @foreach ($team as $member)
                        <li>
                            <details>
                                <summary class="flex cursor-pointer list-none flex-wrap items-center gap-x-3 gap-y-1 px-6 py-3 hover:bg-slate-50">
                                    <span class="grid size-9 shrink-0 place-items-center rounded-full bg-brand-900 text-xs font-semibold text-white">{{ mb_strtoupper(mb_substr($member['name'], 0, 1)) }}</span>
                                    <span class="min-w-0 flex-1">
                                        <span class="block text-sm font-semibold text-slate-900">{{ $member['name'] }}</span>
                                        <span class="block text-xs text-slate-500">
                                            {{ __(':from – :to arası', ['from' => $member['first']->format('H:i'), 'to' => $member['last']->format('H:i')]) }}
                                            {{ $member['logins'] ? '· ' . __(':n giriş', ['n' => $member['logins']]) : '' }}
                                        </span>
                                    </span>
                                    <span class="flex flex-wrap items-center gap-1.5">
                                        @forelse ($member['actions'] as $action => $count)
                                            @php [$verb, $color] = $actions[$action] ?? [$action, 'slate']; @endphp
                                            <span class="inline-flex items-center rounded-md px-1.5 py-0.5 text-xs font-semibold ring-1 {{ $badge[$color] }}">{{ $count }} {{ __($verb) }}</span>
                                        @empty
                                            <span class="text-xs text-slate-400">{{ __('sadece giriş yaptı') }}</span>
                                        @endforelse
                                    </span>
                                </summary>
                                @if ($member['total'])
                                    <div class="bg-slate-50/70 px-6 py-3 text-xs">
                                        <p class="mb-2 flex flex-wrap gap-1.5">
                                            @foreach ($member['types'] as $type => $count)
                                                <span class="rounded-md bg-white px-1.5 py-0.5 text-slate-600 ring-1 ring-slate-200">{{ __(ActivityLogger::TYPES[$type][0] ?? ($type ?: 'Diğer')) }}: <b>{{ $count }}</b></span>
                                            @endforeach
                                        </p>
                                        <ul class="space-y-1">
                                            @foreach ($member['items'] as $log)
                                                @php
                                                    [$verb, $color] = $actions[$log->action] ?? [$log->action, 'slate'];
                                                    $url = $log->action !== 'deleted' ? ActivityLogger::url($log->subject_type, $log->subject_id) : null;
                                                @endphp
                                                <li class="flex items-start gap-2">
                                                    <span class="w-10 shrink-0 tabular-nums text-slate-400">{{ $log->created_at->format('H:i') }}</span>
                                                    <span class="min-w-0 flex-1 text-slate-600">
                                                        <span class="font-semibold">{{ __($verb) }}</span>
                                                        {{ __(ActivityLogger::TYPES[$log->subject_type][0] ?? '') }}
                                                        @if ($url)
                                                            <a href="{{ $url }}" class="font-medium text-brand-900 hover:underline">“{{ $log->subject_label }}”</a>
                                                        @elseif ($log->subject_label)
                                                            <span class="font-medium text-slate-800">“{{ $log->subject_label }}”</span>
                                                        @endif
                                                    </span>
                                                </li>
                                            @endforeach
                                        </ul>
                                    </div>
                                @endif
                            </details>
                        </li>
                    @endforeach
                </ul>
            @endif
        </x-admin.card>

        {{-- 4. Hatalar --}}
        <x-admin.card class="overflow-hidden">
            <div class="px-6 pb-3 pt-6">
                <h2 class="text-sm font-semibold text-slate-900">{{ __('4. Hatalar ve güvenlik') }}</h2>
            </div>
            <ul class="divide-y divide-slate-100 border-t border-slate-100 text-sm">
                <li class="flex items-center justify-between gap-3 px-6 py-3">
                    <span class="text-slate-700">{{ __('Başarısız arka plan işi (çeviri, e-posta…)') }}</span>
                    <span class="font-semibold tabular-nums {{ $failedJobs->isNotEmpty() ? 'text-red-700' : 'text-emerald-700' }}">{{ $failedJobs->count() }}</span>
                </li>
                @foreach ($failedJobs as $job)
                    <li class="px-6 py-2 text-xs">
                        <span class="tabular-nums text-slate-400">{{ $job['at']->format('H:i') }}</span>
                        <span class="font-semibold text-slate-800">{{ $job['name'] }}</span>
                        <span class="block break-words font-mono text-red-700">{{ $job['error'] }}</span>
                    </li>
                @endforeach
                <li class="flex items-center justify-between gap-3 px-6 py-3">
                    <span class="text-slate-700">{{ __('Başarısız giriş denemesi (yanlış şifre)') }}</span>
                    <span class="font-semibold tabular-nums {{ $failedLogins > 5 ? 'text-amber-700' : 'text-slate-900' }}">{{ $failedLogins }}</span>
                </li>
            </ul>
        </x-admin.card>
    </div>
@endsection
