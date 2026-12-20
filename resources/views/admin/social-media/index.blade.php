@extends('layouts.admin')

@section('title', 'Social Media')

@php
    $statusOptions = [
        'scheduled' => __('Planlandı'),
        'overdue' => __('Saati geçti · gönderilmedi'),
        'published' => __('Yayınlandı'),
        'failed' => __('Başarısız'),
        'cancelled' => __('İptal edildi'),
    ];
    $platformOptions = ['instagram' => 'Instagram', 'tiktok' => 'TikTok'];
    $dirty = collect($filters)->except('view', 'month')->filter()->isNotEmpty();
    $viewUrl = fn ($v) => request()->fullUrlWithQuery(['view' => $v === 'list' ? null : $v, 'page' => null, 'month' => null]);
    $fmt = fn ($d) => $d?->copy()->setTimezone(config('app.timezone'))->format('d.m.Y H:i');
    $field = 'h-10 rounded-xl border border-slate-200 bg-white px-3 text-sm outline-none transition focus:border-brand-900 focus:ring-4 focus:ring-brand-900/10';
@endphp

@section('header')
    <x-admin.page-header :title="__('Social Media')" :breadcrumb="['Yönetim' => route('management.index')]"
        :description="__('ChatGPT bağlantısının planladığı Instagram ve TikTok paylaşımları. Planlanan saat gelince panel kendisi paylaşır ve durumu kendisi yazar; gönderilemezse 30 dakika arayla 3 kez dener.')">
        <x-slot:icon><rect x="3" y="4.5" width="14" height="14" rx="2.5" /><path d="M3 9h14M7 3v3M13 3v3" /><path d="m21.5 13.5-7.5 3 3 1.2 1.2 3z" /></x-slot:icon>
        <a href="{{ request()->fullUrl() }}" class="inline-flex items-center gap-2 rounded-xl bg-white px-4 py-2.5 text-sm font-semibold text-brand-900 shadow-sm ring-1 ring-slate-200 transition hover:bg-slate-50">
            <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 12a9 9 0 1 1-3-6.7L21 8" /><path d="M21 3v5h-5" /></svg>
            {{ __('Yenile') }}
        </a>
    </x-admin.page-header>
@endsection

