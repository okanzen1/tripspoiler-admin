@extends('layouts.admin')

@section('title', 'Instagram')

@php
    $btn = 'inline-flex items-center justify-center gap-2 rounded-xl bg-brand-900 px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-brand-800';
    $ig = 'inline-flex items-center justify-center gap-2 rounded-xl bg-gradient-to-tr from-[#F58529] via-[#DD2A7B] to-[#8134AF] px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:opacity-90';
    $media = fn (?string $path) => \App\Services\ImageUploader::url($path);
    $num = fn (int $n) => $n >= 1000000 ? round($n / 1000000, 1) . 'M' : ($n >= 10000 ? round($n / 1000, 1) . 'K' : number_format($n, 0, ',', '.'));
    $steps = [[__('Uygulama'), $hasApp], [__('Hesap'), $connected], [__('Sitede'), $connected && $enabled]];
@endphp

@section('header')
    <x-admin.page-header :title="__('Instagram')" :breadcrumb="['Yönetim' => route('management.index')]"
        :description="__('Sitedeki sosyal medya bölümünde Instagram hesabının son paylaşımları, takipçi ve beğeni sayıları görünür. Saatte bir kendiliğinden güncellenir; ücretsizdir.')">
        <x-slot:icon><rect x="3" y="3" width="18" height="18" rx="5" /><circle cx="12" cy="12" r="4" /><path d="M17.5 6.5h.01" /></x-slot:icon>
    </x-admin.page-header>
@endsection

