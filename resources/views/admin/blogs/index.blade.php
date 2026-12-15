@extends('layouts.admin')

@section('title', 'Blog')

@section('header')
    <x-admin.page-header :title="__('Blog')" description="{{ $activeCount }} yayında · toplam {{ $totalCount }} yazı">
        <x-slot:icon><path d="M12 20h9" /><path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4Z" /></x-slot:icon>
        <a href="{{ route('pages.hero-text', \App\Models\Page::where('key', 'blog')->value('id') ?? 0) }}#sehirler"
            class="inline-flex items-center gap-2 rounded-xl px-4 py-2.5 text-sm font-semibold text-amber-700 ring-1 ring-amber-200 transition hover:bg-amber-50">
            <svg class="size-4" fill="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path d="m12 3 2.6 5.6 6.1.7-4.5 4.2 1.2 6L12 16.6l-5.4 2.9 1.2-6-4.5-4.2 6.1-.7Z"/></svg>
            {{ __('Öne çıkan yazılar') }}
        </a>
        <a href="{{ route('blogs.order') }}"
            class="inline-flex items-center gap-2 rounded-xl px-4 py-2.5 text-sm font-semibold text-slate-700 ring-1 ring-slate-200 transition hover:bg-white">
            <svg class="size-4" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><circle cx="9" cy="6" r="1.5"/><circle cx="15" cy="6" r="1.5"/><circle cx="9" cy="12" r="1.5"/><circle cx="15" cy="12" r="1.5"/><circle cx="9" cy="18" r="1.5"/><circle cx="15" cy="18" r="1.5"/></svg>
            {{ __('Sıralama') }}
        </a>
        <a href="{{ route('blogs.import') }}"
            class="inline-flex items-center gap-2 rounded-xl px-4 py-2.5 text-sm font-semibold text-brand-900 ring-1 ring-brand-200 transition hover:bg-brand-50">
            <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="8" y="3" width="8" height="4" rx="1" /><path d="M16 5h2a2 2 0 0 1 2 2v12a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V7a2 2 0 0 1 2-2h2" /><path d="M9 13h6M9 17h4" /></svg>
            {{ __('Hazır yazı yapıştır') }}
        </a>
        <a href="{{ route('blogs.create') }}"
            class="inline-flex items-center gap-2 rounded-xl bg-brand-900 px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-brand-800">
            <x-admin.icon name="plus" /> {{ __('Yeni yazı') }}
        </a>
    </x-admin.page-header>
@endsection

