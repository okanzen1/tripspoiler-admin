@extends('layouts.admin')

@section('title', 'Tumblr')

@php
    $btn = 'inline-flex items-center justify-center gap-2 rounded-xl bg-brand-900 px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-brand-800';
    $tb = 'inline-flex items-center justify-center gap-2 rounded-xl bg-[#001935] px-4 py-2.5 text-sm font-semibold text-white shadow-sm ring-2 ring-[#00b8ff]/50 transition hover:bg-[#0a2a52]';
    $ready = $connected && $enabled;
    $steps = [[__('Uygulama'), $hasApp], [__('Hesap'), $connected], [__('Otomatik gönderim'), $ready]];
    $copy = fn (string $text) => '<div class="mt-2 flex items-center gap-2 rounded-xl bg-slate-50 px-3 py-2 ring-1 ring-slate-200"><code class="min-w-0 flex-1 truncate text-xs text-slate-700">' . e($text) . '</code><button type="button" class="shrink-0 text-xs font-semibold text-brand-900 hover:underline" onclick="navigator.clipboard.writeText(this.previousElementSibling.textContent); this.textContent = ' . e(json_encode(__('Kopyalandı ✓'))) . '">' . e(__('Kopyala')) . '</button></div>';
@endphp

@section('header')
    <x-admin.page-header :title="__('Tumblr')" :breadcrumb="['Yönetim' => route('management.index')]"
        :description="__('Yayındaki blog yazıları ve aktiviteler sırayla Tumblr blogumuza gider: bağlantı kartı (resim ve başlık), kısa özet, sitedeki sayfanın linki ve etiketler (ilk 5: şehir, ülke; sonra konu). Yazının tamamı gitmez. Her kayıt bir kez gider.')">
        <x-slot:icon><path d="M14 3v4h4v3h-4v6c0 1.5.8 2 2 2h2v3h-3c-3 0-5-1.5-5-5v-6H7V7c2 0 3.5-1.5 4-4z" /></x-slot:icon>
    </x-admin.page-header>
@endsection