@section('content')
    {{-- BAĞLANTILAR: bağlı olmayan platformun paylaşımları bekler --}}
    <div class="mb-4 flex flex-wrap gap-2">
        @foreach ($connections as $platform => $c)
            <a href="{{ $c['url'] }}" @class(['inline-flex items-center gap-2 rounded-xl px-3.5 py-2 text-xs font-semibold ring-1 transition', 'bg-emerald-50 text-emerald-800 ring-emerald-200 hover:bg-emerald-100' => $c['connected'] && !($c['paused'] ?? false), 'bg-amber-50 text-amber-900 ring-amber-200 hover:bg-amber-100' => !$c['connected'] || ($c['paused'] ?? false)])>
                @include('admin.social-media._platform', ['platform' => $platform, 'compact' => true])
                {{ $c['connected'] ? (($c['paused'] ?? false) ? __(':platform bağlı · onay bekleniyor, paylaşımlar sırada', ['platform' => $platformOptions[$platform]]) : __(':platform bağlı · paylaşımlar saatinde gider', ['platform' => $platformOptions[$platform]])) : __(':platform bağlı değil · paylaşımlar bekliyor, bağlamak için tıkla', ['platform' => $platformOptions[$platform]]) }}
            </a>
        @endforeach
    </div>

    {{-- SAYILAR --}}
    <div class="grid grid-cols-2 gap-3 lg:grid-cols-4">
        @foreach ([
            ['', __('Toplam paylaşım'), $stats['total'], 'from-brand-900 to-brand-700', null],
            ['published', __('Yayınlandı'), $stats['published'], 'from-emerald-600 to-emerald-500', null],
            ['scheduled', __('Planlandı'), $stats['scheduled'], 'from-sky-600 to-sky-500', $stats['overdue'] ? __(':count tanesinin saati geçti', ['count' => $stats['overdue']]) : null],
            ['failed', __('Başarısız'), $stats['failed'], 'from-rose-600 to-rose-500', $stats['cancelled'] ? __(':count iptal edildi', ['count' => $stats['cancelled']]) : null],
        ] as [$status, $label, $count, $gradient, $note])
            <a href="{{ request()->fullUrlWithQuery(['status' => $status ?: null, 'page' => null]) }}"
                @class(['relative isolate overflow-hidden rounded-2xl bg-gradient-to-br p-4 text-white shadow-sm transition hover:-translate-y-0.5 hover:shadow-lg sm:p-5', $gradient,
                    'ring-4 ring-brand-900/15' => ($filters['status'] ?? '') === $status && $status !== ''])>
                <span class="pointer-events-none absolute -right-6 -top-8 -z-10 size-24 rounded-full bg-white/10" aria-hidden="true"></span>
                <p class="text-xs font-semibold uppercase tracking-wide text-white/75">{{ $label }}</p>
                <p class="mt-1 text-3xl font-extrabold tabular-nums">{{ $count }}</p>
                @if ($note)
                    <p class="mt-0.5 text-xs font-medium text-white/85">{{ $note }}</p>
                @endif
            </a>
        @endforeach
    </div>

    {{-- planlanan saati geçmiş kayıtlar: yayınlandı sayılmaz --}}
    @if ($stats['overdue'])
        <div class="mt-5 flex flex-wrap items-start gap-3 rounded-2xl bg-amber-50 px-5 py-4 text-sm text-amber-900 ring-1 ring-amber-200">
            <svg class="mt-0.5 size-5 shrink-0 text-amber-600" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9" /><path d="M12 7v5l3 2" /></svg>
            <div class="min-w-0 flex-1">
                <p class="font-semibold">{{ __(':count planlanmış gönderinin saati geçti ama henüz gönderilmedi.', ['count' => $stats['overdue']]) }}</p>
                <p class="mt-0.5 text-amber-800">{{ __('Platform bağlı değilse bağlanınca gider; hata varsa panel tekrar dener. Detayda sebebi yazar; “Şimdi paylaş” ile hemen de gönderebilirsin.') }}</p>
            </div>
            <a href="{{ request()->fullUrlWithQuery(['status' => 'overdue', 'page' => null]) }}" class="rounded-xl bg-white px-3.5 py-2 text-xs font-semibold text-amber-900 shadow-sm ring-1 ring-amber-200 transition hover:bg-amber-100">{{ __('Bunları göster') }}</a>
        </div>
    @endif

    {{-- GÖRÜNÜM + FİLTRELER --}}
    <x-admin.card class="mt-5">
        <form method="GET" action="{{ route('social-media.index') }}" class="flex flex-col gap-4 p-5 xl:flex-row xl:items-end">
            @if ($view === 'calendar')
                <input type="hidden" name="view" value="calendar" />
            @endif

            <div class="inline-flex h-10 shrink-0 self-start rounded-xl bg-slate-100 p-1 text-sm font-medium xl:self-end">
                @foreach (['list' => [__('Liste'), '<path d="M8 6h13M8 12h13M8 18h13M3 6h.01M3 12h.01M3 18h.01" />'], 'calendar' => [__('Takvim'), '<rect x="3" y="4" width="18" height="17" rx="2" /><path d="M16 2v4M8 2v4M3 10h18" />']] as $key => [$label, $icon])
                    <a href="{{ $viewUrl($key) }}" @class(['flex items-center gap-1.5 rounded-lg px-3.5 transition', 'bg-white text-brand-900 shadow-sm' => $view === $key, 'text-slate-500 hover:text-slate-800' => $view !== $key])>
                        <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">{!! $icon !!}</svg>{{ $label }}
                    </a>
                @endforeach
            </div>

            <div class="grid flex-1 grid-cols-2 gap-3 md:grid-cols-4">
                @if ($view === 'calendar')
                    <label class="col-span-2 block text-xs font-semibold text-slate-500 md:col-span-2">{{ __('Ay') }}
                        <input type="month" name="month" value="{{ $month->format('Y-m') }}" onchange="this.form.submit()" class="mt-1 block w-full {{ $field }}" />
                    </label>
                @else
                    <label class="block text-xs font-semibold text-slate-500">{{ __('Başlangıç') }}
                        <input type="date" name="from" value="{{ $filters['from'] ?? '' }}" class="mt-1 block w-full {{ $field }}" />
                    </label>
                    <label class="block text-xs font-semibold text-slate-500">{{ __('Bitiş') }}
                        <input type="date" name="to" value="{{ $filters['to'] ?? '' }}" class="mt-1 block w-full {{ $field }}" />
                    </label>
                @endif
                <label class="block text-xs font-semibold text-slate-500">{{ __('Platform') }}
                    <select name="platform" onchange="this.form.submit()" class="mt-1 block w-full {{ $field }}">
                        <option value="">{{ __('Tümü') }}</option>
                        @foreach ($platformOptions as $value => $label)
                            <option value="{{ $value }}" @selected(($filters['platform'] ?? '') === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="block text-xs font-semibold text-slate-500">{{ __('Durum') }}
                    <select name="status" onchange="this.form.submit()" class="mt-1 block w-full {{ $field }}">
                        <option value="">{{ __('Tümü') }}</option>
                        @foreach ($statusOptions as $value => $label)
                            <option value="{{ $value }}" @selected(($filters['status'] ?? '') === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </label>
            </div>

            <div class="flex shrink-0 items-center gap-2">
                <button type="submit" class="h-10 rounded-xl bg-brand-900 px-4 text-sm font-semibold text-white shadow-sm transition hover:bg-brand-800">{{ __('Filtrele') }}</button>
                @if ($dirty)
                    <a href="{{ route('social-media.index', array_filter(['view' => $view === 'calendar' ? 'calendar' : null, 'month' => $filters['month'] ?? null])) }}"
                        class="inline-flex h-10 items-center rounded-xl px-3 text-sm font-medium text-red-600 transition hover:bg-red-50">{{ __('Temizle') }}</a>
                @endif
            </div>
        </form>
    </x-admin.card>

    @if ($view === 'calendar')
        @include('admin.social-media._calendar')
    @else
        {{-- LİSTE: yazı başına bir satır (Instagram + TikTok birlikte); "Detay" ile tüm bilgiler açılır --}}
        <p class="mb-3 mt-6 text-sm text-slate-500">
            {{ __(':posts paylaşım · :articles yazı', ['posts' => $resultCount, 'articles' => $groups->total()]) }}
        </p>

        @if ($groups->isNotEmpty())
        <x-admin.card class="divide-y divide-slate-100 overflow-hidden">
        @endif
        @forelse ($groups as $group)
            @php
                $blog = $group['blog'];
                $title = $blog?->getTranslation('title', 'en', false) ?: __('Silinmiş yazı');
                $captions = $group['posts']->pluck('caption')->filter()->unique();
                $sharedCaption = $captions->count() === 1 ? $group['posts']->first(fn ($p) => filled($p->caption)) : null;
                $open = session('social_open') === $group['key'] || ($errors->any() && $group['posts']->contains('id', (int) old('post_id')));
            @endphp
            <details class="group/row" id="{{ $group['key'] }}" @if ($open) open @endif>
                <summary class="flex cursor-pointer list-none items-center gap-3 px-4 py-3 transition hover:bg-slate-50/80 sm:gap-4 sm:px-5 [&::-webkit-details-marker]:hidden">
                    <div class="w-11 shrink-0 sm:w-12">
                        @include('admin.social-media._image', ['url' => $group['images'][0] ?? null, 'alt' => $title, 'small' => true])
                    </div>
                    <div class="min-w-0 flex-1">
                        <p class="truncate text-sm font-semibold text-slate-900">{{ $title }}</p>
                        <div class="mt-1 flex flex-wrap items-center gap-1.5">
                            @php
                                // satırda iptal edilen kayıt, aynı platformda yerine yenisi varsa gösterilmez (Detay'da durur); yenisi "Yeniden planlandı" olur
                                $replaced = $group['posts']->where('status', 'cancelled')->pluck('platform')
                                    ->intersect($group['posts']->where('status', '!=', 'cancelled')->pluck('platform'))->unique();
                            @endphp
                            @foreach ($group['posts']->reject(fn ($p) => $p->status === 'cancelled' && $replaced->contains($p->platform)) as $post)
                                @php
                                    $state = $post->needsStatusCheck() ? 'overdue' : $post->status;
                                    $tone = ['scheduled' => 'bg-sky-50 text-sky-700 ring-sky-200', 'overdue' => 'bg-amber-50 text-amber-800 ring-amber-200', 'published' => 'bg-emerald-50 text-emerald-700 ring-emerald-200', 'failed' => 'bg-rose-50 text-rose-700 ring-rose-200', 'cancelled' => 'bg-slate-100 text-slate-500 ring-slate-200'][$state] ?? 'bg-slate-100 text-slate-600 ring-slate-200';
                                    $label = $state === 'scheduled' && $replaced->contains($post->platform) ? __('Yeniden planlandı') : ($statusOptions[$state] ?? $post->status);
                                @endphp
                                <span title="{{ ucfirst($post->platform) }} · {{ $label }}" class="inline-flex items-center gap-1 rounded-full py-0.5 pl-0.5 pr-2 text-[11px] font-semibold ring-1 {{ $tone }}">
                                    @include('admin.social-media._platform', ['platform' => $post->platform, 'compact' => true])
                                    <span class="hidden sm:inline">{{ $label }}</span>
                                    <span class="tabular-nums font-medium opacity-80">@php($at = $post->shared_at?->copy()->setTimezone(config('app.timezone'))){{ $at?->format($at->year === now()->year ? 'd.m H:i' : 'd.m.Y H:i') }}</span>
                                </span>
                            @endforeach
                        </div>
                    </div>
                    <span class="inline-flex shrink-0 items-center gap-1 rounded-lg px-2.5 py-1.5 text-xs font-semibold text-brand-700 ring-1 ring-slate-200 transition group-open/row:bg-brand-900 group-open/row:text-white group-open/row:ring-brand-900">
                        <span class="group-open/row:hidden">{{ __('Detay') }}</span>
                        <span class="hidden group-open/row:inline">{{ __('Kapat') }}</span>
                        <svg class="size-3.5 transition group-open/row:rotate-180" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m6 9 6 6 6-6" /></svg>
                    </span>
                </summary>

                {{-- DETAY --}}
                <div class="flex flex-col gap-5 border-t border-slate-100 bg-slate-50/40 p-4 sm:flex-row sm:p-5">
                    <div class="w-full max-w-56 shrink-0 sm:w-44 sm:max-w-none lg:w-52">
                        @include('admin.social-media._image', ['url' => $group['images'][0] ?? null, 'alt' => $title])
                        @if (count($group['images']) > 1)
                            <div class="mt-2 grid grid-cols-4 gap-1.5">
                                @foreach (array_slice($group['images'], 1) as $url)
                                    @include('admin.social-media._image', ['url' => $url, 'alt' => $title, 'small' => true])
                                @endforeach
                            </div>
                        @endif
                    </div>

                    <div class="min-w-0 flex-1">
                        <h2 class="text-base font-semibold leading-snug text-slate-900">{{ $title }}</h2>
                        @if ($blog)
                            <div class="mt-1 flex flex-wrap items-center gap-x-3 gap-y-1 text-xs">
                                <a href="{{ $blog->siteUrl() }}" target="_blank" rel="noopener" class="inline-flex max-w-full items-center gap-1 truncate font-medium text-brand-700 hover:underline">
                                    <svg class="size-3.5 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M15 3h6v6M10 14 21 3M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6" /></svg>
                                    <span class="truncate">{{ \Illuminate\Support\Str::after($blog->siteUrl(), '://') }}</span>
                                </a>
                                <a href="{{ route('blogs.edit', $blog) }}" class="text-slate-500 hover:text-brand-900 hover:underline">{{ __('Panelde aç') }}</a>
                            </div>
                        @endif

                        {{-- platform kayıtları --}}
                        <div class="mt-4 divide-y divide-slate-100 rounded-xl bg-white ring-1 ring-slate-200">
                            @foreach ($group['posts'] as $post)
                                <div class="p-3.5">
                                    <div class="flex flex-wrap items-center gap-2">
                                        @include('admin.social-media._platform', ['platform' => $post->platform])
                                        @include('admin.social-media._status', ['post' => $post])
                                        @if ($post->post_url)
                                            <a href="{{ $post->post_url }}" target="_blank" rel="noopener" class="ml-auto inline-flex items-center gap-1 rounded-lg bg-slate-900 px-2.5 py-1 text-xs font-semibold text-white transition hover:bg-slate-700">
                                                {{ __('Gönderiyi aç') }}
                                                <svg class="size-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M7 17 17 7M8 7h9v9" /></svg>
                                            </a>
                                        @endif
                                    </div>
                                    <dl class="mt-2.5 grid grid-cols-1 gap-x-4 gap-y-1.5 text-xs sm:grid-cols-3">
                                        <div>
                                            <dt class="text-slate-400">{{ __('Planlanan') }}</dt>
                                            <dd class="font-medium tabular-nums text-slate-700">{{ $fmt($post->shared_at) ?? '—' }}</dd>
                                        </div>
                                        <div>
                                            <dt class="text-slate-400">{{ __('Gerçekleşen') }}</dt>
                                            <dd class="font-medium tabular-nums text-slate-700">
                                                @if ($post->publishedTime())
                                                    {{ $fmt($post->publishedTime()) }}
                                                @elseif ($post->needsStatusCheck())
                                                    <span class="text-amber-700">{{ __('Gönderilmedi') }}</span>
                                                @else
                                                    —
                                                @endif
                                            </dd>
                                        </div>
                                        <div class="min-w-0">
                                            <dt class="text-slate-400">{{ $post->metricool_post_id && !$post->external_id ? __('Metricool kimliği') : __('Gönderi kimliği') }}</dt>
                                            <dd class="truncate font-mono text-[11px] text-slate-700" title="{{ $post->external_id ?: $post->metricool_post_id }}">{{ $post->external_id ?: $post->metricool_post_id ?: '—' }}</dd>
                                        </div>
                                    </dl>
                                    @if ($post->status === 'failed' && $post->error)
                                        <p class="mt-2 rounded-lg bg-rose-50 px-3 py-2 text-xs text-rose-800">{{ $post->error }}</p>
                                    @elseif ($post->status === 'scheduled' && $post->error)
                                        <p class="mt-2 rounded-lg bg-amber-50 px-3 py-2 text-xs text-amber-900">{{ __(':tries. deneme olmadı, tekrar denenecek: :error', ['tries' => $post->attempts, 'error' => $post->error]) }}</p>
                                    @endif
                                    @if ($post->status === 'scheduled' && !$post->metricool_post_id)
                                        <form method="POST" action="{{ route('social-media.publish', $post) }}" class="mt-2.5" data-confirm="{{ __(':platform\'da şimdi paylaşılsın mı?', ['platform' => $platformOptions[$post->platform] ?? $post->platform]) }}">
                                            @csrf
                                            <button type="submit" class="inline-flex items-center gap-1.5 rounded-lg bg-brand-900 px-3 py-1.5 text-xs font-semibold text-white shadow-sm transition hover:bg-brand-800">
                                                <svg class="size-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m22 2-7 20-4-9-9-4Z" /><path d="M22 2 11 13" /></svg>
                                                {{ __('Şimdi paylaş') }}
                                            </button>
                                        </form>
                                    @endif
                                    @if (!$sharedCaption && filled($post->caption))
                                        @include('admin.social-media._caption', ['post' => $post])
                                    @endif
                                    @include('admin.social-media._status-form', ['post' => $post])
                                </div>
                            @endforeach
                        </div>

                        @if ($sharedCaption)
                            @include('admin.social-media._caption', ['post' => $sharedCaption, 'both' => $group['posts']->count() > 1])
                        @endif
                    </div>
                </div>
            </details>
        @empty
            <x-admin.card class="px-6 py-14 text-center">
                <p class="text-sm font-semibold text-slate-700">{{ $dirty ? __('Bu filtrelere uyan paylaşım yok.') : __('Henüz paylaşım kaydı yok.') }}</p>
                <p class="mt-1 text-xs text-slate-500">{{ __('ChatGPT bağlantısı planladığı her paylaşımı buraya kaydeder; saati gelince panel paylaşır.') }}</p>
            </x-admin.card>
        @endforelse
        @if ($groups->isNotEmpty())
        </x-admin.card>
        @endif

        @if ($groups->hasPages())
            <div class="mt-4">{{ $groups->links() }}</div>
        @endif
    @endif

    @include('admin.social-media._lightbox')
@endsection