@section('content')
    <x-admin.todo-list :types="['blog']" />
    <x-admin.content-todo :types="['blog']" />
    @php
        $missingCovers = \App\Support\MissingImages::blogs();
    @endphp
    <x-admin.badge-note :count="$missingCovers" :text="__('Menüdeki kırmızı sayı: :n yazının kapak resmi yok. Kapaksız yazı yayında olsa bile sitede görünmez; resim eklenince kendiliğinden yayına girer.', ['n' => $missingCovers])"
        :href="route('blogs.index', ['cover' => 'no'])" :link="__('Kapaksızları göster')" />
    {{-- Toplu işler: başlık kalabalık olmasın diye ayrı kartlarda (simge · ne yapar · kaç tane) --}}
    <div class="mb-5 grid gap-3 [grid-template-columns:repeat(auto-fit,minmax(18rem,1fr))]">
        {{-- "Eksik resimleri üret": süzgece uyan bütün kapaksız yazılar (tüm sayfalar) sırayla ChatGPT'de (resources/js/ai-image.js) --}}
        <div data-ai-all="tile" data-ai-jobs="{{ $coverJobs->toJson() }}" data-ai-size="1600x900"></div>
        {{-- Resim kaydedilince / anahtar değişince sayfa yenilenmeden güncellenir (live-refresh.js) --}}
        <div data-live="blog-publish-buttons" class="contents">
        @if ($draftWithCoverCount > 0)
            <form class="contents" method="POST" action="{{ route('blogs.publish-with-cover') }}" data-confirm="{{ __('Taslakta olup resmi olan :n yazı yayına alınsın mı? Resimsizler taslakta kalır.', ['n' => $draftWithCoverCount]) }}">
                @csrf @method('PATCH')
                <button type="submit" class="group flex h-full min-h-[4.5rem] w-full items-center gap-3 rounded-2xl bg-white p-3 pr-5 text-left shadow-sm ring-1 ring-slate-200/70 transition hover:-translate-y-0.5 hover:shadow-md hover:ring-sky-200">
                    <span class="grid size-11 shrink-0 place-items-center rounded-xl bg-gradient-to-br from-sky-500 to-blue-600 text-white shadow-sm"><svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="3" width="18" height="18" rx="2" /><circle cx="9" cy="9" r="2" /><path d="m21 15-3.1-3.1a2 2 0 0 0-2.8 0L6 21" /></svg></span>
                    <span class="min-w-0 flex-1">
                        <span class="block text-sm font-semibold text-slate-900">{{ __('Resmi olanları yayına al') }}</span>
                        <span class="block text-xs text-slate-500">{{ __('Taslakta bekleyen, kapağı hazır olanlar') }}</span>
                    </span>
                    <span class="text-2xl font-bold tabular-nums text-sky-600">{{ $draftWithCoverCount }}</span>
                </button>
            </form>
        @endif
        @if ($totalCount > $activeCount)
            <form class="contents" method="POST" action="{{ route('blogs.publish-all') }}" data-confirm="{{ __('Taslaktaki :n yazının hepsi yayına alınsın mı? Kapaksız olanlar resim eklenene kadar sitede görünmez.', ['n' => $totalCount - $activeCount]) }}">
                @csrf @method('PATCH')
                <button type="submit" class="group flex h-full min-h-[4.5rem] w-full items-center gap-3 rounded-2xl bg-white p-3 pr-5 text-left shadow-sm ring-1 ring-slate-200/70 transition hover:-translate-y-0.5 hover:shadow-md hover:ring-emerald-200">
                    <span class="grid size-11 shrink-0 place-items-center rounded-xl bg-gradient-to-br from-emerald-500 to-teal-600 text-white shadow-sm"><svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 6 9 17l-5-5" /></svg></span>
                    <span class="min-w-0 flex-1">
                        <span class="block text-sm font-semibold text-slate-900">{{ __('Tüm taslakları yayına aç') }}</span>
                        <span class="block text-xs text-slate-500">{{ __('Kapaksızlar resim eklenene kadar görünmez') }}</span>
                    </span>
                    <span class="text-2xl font-bold tabular-nums text-emerald-600">{{ $totalCount - $activeCount }}</span>
                </button>
            </form>
        @endif
        </div>
    </div>
    <x-admin.card class="overflow-hidden">
        <x-admin.filter-bar :search="$search" placeholder="Başlık ya da URL ara…"
            :tabs="['name' => 'status', 'value' => $status, 'options' => ['' => ['Tümü', $totalCount], 'active' => ['Yayında', $activeCount], 'passive' => ['Taslak', $totalCount - $activeCount]]]"
            :filters="[
                ['name' => 'city', 'label' => 'Şehir', 'value' => $cityId, 'options' => $filterCities->mapWithKeys(fn ($c) => [$c->id => $c->country->flag . ' ' . $c->name])->all() + ($generalCount ? ['none' => __('Genel (şehirsiz)')] : []), 'icon' => 'pin'],
                ['name' => 'cover', 'label' => 'Kapak', 'value' => $cover, 'options' => ['yes' => __('Kapağı olanlar'), 'no' => __('Kapağı olmayanlar')], 'icon' => 'image'],
                ['name' => 'kind', 'label' => 'Tür', 'value' => $kind, 'options' => collect(\App\Models\Blog::KINDS)->map(fn ($label, $key) => __($label) . ' (' . ($kindCounts[$key] ?? 0) . ')')->all(), 'icon' => 'pen'],
            ]" />

        {{-- hızlı seçim: şehirler düzenli bir ızgarada (sayılarıyla); seçince liste o şehre göre süzülür.
 --}}
        @php
            $cityOn = fn ($value) => (string) ($cityId ?? '') === $value;
            $chip = fn (bool $on) => 'inline-flex h-8 shrink-0 items-center gap-1.5 whitespace-nowrap rounded-lg px-3 text-sm font-medium transition ' . ($on ? 'bg-brand-900 text-white shadow-sm' : 'bg-white text-slate-600 ring-1 ring-slate-200 hover:bg-slate-50 hover:text-slate-900');
            $count = fn (bool $on) => 'rounded-md px-1.5 text-xs tabular-nums ' . ($on ? 'bg-white/20 text-white' : 'bg-slate-100 text-slate-500');
        @endphp
        <div class="mx-5 mb-5 rounded-xl bg-slate-50 p-3 ring-1 ring-slate-100">
            <div class="mb-3 flex flex-wrap items-center gap-2">
                <a href="{{ request()->fullUrlWithQuery(['city' => null, 'page' => null]) }}" @class([$chip($cityOn(''))])>
                    {{ __('Tüm şehirler') }} <span @class([$count($cityOn(''))])>{{ $totalCount }}</span>
                </a>
                @if ($generalCount)
                    <a href="{{ request()->fullUrlWithQuery(['city' => 'none', 'page' => null]) }}" @class([$chip($cityOn('none'))])>
                        {{ __('Genel') }} <span @class([$count($cityOn('none'))])>{{ $generalCount }}</span>
                    </a>
                @endif
                @if ($noCoverCount)
                    @php($on = $cover === 'no')
                    <a href="{{ request()->fullUrlWithQuery(['cover' => $on ? null : 'no', 'page' => null]) }}"
                        @class(['ml-auto inline-flex h-8 items-center gap-1.5 whitespace-nowrap rounded-lg px-3 text-sm font-medium transition', 'bg-rose-600 text-white shadow-sm' => $on, 'bg-rose-50 text-rose-700 ring-1 ring-rose-200 hover:bg-rose-100' => !$on])>
                        {{ __('Kapağı yok') }} <span @class(['rounded-md px-1.5 text-xs tabular-nums', 'bg-white/20 text-white' => $on, 'bg-white text-rose-600' => !$on])>{{ $noCoverCount }}</span>
                    </a>
                @endif
            </div>

            @if ($filterCities->isNotEmpty())
                <div class="grid grid-cols-[repeat(auto-fill,minmax(9.5rem,1fr))] gap-1.5">
                    @foreach ($filterCities as $c)
                        @php($on = $cityOn((string) $c->id))
                        <a href="{{ request()->fullUrlWithQuery(['city' => $c->id, 'page' => null]) }}" title="{{ $c->name }}"
                            @class(['flex h-8 min-w-0 items-center justify-between gap-2 rounded-lg px-2.5 text-sm font-medium transition',
                                'bg-brand-900 text-white shadow-sm' => $on, 'bg-white text-slate-700 ring-1 ring-slate-200 hover:ring-brand-300 hover:text-slate-900' => !$on])>
                            <span class="truncate">{{ $c->country->flag }} {{ $c->name }}</span>
                            <span @class(['shrink-0 text-xs tabular-nums', 'text-white/70' => $on, 'text-slate-400' => !$on])>{{ $c->blogs_count }}</span>
                        </a>
                    @endforeach
                </div>
            @endif
        </div>

        @if ($blogs->isEmpty())
            <div class="border-t border-slate-100 px-6 py-16 text-center">
                <p class="text-sm font-semibold text-slate-900">{{ __('Yazı bulunamadı') }}</p>
                <p class="mt-1 text-sm text-slate-500">{{ __('Filtreyi değiştir ya da yeni bir yazı ekle.') }}</p>
            </div>
        @else
            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead class="border-y border-slate-100 bg-slate-50/60 text-xs text-slate-500">
                        <tr>
                            <th class="w-14 py-3 pl-4 pr-0 text-center font-medium" title="{{ __('Sitede bu sırayla görünür (şehir içinde). Tutamaçtan sürükleyerek değiştir.') }}">{{ __('Sıra') }}</th>
                            <th class="px-6 py-3 font-medium">{{ __('Yazı') }}</th>
                            <th class="px-6 py-3 font-medium">{{ __('Şehir') }}</th>
                            <th class="px-6 py-3 font-medium">{{ __('Yayın tarihi') }}</th>
                            <th class="px-6 py-3 text-right font-medium">{{ __('Okunma (30 gün)') }}</th>
                            <th class="px-6 py-3 font-medium">{{ __('Yayında') }}</th>
                            <th class="px-6 py-3"><span class="sr-only">{{ __('İşlemler') }}</span></th>
                        </tr>
                    </thead>
                    {{-- tutamaçtan sürükle-bırak: aynı şehirdeki yazılar arasında (resources/js/sortable-cards.js) --}}
                    <tbody class="divide-y divide-slate-100" data-sortable-grid data-sortable-list data-order-key="blogs" data-order-url="{{ route('blogs.reorder') }}">
                        @foreach ($blogs as $blog)
                            <tr class="bg-white transition hover:bg-slate-50/60" data-card="{{ $blog->id }}" data-group="{{ $blog->city_id ?? 'none' }}">
                                <td class="py-3 pl-4 pr-0">
                                    <div class="flex items-center gap-1">
                                        <span data-drag-handle draggable="true" title="{{ __('Sürükleyerek sırala') }}"
                                            class="grid size-7 cursor-grab place-items-center rounded-lg text-slate-300 transition hover:bg-slate-100 hover:text-slate-600 active:cursor-grabbing">
                                            <svg class="size-4" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><circle cx="9" cy="6" r="1.6" /><circle cx="15" cy="6" r="1.6" /><circle cx="9" cy="12" r="1.6" /><circle cx="15" cy="12" r="1.6" /><circle cx="9" cy="18" r="1.6" /><circle cx="15" cy="18" r="1.6" /></svg>
                                        </span>
                                        <span data-card-number class="min-w-5 text-center text-sm font-bold tabular-nums text-slate-500">{{ $positions[$blog->id] ?? '' }}</span>
                                    </div>
                                </td>
                                <td class="px-6 py-3">
                                    <div class="flex items-center gap-3.5">
                                        @if ($url = $blog->coverUrl('sm'))
                                            <img data-zoom data-image-thumb src="{{ $url }}" alt="" loading="lazy" class="h-12 w-16 shrink-0 rounded-lg object-cover ring-1 ring-slate-200" style="object-position: {{ $blog->cover_focus ?? 50 }}% center" />
                                        @else
                                            <span data-image-thumb class="grid h-12 w-16 shrink-0 place-items-center rounded-lg bg-slate-100 text-slate-400 ring-1 ring-slate-200" title="{{ __('Kapak görseli yok') }}">
                                                <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="4" width="18" height="16" rx="2" /><circle cx="9" cy="10" r="2" /><path d="m21 16-5-5L5 20" /></svg>
                                            </span>
                                        @endif
                                        <div class="min-w-0 max-w-sm" title="{{ $blog->title }}">
                                            <a href="{{ route('blogs.edit', $blog) }}" class="line-clamp-1 font-semibold text-slate-900 hover:text-brand-900 hover:underline">{{ $blog->title }}</a>
                                            <div class="mt-0.5 flex flex-wrap items-center gap-1.5 text-xs text-slate-500">
                                                @if ($blog->kind === 'news')
                                                    <span class="rounded-md bg-sky-50 px-1.5 py-0.5 font-semibold text-sky-700 ring-1 ring-sky-200" title="{{ __('Sitede Travel News\'te görünür') }}">{{ __('Haber') }}</span>
                                                @endif
                                                <x-admin.todo-pill type="blog" :id="$blog->id" />
                                                @unless ($blog->cover_path)
                                                    <a data-image-gone href="{{ route('blogs.edit', $blog) }}" class="rounded-md bg-rose-50 px-1.5 py-0.5 font-semibold text-rose-700 ring-1 ring-rose-200 hover:bg-rose-100">{{ __('Resim eksik') }}</a>
                                                @endunless
                                                @if ($blog->on_pinterest)
                                                    <span class="rounded-md bg-red-50 px-1.5 py-0.5 font-semibold text-[#e60023] ring-1 ring-red-100" title="{{ __('Pinterest\'e gönderildi') }}">Pinterest ✓</span>
                                                @endif
                                                <span>{{ $blog->readingMinutes() }} dk okuma</span>
                                                @if ($blog->activities_count)
                                                    <span class="rounded-md bg-slate-100 px-1.5 py-0.5 font-medium text-slate-600">{{ $blog->activities_count }} aktivite</span>
                                                @endif
                                                @if ($blog->otherLocales())
                                                    <span class="rounded-md bg-brand-50 px-1.5 py-0.5 font-medium text-brand-900" title="{{ strtoupper(implode(', ', $blog->otherLocales())) }}">+{{ count($blog->otherLocales()) }} dil</span>
                                                @endif
                                            </div>
                                        </div>
                                    </div>
                                </td>
                                <td class="px-6 py-3 text-slate-700">{{ $blog->cities->isEmpty() ? __('Genel (tüm şehirler)') : $blog->cities->map(fn ($c) => $c->country->flag . ' ' . $c->name)->join(', ') }}</td>
                                <td class="whitespace-nowrap px-6 py-3 text-slate-600">{{ $blog->published_at?->locale(app()->getLocale())->translatedFormat('j M Y') ?? '—' }}</td>
                                <td class="px-6 py-3 text-right font-semibold tabular-nums text-slate-900">{{ number_format($views[$blog->id] ?? 0, 0, ',', '.') }}</td>
                                <td class="px-6 py-3">
                                    <x-admin.toggle :action="route('blogs.toggle', $blog)" :active="$blog->active" :label="__(':name yayında', ['name' => $blog->title])" />
                                    @if ($blog->active && !$blog->cover_path)
                                        <span data-image-gone class="mt-1 block whitespace-nowrap text-[11px] font-semibold text-amber-600" title="{{ __('Resim eklenince sitede kendiliğinden görünür') }}">{{ __('Resim yok · sitede görünmüyor') }}</span>
                                    @endif
                                </td>
                                <td class="px-6 py-3">
                                    <div class="flex items-center justify-end gap-1.5">
                                            {{-- ChatGPT ile üret + Yapıştır: kapak düzenleme sayfasına girmeden kaydedilir (resources/js/ai-image.js) --}}
                                            <div class="flex shrink-0 items-center gap-1.5" data-ai-row-slot>
                                                <input type="file" accept="image/jpeg,image/png,image/webp" class="hidden" data-ai-quick @if ($blog->cover_path) data-ai-has-image @endif data-ai-size="1600x900"
                                                    data-ai-title="{{ $blog->title }}" data-ai-context="{{ $blog->cities->isEmpty() ? '' : 'City: ' . $blog->cities->pluck('name')->join(', ') }}"
                                                    data-upload-url="{{ route('blogs.cover', $blog) }}"
                                                    data-auto-url="{{ \App\Support\QuickCover::autoUrl('blog', $blog->id) }}" data-status-url="{{ route('chatgpt-image.status', ['blog', $blog->id]) }}">
                                            </div>
                                        <x-admin.view-on-site :url="$blog->siteUrl()" :active="$blog->active" :toggle="route('blogs.toggle', $blog)" />
                                        <a href="{{ route('blogs.edit', $blog) }}" data-tip="{{ __('Düzenle') }}" aria-label="{{ __('Düzenle') }}"
                                            class="grid size-9 shrink-0 place-items-center rounded-lg bg-blue-50 text-blue-700 ring-1 ring-blue-100 transition hover:bg-blue-100 hover:ring-blue-200">
                                            <x-admin.icon name="pencil" class="size-[18px]" />
                                        </a>
                                        <form action="{{ route('blogs.destroy', $blog) }}" method="POST" data-confirm="{{ __('":name" silinsin mi?', ['name' => $blog->title]) }}">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" data-tip="{{ __('Sil') }}" aria-label="{{ $blog->title }} sil"
                                                class="grid size-9 place-items-center rounded-lg text-slate-400 transition hover:bg-red-50 hover:text-red-600">
                                                <x-admin.icon name="trash" class="size-[18px]" />
                                            </button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="flex items-center justify-between border-t border-slate-100 px-6 py-3.5 text-sm text-slate-500">
                <span class="hidden font-medium text-emerald-700" data-order-saved="blogs">✓ {{ __('Sıra kaydedildi') }}</span>
                <span>{{ __('Toplam') }} <strong class="font-semibold text-slate-700">{{ $blogs->total() }}</strong> {{ __('yazı') }}</span>
                @if ($blogs->hasPages()) {{ $blogs->links() }} @endif
            </div>
        @endif
    </x-admin.card>
@endsection

@push('scripts')
    <script>
        // Yayında anahtarı değişince üstteki "yayına al" düğmelerinin sayıları güncellensin
        document.addEventListener('toggled', () => window.liveRefresh?.());
    </script>
@endpush
