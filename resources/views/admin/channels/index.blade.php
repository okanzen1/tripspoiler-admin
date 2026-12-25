@extends('layouts.admin')

@section('title', $ch->name())

@php
    $btn = 'inline-flex items-center justify-center gap-2 rounded-xl bg-brand-900 px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-brand-800';
    $key = $ch->key();
    $connected = $ch->connected();
    $ready = $connected && $ch->enabled();
    $noActivities = $ch->maxDailyActivities() === 0;
    $steps = [[__('Bilgiler'), $ch->hasCredentials() || $connected], [__('Hesap'), $connected], [__('Otomatik gönderim'), $ready]];
    $copy = fn (string $text) => '<div class="mt-2 flex items-center gap-2 rounded-xl bg-slate-50 px-3 py-2 ring-1 ring-slate-200"><code class="min-w-0 flex-1 truncate text-xs text-slate-700">' . e($text) . '</code><button type="button" class="shrink-0 text-xs font-semibold text-brand-900 hover:underline" onclick="navigator.clipboard.writeText(this.previousElementSibling.textContent); this.textContent = ' . e(json_encode(__('Kopyalandı ✓'))) . '">' . e(__('Kopyala')) . '</button></div>';
@endphp

@section('header')
    <x-admin.page-header :title="$ch->name()" :breadcrumb="['Yönetim' => route('management.index')]"
        :description="__('Yayındaki blog yazıları ve aktiviteler sırayla :name hesabına gider: resim, başlık, kısa açıklama, sitedeki sayfanın linki ve etiketler. Her kayıt bir kez gider.', ['name' => $ch->name()])">
        <x-slot:icon>{!! $ch->icon() !!}</x-slot:icon>
    </x-admin.page-header>
@endsection

