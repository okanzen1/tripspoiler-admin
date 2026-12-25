@extends('layouts.admin')

@section('title', 'TikTok')

@php
    $btn = 'inline-flex items-center justify-center gap-2 rounded-xl bg-brand-900 px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-brand-800';
    $tt = 'inline-flex items-center justify-center gap-2 rounded-xl bg-slate-950 px-4 py-2.5 text-sm font-semibold text-white shadow-sm ring-2 ring-[#25F4EE]/60 transition hover:bg-slate-800';
    $public = $privacy !== null && in_array('PUBLIC_TO_EVERYONE', $privacy, true) && !\App\Services\TikTok::paused();
    $steps = $buffer ? [[__('Buffer'), true], [__('Herkese açık'), true]] : [[__('Uygulama'), $hasApp], [__('Alan adı'), (bool) $verifyFiles], [__('Hesap'), $connected], [__('Herkese açık'), $public]];
    $copy = fn (string $text) => '<div class="mt-2 flex items-center gap-2 rounded-xl bg-slate-50 px-3 py-2 ring-1 ring-slate-200"><code class="min-w-0 flex-1 truncate text-xs text-slate-700">' . e($text) . '</code><button type="button" class="shrink-0 text-xs font-semibold text-brand-900 hover:underline" onclick="navigator.clipboard.writeText(this.previousElementSibling.textContent); this.textContent = ' . e(json_encode(__('Kopyalandı ✓'))) . '">' . e(__('Kopyala')) . '</button></div>';
@endphp

@section('header')
    <x-admin.page-header :title="__('TikTok')" :breadcrumb="['Yönetim' => route('management.index')]"
        :description="__('TikTok hesabı bağlıyken Social Media\'daki planlı TikTok paylaşımları saatinde fotoğraf gönderisi olarak kendiliğinden gider. Ücretsizdir.')">
        <x-slot:icon><path d="M14 3v11.5a3.5 3.5 0 1 1-3.5-3.5" /><path d="M14 3c.4 2.6 2.2 4.4 5 4.6" /></x-slot:icon>
    </x-admin.page-header>
@endsection