@section('content')
    {{-- DURUM --}}
    <div class="relative isolate overflow-hidden rounded-3xl bg-[#001935] p-6 text-white shadow-[0_24px_50px_-30px_rgba(0,25,53,0.9)] sm:p-8">
        <span class="pointer-events-none absolute -right-10 -top-16 -z-10 size-56 rounded-full bg-[#00b8ff]/20 blur-2xl" aria-hidden="true"></span>
        <div class="flex flex-wrap items-start justify-between gap-6">
            <div>
                <p class="text-xs font-bold uppercase tracking-[0.18em] text-white/60">{{ __('Toplam gönderilen') }}</p>
                <p class="mt-2 text-4xl font-extrabold tracking-tight tabular-nums">{{ $sentCount }}
                    <span class="text-lg font-semibold text-white/80">· {{ __('bugün :sent / :daily', ['sent' => $sentToday, 'daily' => $daily + $dailyActivities]) }}</span></p>
                <p class="mt-1 max-w-xl text-sm text-white/80">
                    @if ($ready)
                        {{ __(':blog.tumblr.com blogunda, günde :blogs blog + :activities aktivite, 10:00–20:00 arası.', ['blog' => $blog, 'blogs' => $daily, 'activities' => $dailyActivities]) }}
                    @elseif ($connected)
                        {{ __('Bağlı; otomatik gönderimi açınca başlar.') }}
                    @else
                        {{ __('Henüz bağlı değil; aşağıdaki adımları tamamla.') }}
                    @endif
                </p>
            </div>
            <ol class="flex flex-wrap gap-2">
                @foreach ($steps as $i => [$label, $done])
                    <li @class(['flex items-center gap-2 rounded-full px-3 py-1.5 text-xs font-semibold', 'bg-white text-[#001935]' => $done, 'bg-white/10 text-white/80 ring-1 ring-white/20' => !$done])>
                        <span @class(['grid size-5 place-items-center rounded-full text-[11px]', 'bg-[#00b8ff] text-white' => $done, 'bg-white/15' => !$done])>{{ $done ? '✓' : $i + 1 }}</span>{{ $label }}
                    </li>
                @endforeach
            </ol>
        </div>
    </div>

    <h2 class="mt-10 text-sm font-bold uppercase tracking-wide text-slate-500">{{ __('Ayarlar') }}</h2>
    <div class="mt-3 grid gap-6 lg:grid-cols-3">
        {{-- 1. UYGULAMA --}}
        <x-admin.card class="p-6">
            <p class="text-xs font-bold text-slate-400">1</p>
            <h3 class="text-sm font-semibold text-slate-900">{{ __('Tumblr uygulaması') }}</h3>
            <ol class="mt-2 list-decimal space-y-1 pl-4 text-xs leading-relaxed text-slate-500">
                <li>{{ __('tumblr.com/oauth/apps › "Register application".') }}</li>
                <li>{{ __('"Default callback URL" ve "OAuth2 redirect URLs" kutularına şunu yaz:') }}</li>
            </ol>
            {!! $copy($redirectUri) !!}
            <p class="mt-3 text-xs leading-relaxed text-slate-500">{{ __('Kaydedince çıkan "OAuth Consumer Key" ve "Secret Key"i buraya yaz.') }}</p>
            <form method="POST" action="{{ route('tumblr.app') }}" class="mt-3 space-y-3">
                @csrf @method('PUT')
                <x-admin.input name="client_id" :label="__('OAuth Consumer Key')" :value="$clientId" required autocomplete="off" />
                <x-admin.input name="client_secret" type="password" :label="__('Secret Key')" autocomplete="new-password"
                    :hint="$hasApp ? __('Kayıtlı (şifreli). Değiştirmek istemiyorsan boş bırak.') : __('Şifreli saklanır, bir daha gösterilmez.')" />
                <button type="submit" class="{{ $btn }}">{{ __('Kaydet') }}</button>
            </form>
        </x-admin.card>

        {{-- 2. HESAP --}}
        <x-admin.card class="p-6">
            <p class="text-xs font-bold text-slate-400">2</p>
            <h3 class="text-sm font-semibold text-slate-900">{{ __('Tumblr hesabı') }}</h3>
            @if ($connected)
                <p class="mt-3 inline-flex items-center gap-2 rounded-xl bg-emerald-50 px-3 py-2 text-sm font-semibold text-emerald-700">
                    <span class="size-2 rounded-full bg-emerald-500"></span>{{ __('Bağlı: :name', ['name' => $blog . '.tumblr.com']) }}
                </p>
                <p class="mt-2"><a href="https://{{ $blog }}.tumblr.com" target="_blank" rel="noopener" class="text-xs font-semibold text-brand-900 hover:underline">{{ __('Blogu aç ↗') }}</a></p>
                <form method="POST" action="{{ route('tumblr.disconnect') }}" class="mt-3" data-confirm="{{ __('Tumblr bağlantısı kaldırılsın mı? Otomatik gönderim durur.') }}">
                    @csrf @method('DELETE')
                    <button type="submit" class="text-xs font-semibold text-red-600 hover:underline">{{ __('Bağlantıyı kaldır') }}</button>
                </form>
            @else
                <p class="mt-1 text-xs leading-relaxed text-slate-500">{{ __('Düğmeye basınca Tumblr açılır; hesabına girip "Allow" dersin, sonra buraya dönersin.') }}</p>
                @if ($hasApp)
                    <a href="{{ route('tumblr.connect') }}" class="mt-4 {{ $tb }}">{{ __('Tumblr\'a bağlan') }}</a>
                @else
                    <p class="mt-3 text-xs font-medium text-amber-700">{{ __('Önce 1. adımdaki uygulama bilgilerini kaydet.') }}</p>
                @endif
            @endif
        </x-admin.card>

        {{-- 3. GÖNDERİM --}}
        <x-admin.card class="p-6">
            <p class="text-xs font-bold text-slate-400">3</p>
            <h3 class="text-sm font-semibold text-slate-900">{{ __('Otomatik gönderim') }}</h3>
            @if (!$connected)
                <p class="mt-3 text-xs font-medium text-amber-700">{{ __('Önce hesabı bağla.') }}</p>
            @else
                <form method="POST" action="{{ route('tumblr.settings') }}" class="mt-3 space-y-3">
                    @csrf @method('PUT')
                    @if (count($blogs) > 1)
                        <label class="block text-sm font-medium text-slate-700">{{ __('Hangi blog') }}
                            <select name="blog" class="mt-1.5 block w-full rounded-xl border border-slate-200 bg-white px-3.5 py-2.5 text-sm">
                                @foreach ($blogs as $name)
                                    <option value="{{ $name }}" @selected($blog === $name)>{{ $name }}.tumblr.com</option>
                                @endforeach
                            </select>
                        </label>
                    @endif
                    <x-admin.input name="daily" type="number" :label="__('Günde kaç blog')" :value="$daily" min="1" max="20" required />
                    <x-admin.input name="daily_activities" type="number" :label="__('Günde kaç aktivite')" :value="$dailyActivities" min="0" max="20" required
                        :hint="__('Yeni hesap spam sayılmasın diye 2 + 2 ile başla; birkaç hafta sonra artırabilirsin. 0: aktivite gitmez.')" />
                    <label class="flex items-center gap-2 text-sm font-medium text-slate-700">
                        <input type="hidden" name="enabled" value="0">
                        <input type="checkbox" name="enabled" value="1" @checked($enabled) class="size-4 accent-[#001935]">
                        {{ __('Otomatik gönderim açık') }}
                    </label>
                    <button type="submit" class="{{ $btn }}">{{ __('Kaydet') }}</button>
                </form>
            @endif
        </x-admin.card>
    </div>

    @if ($failed->isNotEmpty())
        <x-admin.card class="mt-6 overflow-hidden">
            <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 px-6 py-4">
                <h2 class="text-sm font-semibold text-red-700">{{ __('Gönderilemeyenler') }}</h2>
                <form method="POST" action="{{ route('tumblr.retry') }}">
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
        <x-admin.card class="overflow-hidden">
            <h2 class="border-b border-slate-100 px-6 py-4 text-sm font-semibold text-slate-900">{{ __('Sıradaki bloglar (:count)', ['count' => $queueCount]) }}</h2>
            <ul class="divide-y divide-slate-100">
                @forelse ($next as $item)
                    <li class="flex items-center justify-between gap-3 px-6 py-3 text-sm">
                        <span class="min-w-0 truncate text-slate-800">{{ $item->getTranslation('title', 'en', false) }}</span>
                        @if ($connected)
                            <form method="POST" action="{{ route('tumblr.send', $item) }}" class="shrink-0">
                                @csrf
                                <button type="submit" class="text-xs font-semibold text-brand-900 hover:underline">{{ __('Şimdi gönder') }}</button>
                            </form>
                        @endif
                    </li>
                @empty
                    <li class="px-6 py-4 text-sm text-slate-500">{{ __('Sırada blog yok.') }}</li>
                @endforelse
            </ul>
        </x-admin.card>

        <x-admin.card class="overflow-hidden">
            <h2 class="border-b border-slate-100 px-6 py-4 text-sm font-semibold text-slate-900">{{ __('Sıradaki aktiviteler (:count)', ['count' => $activityQueueCount]) }}</h2>
            <ul class="divide-y divide-slate-100">
                @forelse ($nextActivities as $item)
                    <li class="flex items-center justify-between gap-3 px-6 py-3 text-sm">
                        <span class="min-w-0 truncate text-slate-800">{{ $item->getTranslation('name', 'en', false) }} <span class="text-xs text-slate-400">· {{ $item->city?->name }}</span></span>
                        @if ($connected)
                            <form method="POST" action="{{ route('tumblr.send-activity', $item) }}" class="shrink-0">
                                @csrf
                                <button type="submit" class="text-xs font-semibold text-brand-900 hover:underline">{{ __('Şimdi gönder') }}</button>
                            </form>
                        @endif
                    </li>
                @empty
                    <li class="px-6 py-4 text-sm text-slate-500">{{ __('Sırada aktivite yok.') }}</li>
                @endforelse
            </ul>
        </x-admin.card>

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
                            @if ($post->url())
                                <a href="{{ $post->url() }}" target="_blank" rel="noopener" class="text-xs font-semibold text-brand-900 hover:underline">{{ __('Tumblr\'da gör ↗') }}</a>
                            @endif
                            <form method="POST" action="{{ route('tumblr.destroy', $post) }}" data-confirm="{{ __('Bu gönderi Tumblr\'dan silinsin mi? Yeniden sıraya girer.') }}">
                                @csrf @method('DELETE')
                                <button type="submit" class="text-xs font-semibold text-red-600 hover:underline">{{ __('Tumblr\'dan sil') }}</button>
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