@section('content')
    {{-- DURUM --}}
    <div class="relative isolate overflow-hidden rounded-3xl p-6 text-white shadow-lg sm:p-8" style="background: {{ $ch->color() }}">
        <span class="pointer-events-none absolute -right-10 -top-16 -z-10 size-56 rounded-full bg-white/15 blur-2xl" aria-hidden="true"></span>
        <div class="flex flex-wrap items-start justify-between gap-6">
            <div>
                <p class="text-xs font-bold uppercase tracking-[0.18em] text-white/70">{{ __('Toplam gönderilen') }}</p>
                <p class="mt-2 text-4xl font-extrabold tracking-tight tabular-nums">{{ $sentCount }}
                    <span class="text-lg font-semibold text-white/85">· {{ __('bugün :sent / :daily', ['sent' => $ch->sentToday(), 'daily' => $ch->daily() + $ch->dailyActivities()]) }}</span></p>
                <p class="mt-1 max-w-xl text-sm text-white/85">
                    @if ($ready && $noActivities)
                        {{ __(':account hesabına, günde :blogs blog, 10:00–20:00 arası.', ['account' => $ch->account(), 'blogs' => $ch->daily()]) }}
                    @elseif ($ready)
                        {{ __(':account hesabına, günde :blogs blog + :activities aktivite, 10:00–20:00 arası.', ['account' => $ch->account(), 'blogs' => $ch->daily(), 'activities' => $ch->dailyActivities()]) }}
                    @elseif ($connected)
                        {{ __('Bağlı; otomatik gönderimi açınca başlar.') }}
                    @else
                        {{ __('Henüz bağlı değil; aşağıdaki adımları tamamla.') }}
                    @endif
                </p>
            </div>
            <ol class="flex flex-wrap gap-2">
                @foreach ($steps as $i => [$label, $done])
                    <li @class(['flex items-center gap-2 rounded-full px-3 py-1.5 text-xs font-semibold', 'bg-white text-slate-900' => $done, 'bg-white/15 text-white/85 ring-1 ring-white/25' => !$done])>
                        <span class="grid size-5 place-items-center rounded-full text-[11px] {{ $done ? 'text-white' : 'bg-white/20' }}" @if ($done) style="background: {{ $ch->color() }}" @endif>{{ $done ? '✓' : $i + 1 }}</span>{{ $label }}
                    </li>
                @endforeach
            </ol>
        </div>
    </div>

    @if ($notice = $ch->notice())
        <div class="mt-6 rounded-2xl bg-amber-50 px-5 py-4 text-sm font-medium text-amber-800 ring-1 ring-amber-200">{{ $notice }}</div>
    @endif

    <h2 class="mt-10 text-sm font-bold uppercase tracking-wide text-slate-500">{{ __('Ayarlar') }}</h2>
    <div class="mt-3 grid gap-6 lg:grid-cols-3">
        {{-- 1. BİLGİLER --}}
        <x-admin.card class="p-6 lg:col-span-2">
            <p class="text-xs font-bold text-slate-400">1</p>
            <h3 class="text-sm font-semibold text-slate-900">{{ __('Kurulum') }}</h3>
            <ol class="mt-2 list-decimal space-y-1.5 pl-4 text-xs leading-relaxed text-slate-600">
                @foreach ($ch->steps() as $step)
                    <li>{{ $step }}</li>
                @endforeach
            </ol>
            @if ($redirectUri)
                <p class="mt-3 text-xs font-semibold text-slate-700">{{ __('Yönlendirme adresi:') }}</p>
                {!! $copy($redirectUri) !!}
            @endif
            <form method="POST" action="{{ route('channels.credentials', $key) }}" class="mt-4 grid gap-3 sm:grid-cols-2">
                @csrf @method('PUT')
                @foreach ($ch->fields() as $name => $field)
                    @if ($field[1])
                        <x-admin.input :name="$name" type="password" :label="$field[0]" autocomplete="new-password"
                            :hint="filled($ch->secret($name)) ? __('Kayıtlı (şifreli). Değiştirmek istemiyorsan boş bırak.') : ($field[2] ?? __('Şifreli saklanır, bir daha gösterilmez.'))" />
                    @else
                        <x-admin.input :name="$name" :label="$field[0]" :value="old($name, $ch->setting($name))" :placeholder="$field[3] ?? null" autocomplete="off" :hint="$field[2] ?? null" />
                    @endif
                @endforeach
                <div class="sm:col-span-2">
                    <button type="submit" class="{{ $btn }}">{{ $ch->usesOAuth() ? __('Kaydet') : __('Kaydet ve bağlan') }}</button>
                </div>
            </form>
        </x-admin.card>

        <div class="space-y-6">
            {{-- 2. HESAP --}}
            <x-admin.card class="p-6">
                <p class="text-xs font-bold text-slate-400">2</p>
                <h3 class="text-sm font-semibold text-slate-900">{{ __('Hesap') }}</h3>
                @if ($connected)
                    <p class="mt-3 inline-flex items-center gap-2 rounded-xl bg-emerald-50 px-3 py-2 text-sm font-semibold text-emerald-700">
                        <span class="size-2 rounded-full bg-emerald-500"></span>{{ __('Bağlı: :name', ['name' => $ch->account()]) }}
                    </p>
                    @if ($ch->accountUrl())
                        <p class="mt-2"><a href="{{ $ch->accountUrl() }}" target="_blank" rel="noopener" class="text-xs font-semibold text-brand-900 hover:underline">{{ __('Hesabı aç ↗') }}</a></p>
                    @endif
                    <form method="POST" action="{{ route('channels.disconnect', $key) }}" class="mt-3" data-confirm="{{ __('Bağlantı kaldırılsın mı? Otomatik gönderim durur.') }}">
                        @csrf @method('DELETE')
                        <button type="submit" class="text-xs font-semibold text-red-600 hover:underline">{{ __('Bağlantıyı kaldır') }}</button>
                    </form>
                @elseif ($ch->usesOAuth())
                    @if ($ch->hasCredentials())
                        <a href="{{ route('channels.connect', $key) }}" class="mt-4 {{ $btn }}" style="background: {{ $ch->color() }}">{{ $ch->connectLabel() }}</a>
                    @else
                        <p class="mt-3 text-xs font-medium text-amber-700">{{ __('Önce 1. adımdaki bilgileri kaydet.') }}</p>
                    @endif
                @else
                    <p class="mt-3 text-xs text-slate-500">{{ __('1. adımdaki bilgileri kaydedince bağlanır.') }}</p>
                @endif
            </x-admin.card>

            {{-- 3. GÖNDERİM --}}
            <x-admin.card class="p-6">
                <p class="text-xs font-bold text-slate-400">3</p>
                <h3 class="text-sm font-semibold text-slate-900">{{ __('Otomatik gönderim') }}</h3>
                <form method="POST" action="{{ route('channels.settings', $key) }}" class="mt-3 space-y-3">
                    @csrf @method('PUT')
                    <x-admin.input name="daily" type="number" :label="__('Günde kaç blog')" :value="$ch->daily()" min="0" :max="$ch->maxDaily()" required
                        :hint="$noActivities ? __('En fazla :max. Spam sayılmasın diye 1 ile başla.', ['max' => $ch->maxDaily()]) : null" />
                    @if ($noActivities)
                        <input type="hidden" name="daily_activities" value="0">
                    @else
                        <x-admin.input name="daily_activities" type="number" :label="__('Günde kaç aktivite')" :value="$ch->dailyActivities()" min="0" :max="$ch->maxDailyActivities()" required
                            :hint="__('Yeni hesap spam sayılmasın diye 2 + 2 ile başla.')" />
                    @endif
                    @foreach ($ch->options() as $optName => $option)
                        <div>
                            <label for="opt_{{ $optName }}" class="block text-sm font-medium text-slate-700">{{ $option[0] }}</label>
                            <select id="opt_{{ $optName }}" name="opt_{{ $optName }}" class="mt-1.5 block w-full rounded-xl border border-slate-200 bg-white px-3 py-2.5 text-sm outline-none focus:border-brand-900 focus:ring-4 focus:ring-brand-900/10">
                                @foreach ($option[1] as $value => $text)
                                    <option value="{{ $value }}" @selected($ch->option($optName) === (string) $value)>{{ $text }}</option>
                                @endforeach
                            </select>
                            @if (filled($option[3] ?? null))
                                <p class="mt-1 text-xs text-slate-500">{{ $option[3] }}</p>
                            @endif
                        </div>
                    @endforeach
                    <label class="flex items-center gap-2 text-sm font-medium text-slate-700">
                        <input type="hidden" name="enabled" value="0">
                        <input type="checkbox" name="enabled" value="1" @checked($ch->enabled()) class="size-4">
                        {{ __('Otomatik gönderim açık') }}
                    </label>
                    <button type="submit" class="{{ $btn }}">{{ __('Kaydet') }}</button>
                </form>
            </x-admin.card>
        </div>
    </div>

    @if ($failed->isNotEmpty())
        <x-admin.card class="mt-6 overflow-hidden">
            <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 px-6 py-4">
                <h2 class="text-sm font-semibold text-red-700">{{ __('Gönderilemeyenler') }}</h2>
                <form method="POST" action="{{ route('channels.retry', $key) }}">
                    @csrf
                    <button type="submit" class="text-xs font-semibold text-brand-900 hover:underline">{{ __('Hepsini tekrar sıraya al') }}</button>
                </form>
            </div>
            <ul class="divide-y divide-slate-100">
                @foreach ($failed as $post)
                    <li class="px-6 py-3 text-sm">
                        <p class="font-medium text-slate-800">{{ $post->title() }} <span class="text-xs font-normal text-slate-400">· {{ $post->activity_id ? __('Aktivite') : __('Blog') }}</span></p>
                        <p class="mt-0.5 text-xs text-red-600">{{ $post->created_at->format('d.m.Y H:i') }} · {{ $post->error }}</p>
                    </li>
                @endforeach
            </ul>
        </x-admin.card>
    @endif

    <div class="mt-6 grid gap-6 lg:grid-cols-2">
        @foreach ([['blog', __('Sıradaki bloglar (:count)', ['count' => $queueCount]), $next], ['activity', __('Sıradaki aktiviteler (:count)', ['count' => $activityQueueCount]), $nextActivities]] as [$kind, $heading, $items])
            @continue($kind === 'activity' && $noActivities)
            <x-admin.card @class(['overflow-hidden', 'lg:col-span-2' => $noActivities])>
                <h2 class="border-b border-slate-100 px-6 py-4 text-sm font-semibold text-slate-900">{{ $heading }}</h2>
                <ul class="divide-y divide-slate-100">
                    @forelse ($items as $item)
                        <li class="flex items-center justify-between gap-3 px-6 py-3 text-sm">
                            <span class="min-w-0 truncate text-slate-800">{{ $kind === 'blog' ? $item->getTranslation('title', 'en', false) : $item->getTranslation('name', 'en', false) }}
                                @if ($kind === 'activity') <span class="text-xs text-slate-400">· {{ $item->city?->name }}</span> @endif</span>
                            @if ($connected)
                                <form method="POST" action="{{ $kind === 'blog' ? route('channels.send-blog', [$key, $item]) : route('channels.send-activity', [$key, $item]) }}" class="shrink-0">
                                    @csrf
                                    <button type="submit" class="text-xs font-semibold text-brand-900 hover:underline">{{ __('Şimdi gönder') }}</button>
                                </form>
                            @endif
                        </li>
                    @empty
                        <li class="px-6 py-4 text-sm text-slate-500">{{ __('Sırada kayıt yok.') }}</li>
                    @endforelse
                </ul>
            </x-admin.card>
        @endforeach

        <x-admin.card class="overflow-hidden lg:col-span-2">
            <h2 class="border-b border-slate-100 px-6 py-4 text-sm font-semibold text-slate-900">{{ __('Gönderilenler') }}</h2>
            <ul class="divide-y divide-slate-100">
                @forelse ($sent as $post)
                    <li class="flex items-center justify-between gap-3 px-6 py-3 text-sm">
                        <span class="min-w-0">
                            <span class="block truncate text-slate-800">{{ $post->title() }}</span>
                            <span class="text-xs text-slate-500">{{ $post->activity_id ? __('Aktivite') : __('Blog') }} · {{ $post->created_at->format('d.m.Y H:i') }}{{ $post->manual ? ' · ' . __('elle') : '' }}</span>
                        </span>
                        <span class="flex shrink-0 items-center gap-3">
                            @if (\App\Services\Channels\Channel::safeUrl($post->url))
                                <a href="{{ $post->url }}" target="_blank" rel="noopener" class="text-xs font-semibold text-brand-900 hover:underline">{{ __('Gör ↗') }}</a>
                            @endif
                            <form method="POST" action="{{ route('channels.destroy', [$key, $post]) }}" data-confirm="{{ __('Bu gönderi :name\'dan silinsin mi? Yeniden sıraya girer.', ['name' => $ch->name()]) }}">
                                @csrf @method('DELETE')
                                <button type="submit" class="text-xs font-semibold text-red-600 hover:underline">{{ __('Sil') }}</button>
                            </form>
                        </span>
                    </li>
                @empty
                    <li class="px-6 py-4 text-sm text-slate-500">{{ __('Henüz gönderilen yok.') }}</li>
                @endforelse
            </ul>
        </x-admin.card>
    </div>
@endsection