@section('content')
    {{-- DURUM --}}
    <div class="relative isolate overflow-hidden rounded-3xl bg-slate-950 p-6 text-white shadow-[0_24px_50px_-30px_rgba(15,23,42,0.9)] sm:p-8">
        <span class="pointer-events-none absolute -right-10 -top-16 -z-10 size-56 rounded-full bg-[#25F4EE]/20 blur-2xl" aria-hidden="true"></span>
        <span class="pointer-events-none absolute -bottom-20 left-1/3 -z-10 size-56 rounded-full bg-[#FE2C55]/20 blur-2xl" aria-hidden="true"></span>
        <div class="flex flex-wrap items-start justify-between gap-6">
            <div>
                <p class="text-xs font-bold uppercase tracking-[0.18em] text-white/60">{{ __('TikTok paylaşımları') }}</p>
                <p class="mt-1 text-2xl font-extrabold tracking-tight">{{ $buffer ? ($bufferAccount ?: __('Bağlı')) : ($connected ? ($account ?: __('Bağlı')) : __('Henüz bağlı değil')) }}</p>
                <p class="mt-1 max-w-xl text-sm text-white/80">
                    @if ($buffer)
                        {{ __('Paylaşımlar Buffer üzerinden saatinde, herkese açık gidiyor.') }}
                    @elseif (!$connected)
                        {{ __('Aşağıdaki adımları tamamla; sonra planlı TikTok paylaşımları kendiliğinden gider.') }}
                    @elseif ($public)
                        {{ __('Paylaşımlar herkese açık gidiyor.') }}
                    @elseif ($privacy !== null)
                        {{ __('TikTok, kendi uygulamamıza herkese açık paylaşım izni vermiyor: gönderiler sırada bekliyor. Aşağıya Buffer anahtarını yapıştırınca gider.') }}
                    @endif
                </p>
            </div>
            <ol class="flex flex-wrap gap-2">
                @foreach ($steps as $i => [$label, $done])
                    <li @class(['flex items-center gap-2 rounded-full px-3 py-1.5 text-xs font-semibold', 'bg-white text-slate-900' => $done, 'bg-white/10 text-white/80 ring-1 ring-white/20' => !$done])>
                        <span @class(['grid size-5 place-items-center rounded-full text-[11px]', 'bg-[#FE2C55] text-white' => $done, 'bg-white/15' => !$done])>{{ $done ? '✓' : $i + 1 }}</span>{{ $label }}
                    </li>
                @endforeach
            </ol>
        </div>
    </div>

    @if ($infoError)
        <div class="mt-6 rounded-2xl bg-red-50 p-5 ring-1 ring-red-200">
            <p class="text-sm font-semibold text-red-800">{{ __('TikTok hesabına ulaşılamadı') }}</p>
            <p class="mt-1 text-sm text-red-700">{{ $infoError }}</p>
        </div>
    @endif

    {{-- BUFFER: herkese açık paylaşımın yolu --}}
    <x-admin.card class="mt-6 p-6">
        <h3 class="text-sm font-semibold text-slate-900">{{ __('Buffer (ücretsiz)') }}</h3>
        @if ($buffer)
            <p class="mt-3 inline-flex items-center gap-2 rounded-xl bg-emerald-50 px-3 py-2 text-sm font-semibold text-emerald-700">
                <span class="size-2 rounded-full bg-emerald-500"></span>{{ $bufferAccount ? __('Bağlı: :name', ['name' => $bufferAccount]) : __('Bağlı') }}
            </p>
            <form method="POST" action="{{ route('tiktok.buffer.disconnect') }}" class="mt-3" data-confirm="{{ __('Buffer bağlantısı kaldırılsın mı? Planlı TikTok paylaşımları gitmez, bekler.') }}">
                @csrf @method('DELETE')
                <button type="submit" class="text-xs font-semibold text-red-600 hover:underline">{{ __('Bağlantıyı kaldır') }}</button>
            </form>
        @else
            <ol class="mt-2 list-decimal space-y-1 pl-4 text-xs leading-relaxed text-slate-500">
                <li><a href="https://publish.buffer.com/settings/api" target="_blank" rel="noopener" class="underline">publish.buffer.com › Settings › API</a> {{ __('sayfasında yeni bir anahtar oluştur ve kopyala.') }}</li>
                <li>{{ __('Buraya yapıştır; TikTok hesabını panel kendisi bulur.') }}</li>
            </ol>
            <form method="POST" action="{{ route('tiktok.buffer') }}" class="mt-3 space-y-3">
                @csrf @method('PUT')
                <x-admin.input name="buffer_key" type="password" :label="__('Buffer anahtarı')" required autocomplete="new-password" :hint="__('Şifreli saklanır, bir daha gösterilmez.')" />
                <button type="submit" class="{{ $btn }}">{{ __('Kaydet ve bağla') }}</button>
            </form>
        @endif
    </x-admin.card>

    {{-- ESKİ YOL: kendi TikTok uygulamamız (Buffer varken gerekmez) --}}
    <details class="mt-10">
    <summary class="cursor-pointer text-sm font-bold uppercase tracking-wide text-slate-500">{{ __('Kendi TikTok uygulamamız (Buffer varken gerekmez)') }}</summary>
    <div class="mt-3 grid gap-6 lg:grid-cols-3">
        {{-- 1. UYGULAMA --}}
        <x-admin.card class="p-6">
            <p class="text-xs font-bold text-slate-400">1</p>
            <h3 class="text-sm font-semibold text-slate-900">{{ __('TikTok uygulaması') }}</h3>
            <ol class="mt-2 list-decimal space-y-1 pl-4 text-xs leading-relaxed text-slate-500">
                <li>{{ __('developers.tiktok.com › Manage apps › Connect an app. Ürünler: "Login Kit" ve "Content Posting API" ("Direct Post" açık).') }}</li>
                <li>{{ __('Login Kit › Redirect URI olarak şunu ekle:') }}</li>
            </ol>
            {!! $copy($redirectUri) !!}
            <p class="mt-3 text-xs leading-relaxed text-slate-500">{{ __('Uygulama sayfasındaki "Client key" ve "Client secret"ı buraya yaz.') }}</p>
            <form method="POST" action="{{ route('tiktok.app') }}" class="mt-3 space-y-3">
                @csrf @method('PUT')
                <x-admin.input name="client_key" :label="__('Client key')" :value="$clientKey" required autocomplete="off" />
                <x-admin.input name="client_secret" type="password" :label="__('Client secret')" autocomplete="new-password"
                    :hint="$hasApp ? __('Kayıtlı (şifreli). Değiştirmek istemiyorsan boş bırak.') : __('Şifreli saklanır, bir daha gösterilmez.')" />
                <button type="submit" class="{{ $btn }}">{{ __('Kaydet') }}</button>
            </form>
        </x-admin.card>

        {{-- 2. ALAN ADI --}}
        <x-admin.card class="p-6">
            <p class="text-xs font-bold text-slate-400">2</p>
            <h3 class="text-sm font-semibold text-slate-900">{{ __('Resim adresini doğrula') }}</h3>
            <p class="mt-1 text-xs leading-relaxed text-slate-500">{{ __('TikTok resimleri sitemizden kendisi indirir; bunun için adresin bizim olduğunu bir kez doğrulaman gerekir.') }}</p>
            <ol class="mt-2 list-decimal space-y-1 pl-4 text-xs leading-relaxed text-slate-500">
                <li>{{ __('Content Posting API › "Verify domains" › URL prefix olarak şunu ekle:') }}</li>
            </ol>
            {!! $copy($mediaPrefix) !!}
            <ol start="2" class="mt-3 list-decimal space-y-1 pl-4 text-xs leading-relaxed text-slate-500">
                <li>{{ __('"URL prefix" doğrulamasında TikTok\'un verdiği "tiktok….txt" dosyasını indir ve buraya yükle.') }}</li>
                <li>{{ __('TikTok\'ta "Verify"a bas.') }}</li>
            </ol>
            @foreach (array_keys($verifyFiles) as $name)
                <p class="mt-2 flex items-center gap-2 rounded-xl bg-emerald-50 px-3 py-2 text-xs font-semibold text-emerald-700">
                    <span class="size-2 shrink-0 rounded-full bg-emerald-500"></span>{{ __('Yüklendi:') }}
                    <a href="{{ url($name) }}" target="_blank" rel="noopener" class="truncate underline">{{ $name }}</a>
                </p>
            @endforeach
            <form method="POST" action="{{ route('tiktok.verify') }}" enctype="multipart/form-data" class="mt-3 space-y-3">
                @csrf
                <input type="file" name="file" accept=".txt,text/plain" required class="block w-full text-xs text-slate-600 file:mr-3 file:rounded-lg file:border-0 file:bg-slate-100 file:px-3 file:py-2 file:text-xs file:font-semibold file:text-slate-700 hover:file:bg-slate-200" />
                <button type="submit" class="{{ $btn }}">{{ $verifyFiles ? __('Bir dosya daha yükle') : __('Yükle') }}</button>
            </form>
        </x-admin.card>

        {{-- 3. HESAP --}}
        <x-admin.card class="p-6">
            <p class="text-xs font-bold text-slate-400">3</p>
            <h3 class="text-sm font-semibold text-slate-900">{{ __('TikTok hesabı') }}</h3>
            @if ($connected)
                <p class="mt-3 inline-flex items-center gap-2 rounded-xl bg-emerald-50 px-3 py-2 text-sm font-semibold text-emerald-700">
                    <span class="size-2 rounded-full bg-emerald-500"></span>{{ $account ? __('Bağlı: :name', ['name' => $account]) : __('Bağlı') }}
                </p>
                @if ($privacy !== null)
                    <p class="mt-2 text-xs text-slate-500">{{ $public ? __('Gönderiler herkese açık gider.') : __('TikTok onayı bekleniyor; gönderiler sırada bekliyor.') }}</p>
                @endif
                <form method="POST" action="{{ route('tiktok.disconnect') }}" class="mt-3" data-confirm="{{ __('TikTok bağlantısı kaldırılsın mı? Planlı TikTok paylaşımları gitmez, bekler.') }}">
                    @csrf @method('DELETE')
                    <button type="submit" class="text-xs font-semibold text-red-600 hover:underline">{{ __('Bağlantıyı kaldır') }}</button>
                </form>
            @else
                <p class="mt-1 text-xs leading-relaxed text-slate-500">{{ __('Düğmeye basınca TikTok açılır; hesabına girip izin verirsin, sonra buraya dönersin.') }}</p>
                @if ($hasApp)
                    <a href="{{ route('tiktok.connect') }}" class="mt-4 {{ $tt }}">{{ __('TikTok\'a bağlan') }}</a>
                @else
                    <p class="mt-3 text-xs font-medium text-amber-700">{{ __('Önce 1. adımdaki uygulama bilgilerini kaydet.') }}</p>
                @endif
            @endif
        </x-admin.card>
    </div>

    {{-- İNCELEME --}}
    <x-admin.card class="mt-6 p-6">
        <h3 class="text-sm font-semibold text-slate-900">{{ __('Herkese açık paylaşım için TikTok incelemesi') }}</h3>
        <p class="mt-1 text-xs leading-relaxed text-slate-500">{{ __('TikTok, incelemeden geçmemiş uygulamaların herkese açık hesaba paylaşım yapmasına izin vermez. Uygulama sayfasında "Submit for review" ile başvur; ücretsizdir. Başvuruda şunlar istenir:') }}</p>
        <ul class="mt-2 list-disc space-y-1 pl-4 text-xs leading-relaxed text-slate-500">
            <li>{{ __('Web sitesi: https://tripspoiler.com · Gizlilik ve kullanım koşulları sayfalarının adresleri') }}</li>
            <li>{{ __('Kısa açıklama: kendi travel blog yazılarımızın kapak resimlerini kendi TikTok hesabımızda paylaşıyoruz.') }}</li>
            <li>{{ __('Panelde bağlanma ve paylaşmayı gösteren kısa bir ekran videosu') }}</li>
        </ul>
    </x-admin.card>
    </details>
@endsection