@section('content')
    {{-- DURUM --}}
    <div class="relative isolate overflow-hidden rounded-3xl bg-gradient-to-br from-[#F58529] via-[#DD2A7B] to-[#8134AF] p-6 text-white shadow-[0_24px_50px_-30px_rgba(221,42,123,0.9)] sm:p-8">
        <div class="flex flex-wrap items-start justify-between gap-6">
            <div class="flex items-center gap-4">
                @if ($feed && $feed['avatar'])
                    <img src="{{ $media($feed['avatar']) }}" alt="" class="size-16 rounded-full object-cover ring-4 ring-white/30" />
                @endif
                <div>
                    <p class="text-xs font-bold uppercase tracking-[0.18em] text-white/70">{{ __('Instagram kutusu') }}</p>
                    <p class="mt-1 text-2xl font-extrabold tracking-tight">{{ $feed['username'] ?? null ? '@' . $feed['username'] : __('Henüz bağlı değil') }}</p>
                    <p class="mt-1 text-sm text-white/85">
                        @if ($connected && $enabled)
                            {{ __('Sitede görünüyor.') }}
                        @elseif ($connected)
                            {{ __('Bağlı ama sitede gizli.') }}
                        @else
                            {{ __('Aşağıdaki adımları tamamla; sonra sitede görünür.') }}
                        @endif
                        @if ($syncedAt)
                            {{ __('Son güncelleme: :time', ['time' => $syncedAt->timezone(config('app.timezone'))->format('d.m.Y H:i')]) }}
                        @endif
                    </p>
                </div>
            </div>
            <ol class="flex flex-wrap gap-2">
                @foreach ($steps as $i => [$label, $done])
                    <li @class(['flex items-center gap-2 rounded-full px-3 py-1.5 text-xs font-semibold', 'bg-white text-[#DD2A7B]' => $done, 'bg-white/15 text-white/85 ring-1 ring-white/25' => !$done])>
                        <span @class(['grid size-5 place-items-center rounded-full text-[11px]', 'bg-[#DD2A7B] text-white' => $done, 'bg-white/20' => !$done])>{{ $done ? '✓' : $i + 1 }}</span>{{ $label }}
                    </li>
                @endforeach
            </ol>
        </div>
        @if ($feed)
            <dl class="mt-6 grid grid-cols-3 gap-3 sm:max-w-lg">
                @foreach ([[__('Paylaşım'), $feed['posts']], [__('Takipçi'), $feed['followers']], [__('Takip'), $feed['following']]] as [$label, $value])
                    <div class="rounded-2xl bg-white/12 px-4 py-3 ring-1 ring-white/20">
                        <dt class="text-xs font-semibold text-white/75">{{ $label }}</dt>
                        <dd class="mt-0.5 text-2xl font-extrabold tabular-nums">{{ $num((int) $value) }}</dd>
                    </div>
                @endforeach
            </dl>
        @endif
    </div>

    @if ($error)
        <div class="mt-6 rounded-2xl bg-red-50 p-5 ring-1 ring-red-200">
            <p class="text-sm font-semibold text-red-800">{{ __('Son güncelleme yapılamadı') }}</p>
            <p class="mt-1 text-sm text-red-700">{{ $error }}</p>
            <p class="mt-1 text-xs text-red-600/80">{{ __('Sitede son başarılı veriler görünmeye devam ediyor.') }}</p>
        </div>
    @endif

    {{-- PAYLAŞIMLAR --}}
    @if ($feed && $feed['items'])
        <x-admin.card class="mt-6 overflow-hidden">
            <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 px-6 py-4">
                <div>
                    <h2 class="text-sm font-semibold text-slate-900">{{ __('Sitede görünen paylaşımlar (:count)', ['count' => count($feed['items'])]) }}</h2>
                    <p class="text-xs text-slate-500">{{ __('Instagram\'da yeni paylaşım yapınca en geç bir saat içinde buraya ve siteye gelir.') }}</p>
                </div>
                <form method="POST" action="{{ route('instagram.sync') }}">
                    @csrf
                    <button type="submit" class="{{ $btn }} !py-2">{{ __('Şimdi yenile') }}</button>
                </form>
            </div>
            <div class="grid grid-cols-2 gap-3 p-6 sm:grid-cols-4 lg:grid-cols-6">
                @foreach ($feed['items'] as $item)
                    <a href="{{ $item['url'] }}" target="_blank" rel="noopener" class="group relative block aspect-square overflow-hidden rounded-xl bg-slate-100 ring-1 ring-slate-200">
                        <img src="{{ $media($item['image']) }}" alt="" loading="lazy" class="h-full w-full object-cover" />
                        <span class="absolute inset-x-0 bottom-0 flex gap-3 bg-gradient-to-t from-black/70 to-transparent px-2.5 pb-2 pt-6 text-[11px] font-semibold text-white">
                            @if ($item['likes'] !== null)<span>♥ {{ $num($item['likes']) }}</span>@endif
                            @if ($item['comments'] !== null)<span>💬 {{ $num($item['comments']) }}</span>@endif
                        </span>
                    </a>
                @endforeach
            </div>
        </x-admin.card>
    @elseif ($connected)
        <div class="mt-6">
            <form method="POST" action="{{ route('instagram.sync') }}">
                @csrf
                <button type="submit" class="{{ $btn }}">{{ __('Şimdi yenile') }}</button>
            </form>
        </div>
    @endif

    {{-- AYARLAR --}}
    <h2 class="mt-10 text-sm font-bold uppercase tracking-wide text-slate-500">{{ __('Ayarlar') }}</h2>
    <div class="mt-3 grid gap-6 lg:grid-cols-3">
        {{-- 1. UYGULAMA --}}
        <x-admin.card class="p-6">
            <p class="text-xs font-bold text-slate-400">1</p>
            <h3 class="text-sm font-semibold text-slate-900">{{ __('Meta uygulaması') }}</h3>
            <ol class="mt-2 list-decimal space-y-1 pl-4 text-xs leading-relaxed text-slate-500">
                <li>{{ __('developers.facebook.com › Uygulamalarım › Uygulama oluştur. Kullanım durumu: "Instagram\'daki mesajları ve içerikleri yönet".') }}</li>
                <li>{{ __('Instagram › "API setup with Instagram login" › 3. adım "Set up Instagram business login" › yönlendirme adresi (redirect URL) olarak aşağıdakini ekle.') }}</li>
                <li>{{ __('Aynı sayfadaki "Instagram app ID" ve "Instagram app secret"ı buraya yaz.') }}</li>
            </ol>
            <div class="mt-3 flex items-center gap-2 rounded-xl bg-slate-50 px-3 py-2 ring-1 ring-slate-200">
                <code class="min-w-0 flex-1 truncate text-xs text-slate-700">{{ $redirectUri }}</code>
                <button type="button" class="shrink-0 text-xs font-semibold text-brand-900 hover:underline"
                    onclick="navigator.clipboard.writeText(this.previousElementSibling.textContent); this.textContent = @js(__('Kopyalandı ✓'))">{{ __('Kopyala') }}</button>
            </div>
            <form method="POST" action="{{ route('instagram.app') }}" class="mt-4 space-y-3">
                @csrf @method('PUT')
                <x-admin.input name="app_id" :label="__('Instagram app ID')" :value="$appId" required autocomplete="off" inputmode="numeric" />
                <x-admin.input name="app_secret" type="password" :label="__('Instagram app secret')" autocomplete="new-password"
                    :hint="$hasApp ? __('Kayıtlı (şifreli). Değiştirmek istemiyorsan boş bırak.') : __('Şifreli saklanır, bir daha gösterilmez.')" />
                <button type="submit" class="{{ $btn }}">{{ __('Kaydet') }}</button>
            </form>
        </x-admin.card>

        {{-- 2. HESAP --}}
        <x-admin.card class="p-6">
            <p class="text-xs font-bold text-slate-400">2</p>
            <h3 class="text-sm font-semibold text-slate-900">{{ __('Instagram hesabı') }}</h3>
            @if ($connected)
                <p class="mt-3 inline-flex items-center gap-2 rounded-xl bg-emerald-50 px-3 py-2 text-sm font-semibold text-emerald-700">
                    <span class="size-2 rounded-full bg-emerald-500"></span>{{ ($feed['username'] ?? null) ? __('Bağlı: @:name', ['name' => $feed['username']]) : __('Bağlı') }}
                </p>
                @if ($expiresAt)
                    <p class="mt-2 text-[11px] text-slate-500">{{ __('Bağlantı :date tarihine kadar geçerli; süresi kendiliğinden uzatılır.', ['date' => $expiresAt->format('d.m.Y')]) }}</p>
                @endif
                <form method="POST" action="{{ route('instagram.disconnect') }}" class="mt-3" data-confirm="{{ __('Instagram bağlantısı kaldırılsın mı? Sitede paylaşımlar yerine eski kartlar görünür.') }}">
                    @csrf @method('DELETE')
                    <button type="submit" class="text-xs font-semibold text-red-600 hover:underline">{{ __('Bağlantıyı kaldır') }}</button>
                </form>
            @else
                <p class="mt-1 text-xs leading-relaxed text-slate-500">{{ __('Hesap "işletme" ya da "içerik üreticisi" hesabı olmalı (Instagram › Ayarlar › Hesap türü, ücretsiz). Düğmeye basınca Instagram açılır; hesabına girip izin verirsin, sonra buraya dönersin.') }}</p>
                @if ($hasApp)
                    <a href="{{ route('instagram.connect') }}" class="mt-4 {{ $ig }}">{{ __('Instagram\'a bağlan') }}</a>
                @else
                    <p class="mt-3 text-xs font-medium text-amber-700">{{ __('Önce 1. adımdaki uygulama bilgilerini kaydet.') }}</p>
                @endif
            @endif
        </x-admin.card>

        {{-- 3. SİTEDE --}}
        <x-admin.card class="p-6">
            <p class="text-xs font-bold text-slate-400">3</p>
            <h3 class="text-sm font-semibold text-slate-900">{{ __('Sitede göster') }}</h3>
            <p class="mt-1 text-xs leading-relaxed text-slate-500">{{ __('Açıkken sitedeki sosyal medya bölümünde (anasayfa ve diğer sayfalar) profil, sayılar ve son paylaşımlar görünür. Kapalıyken eski Instagram / TikTok kartları görünür.') }}</p>
            @if ($connected)
                <form method="POST" action="{{ route('instagram.toggle') }}" class="mt-4 space-y-3">
                    @csrf @method('PUT')
                    <label class="flex items-center gap-2 text-sm font-medium text-slate-700">
                        <input type="hidden" name="enabled" value="0">
                        <input type="checkbox" name="enabled" value="1" @checked($enabled) class="size-4 accent-[#DD2A7B]">
                        {{ __('Sitede göster') }}
                    </label>
                    <button type="submit" class="{{ $btn }}">{{ __('Kaydet') }}</button>
                </form>
            @else
                <p class="mt-3 text-xs font-medium text-amber-700">{{ __('Önce hesabı bağla.') }}</p>
            @endif
        </x-admin.card>
    </div>
@endsection
