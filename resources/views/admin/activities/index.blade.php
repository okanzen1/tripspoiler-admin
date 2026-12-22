@extends('layouts.admin')

@section('title', 'Aktiviteler')

@section('header')
    <x-admin.page-header :title="__('Aktiviteler')" description="{{ $activeCount }} yayında · toplam {{ $totalCount }} aktivite">
        <x-slot:icon><path d="M4 7h16v4a2 2 0 0 0 0 4v4H4v-4a2 2 0 0 0 0-4Z" /><path d="M14 7v12" stroke-dasharray="2 2" /></x-slot:icon>
        <a href="{{ route('partner-links.index') }}" title="{{ __('Listenin sonunda partnerin şehir sayfasına giden kartlar') }}"
            class="inline-flex items-center gap-2 rounded-xl bg-white px-4 py-2.5 text-sm font-semibold text-emerald-700 ring-1 ring-emerald-200 transition hover:bg-emerald-50">
            <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M14 4h6v6M20 4l-9 9M18 14v4a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h4" /></svg>
            {{ __('Partner bağlantıları') }}
            @if ($missingLinkImages = \App\Support\MissingImages::partnerLinks())
                <span class="rounded-full bg-rose-500 px-1.5 py-0.5 text-[11px] font-bold leading-none text-white" title="{{ __(':n kartın resmi yok', ['n' => $missingLinkImages]) }}">{{ $missingLinkImages }}</span>
            @endif
        </a>
        <a href="{{ route('activities.create') }}"
            class="inline-flex items-center gap-2 rounded-xl bg-brand-900 px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-brand-800">
            <x-admin.icon name="plus" /> {{ __('Yeni aktivite') }}
        </a>
    </x-admin.page-header>
@endsection

@section('content')
    <x-admin.todo-list :types="['activity']" />
    <x-admin.content-todo :types="['activity']" />
    <x-admin.badge-note tone="sky" :count="\App\Support\LinkTodo::activitiesWithoutBlog()" :text="__('Menüdeki mavi sayı: :n ürünün kendi blogu yok. Her ürüne bir blog yazılmalı (ürünü blogun bağlı aktivitelerine ekle).', ['n' => \App\Support\LinkTodo::activitiesWithoutBlog()])"
        :href="route('activities.index', ['blog' => 'no'])" :link="__('Bloğu olmayanları göster')" />
    {{-- Resmi hiç olmayan aktivitelere ChatGPT'de 6'şar resim (1. kapak, kalanlar farklı açılar), sırayla tek tek (resources/js/ai-image.js) --}}
    <div class="mb-5 grid gap-3 [grid-template-columns:repeat(auto-fit,minmax(18rem,1fr))]">
        <div data-ai-all="tile" data-ai-pack="{{ json_encode($imageJobs, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }}" data-ai-size="1600x900" data-ai-scope="{{ __('Resmi olmayan aktiviteler, her birine :n resim', ['n' => \App\Support\QuickCover::ACTIVITY_SLOTS]) }}"></div>
        {{-- Yayına almayı kullanıcı yapar: resmi tamamlanan taslaklar (GetYourGuide'da 6 resim) tek tuşla; resim gelince sayfa yenilenmeden güncellenir --}}
        <div data-live="activity-publish-buttons" class="contents">
        @if ($readyDraftCount > 0)
            <form class="contents" method="POST" action="{{ route('activities.publish-ready') }}" data-confirm="{{ __('Taslakta olup resimleri tamamlanan :n aktivite yayına alınsın mı? Resmi eksik olanlar taslakta kalır.', ['n' => $readyDraftCount]) }}">
                @csrf @method('PATCH')
                <button type="submit" class="group flex h-full min-h-[4.5rem] w-full items-center gap-3 rounded-2xl bg-white p-3 pr-5 text-left shadow-sm ring-1 ring-slate-200/70 transition hover:-translate-y-0.5 hover:shadow-md hover:ring-sky-200">
                    <span class="grid size-11 shrink-0 place-items-center rounded-xl bg-gradient-to-br from-sky-500 to-blue-600 text-white shadow-sm"><svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="3" width="18" height="18" rx="2" /><circle cx="9" cy="9" r="2" /><path d="m21 15-3.1-3.1a2 2 0 0 0-2.8 0L6 21" /></svg></span>
                    <span class="min-w-0 flex-1">
                        <span class="block text-sm font-semibold text-slate-900">{{ __('Resmi tamamlananları yayına al') }}</span>
                        <span class="block text-xs text-slate-500">{{ __('Taslakta bekleyen, resimleri hazır olanlar') }}</span>
                    </span>
                    <span class="text-2xl font-bold tabular-nums text-sky-600">{{ $readyDraftCount }}</span>
                </button>
            </form>
        @endif
        </div>
    </div>
    <x-admin.card class="overflow-hidden">
        <x-admin.filter-bar :search="$search" placeholder="Aktivite adı ya da URL ara…"
            :tabs="['name' => 'status', 'value' => $status, 'options' => ['' => ['Tümü', $filteredTotal], 'active' => ['Yayında', $filteredActive], 'passive' => ['Pasif', $filteredTotal - $filteredActive]]]"
            :filters="[
                ['name' => 'city', 'label' => 'Şehir', 'value' => $cityId, 'options' => $filterCities->mapWithKeys(fn ($c) => [$c->id => $c->country->flag . ' ' . $c->name])->all(), 'icon' => 'pin'],
                ['name' => 'partner', 'label' => 'Partner', 'value' => $partnerId, 'options' => $filterPartners->all(), 'icon' => 'link'],
                ['name' => 'type', 'label' => 'Tür', 'value' => $type?->value, 'options' => collect(\App\Enums\ActivityType::cases())->mapWithKeys(fn ($t) => [$t->value => $t->label()])->all(), 'icon' => 'ticket'],
                ['name' => 'popular', 'label' => 'Öne çıkan', 'value' => $popular, 'options' => ['yes' => __('Öne çıkarılanlar'), 'no' => __('Öne çıkarılmayanlar')], 'icon' => 'star'],
                ['name' => 'blog', 'label' => 'Blog', 'value' => $blog, 'options' => ['no' => __('Bloğu olmayanlar'), 'yes' => __('Bloğu olanlar')], 'icon' => 'pen'],
                ['name' => 'image', 'label' => 'Resim', 'value' => $image, 'options' => ['no' => __('Resmi olmayanlar'), 'partial' => __('Resmi yarım kalanlar (6\'dan az)'), 'yes' => __('Resmi olanlar')], 'icon' => 'image'],
            ]" />

        @if ($activities->isEmpty())
            <div class="border-t border-slate-100 px-6 py-16 text-center">
                <div class="mx-auto grid size-12 place-items-center rounded-2xl bg-brand-50 text-brand-900"><x-admin.icon name="search" class="size-6" /></div>
                <p class="mt-4 text-sm font-semibold text-slate-900">{{ __('Aktivite bulunamadı') }}</p>
                <p class="mt-1 text-sm text-slate-500">{{ __('Filtreyi değiştir ya da yeni bir aktivite ekle.') }}</p>
            </div>
        @else
            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead class="border-y border-slate-100 bg-slate-50/60 text-xs text-slate-500">
                        <tr>
                            <th class="w-14 py-3 pl-4 pr-0 text-center font-medium" title="{{ __('Sitede bu sırayla görünür (şehir içinde). Tutamaçtan sürükleyerek değiştir.') }}">{{ __('Sıra') }}</th>
                            <th class="px-6 py-3 font-medium">{{ __('Aktivite') }}</th>
                            <th class="px-6 py-3 font-medium">{{ __('Şehir') }}</th>
                            <th class="px-6 py-3 font-medium">{{ __('Partner') }}</th>
                            <th class="px-6 py-3 text-right font-medium">{{ __('Tıklama (30 gün)') }}</th>
                            <th class="px-6 py-3 text-right font-medium" title="{{ __('Wikipedia sayfasının son 30 gündeki okunma sayısı; her gece güncellenir. Yüksek olan önce gösterilir.') }}">{{ __('Wikipedia ilgisi') }}</th>
                            <th class="px-6 py-3 text-center font-medium" title="{{ __('Yıldızlı ürünler şehrinin en başında gösterilir (elle seçim)') }}">{{ __('Öne çıkan') }}</th>
                            <th class="px-6 py-3 font-medium">{{ __('Yayında') }}</th>
                            <th class="px-6 py-3"><span class="sr-only">{{ __('İşlemler') }}</span></th>
                        </tr>
                    </thead>
                    {{-- tutamaçtan sürükle-bırak: aynı şehirdeki aktiviteler arasında (resources/js/sortable-cards.js) --}}
                    <tbody class="divide-y divide-slate-100" data-sortable-grid data-sortable-list data-order-key="activities" data-order-url="{{ route('activities.reorder') }}">
                        @foreach ($activities as $activity)
                            <tr class="bg-white transition hover:bg-slate-50/60" data-card="{{ $activity->id }}" data-group="{{ $activity->city_id }}">
                                <td class="py-3 pl-4 pr-0">
                                    <div class="flex items-center gap-1">
                                        <span data-drag-handle draggable="true" title="{{ __('Sürükleyerek sırala') }}"
                                            class="grid size-7 cursor-grab place-items-center rounded-lg text-slate-300 transition hover:bg-slate-100 hover:text-slate-600 active:cursor-grabbing">
                                            <svg class="size-4" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><circle cx="9" cy="6" r="1.6" /><circle cx="15" cy="6" r="1.6" /><circle cx="9" cy="12" r="1.6" /><circle cx="15" cy="12" r="1.6" /><circle cx="9" cy="18" r="1.6" /><circle cx="15" cy="18" r="1.6" /></svg>
                                        </span>
                                        <span data-card-number class="min-w-5 text-center text-sm font-bold tabular-nums text-slate-500">{{ $positions[$activity->id] ?? '' }}</span>
                                    </div>
                                </td>
                                <td class="px-6 py-3">
                                    <div class="flex items-center gap-3.5">
                                        @if ($url = $activity->cover?->url('sm'))
                                            <img data-zoom data-image-thumb src="{{ $url }}" alt="" loading="lazy" class="h-12 w-16 shrink-0 rounded-lg object-cover ring-1 ring-slate-200" />
                                        @else
                                            <span data-image-thumb class="grid h-12 w-16 shrink-0 place-items-center rounded-lg bg-slate-100 text-slate-400 ring-1 ring-slate-200" title="{{ __('Görsel yok') }}">
                                                <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="4" width="18" height="16" rx="2" /><circle cx="9" cy="10" r="2" /><path d="m21 16-5-5L5 20" /></svg>
                                            </span>
                                        @endif
                                        <div class="min-w-0 max-w-md">
                                            <a href="{{ route('activities.edit', $activity) }}" class="line-clamp-1 font-semibold text-slate-900 hover:text-brand-900 hover:underline">{{ $activity->name }}</a>
                                            <div class="mt-0.5 flex flex-wrap items-center gap-1.5 text-xs text-slate-500">
                                                <span class="rounded-md bg-slate-100 px-1.5 py-0.5 font-medium text-slate-600">{{ $activity->type->label() }}</span>
                                                <x-admin.todo-pill type="activity" :id="$activity->id" />
                                                @unless ($activity->blogs_count)
                                                    <span class="rounded-md bg-sky-50 px-1.5 py-0.5 font-semibold text-sky-700 ring-1 ring-sky-200" title="{{ __('Bu ürüne ait blog yazısı yok') }}">{{ __('Blog yok') }}</span>
                                                @endunless
                                                @if ($activity->images_count > 0 && $activity->images_count < \App\Support\QuickCover::ACTIVITY_SLOTS && \App\Http\Controllers\ActivityController::aiGallery($activity))
                                                    <span class="rounded-md bg-amber-50 px-1.5 py-0.5 font-semibold text-amber-700 ring-1 ring-amber-200" title="{{ __('ChatGPT yarıda kaldı (ör. günlük sınır). Mor düğme ya da üstteki kart kalanları üretir.') }}">{{ __('Resim :n/:t · eksik', ['n' => $activity->images_count, 't' => \App\Support\QuickCover::ACTIVITY_SLOTS]) }}</span>
                                                @endif
                                                @if ($activity->otherLocales())
                                                    <span class="rounded-md bg-brand-50 px-1.5 py-0.5 font-medium text-brand-900" title="{{ strtoupper(implode(', ', $activity->otherLocales())) }}">+{{ count($activity->otherLocales()) }} dil</span>
                                                @endif
                                            </div>
                                        </div>
                                    </div>
                                </td>
                                <td class="px-6 py-3 text-slate-700">
                                    <span class="whitespace-nowrap">{{ $activity->city->country->flag }} {{ $activity->city->name }}</span>
                                </td>
                                <td class="px-6 py-3">
                                    @if ($activity->partner)
                                        <span class="flex items-center gap-2 whitespace-nowrap text-slate-700"><x-admin.partner-logo :partner="$activity->partner" class="size-7" /> {{ $activity->partner->name }}</span>
                                    @else
                                        <span class="rounded-md bg-amber-50 px-1.5 py-0.5 text-xs font-medium text-amber-700">{{ __('Partner yok') }}</span>
                                    @endif
                                </td>
                                <td class="px-6 py-3 text-right font-semibold tabular-nums text-slate-900">{{ number_format($clicks[$activity->id] ?? 0, 0, ',', '.') }}</td>
                                <td class="whitespace-nowrap px-6 py-3 text-right tabular-nums">
                                    @if ($activity->wiki_views !== null)
                                        <span class="font-semibold text-slate-900" title="{{ $activity->wiki_title }}">{{ number_format($activity->wiki_views, 0, ',', '.') }}</span>
                                    @elseif ($activity->wiki_title && $activity->wiki_views_at)
                                        <span class="text-xs font-medium text-amber-700" title="{{ $activity->wiki_title }}">{{ __('Bulunamadı') }}</span>
                                    @elseif ($activity->wiki_title)
                                        <span class="text-xs text-slate-400">{{ __('Bekliyor') }}</span>
                                    @else
                                        <span class="text-slate-300" title="{{ __('Wikipedia sayfası girilmemiş') }}">—</span>
                                    @endif
                                </td>
                                <td class="px-6 py-3 text-center">
                                    <x-admin.toggle variant="star" :action="route('activities.popular', $activity)" :active="$activity->is_popular" :label="__('Elle öne çıkar (şehrinde en başta)')" />
                                </td>
                                <td class="px-6 py-3">
                                    <x-admin.toggle :action="route('activities.toggle', $activity)" :active="$activity->active" :label="__(':name yayında', ['name' => $activity->name])" />
                                    @if ($activity->active && !$activity->cover)
                                        <span class="mt-1 block whitespace-nowrap text-[11px] font-semibold text-amber-600" title="{{ __('Resim eklenince sitede kendiliğinden görünür') }}">{{ __('Resim yok · sitede görünmüyor') }}</span>
                                    @endif
                                </td>
                                <td class="px-6 py-3">
                                    <div class="flex items-center justify-end gap-1.5">
                                        {{-- ChatGPT ile resim üret + Yapıştır: resmi yoksa 6 resim (1. kapak), azsa 6'ya tamamlar, çoksa 1 resim ekler --}}
                                        @php
                                            $slots = \App\Support\QuickCover::ACTIVITY_SLOTS;
                                            $have = $activity->images_count;
                                            $rowSlots = $have >= $slots ? [$have + 1] : range($have + 1, $slots);
                                        @endphp
                                        <span class="hidden items-center gap-1.5 sm:flex" data-ai-row-slot>
                                            <input type="file" accept="image/jpeg,image/png,image/webp" class="hidden" data-ai-quick @if ($have) data-ai-has-image @endif data-ai-size="1600x900"
                                                data-ai-jobs="{{ json_encode(\App\Http\Controllers\ActivityController::imageJobs($activity, $rowSlots)) }}"
                                                data-ai-tip="{{ $have ? __('ChatGPT ile :n resim daha üret', ['n' => count($rowSlots)]) : __('ChatGPT ile :n resim üret (1. kapak)', ['n' => count($rowSlots)]) }}"
                                                data-upload-url="{{ route('quick-cover.store', ['activity', $activity->id, 'slot' => $have ? $have + 1 : 1]) }}">
                                        </span>
                                        <a href="{{ route('reviews.create', ['bulk' => 1, 'activity' => $activity->id]) }}" data-tip="{{ __('Yorum ekle') }}" aria-label="{{ __('Yorum ekle') }}"
                                            class="grid size-9 shrink-0 place-items-center rounded-lg bg-amber-50 text-amber-700 ring-1 ring-amber-100 transition hover:bg-amber-100 hover:ring-amber-200">
                                            <x-admin.icon name="star" class="size-[18px]" />
                                        </a>
                                        <x-admin.view-on-site :url="$activity->siteUrl()" :active="$activity->active" :toggle="route('activities.toggle', $activity)" />
                                        <a href="{{ route('activities.edit', $activity) }}" data-tip="{{ __('Düzenle') }}" aria-label="{{ __('Düzenle') }}"
                                            class="grid size-9 shrink-0 place-items-center rounded-lg bg-blue-50 text-blue-700 ring-1 ring-blue-100 transition hover:bg-blue-100 hover:ring-blue-200">
                                            <x-admin.icon name="pencil" class="size-[18px]" />
                                        </a>
                                        <form action="{{ route('activities.destroy', $activity) }}" method="POST" data-confirm="{{ __('":name" silinsin mi? Görselleriyle birlikte silinir.', ['name' => $activity->name]) }}">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" data-tip="{{ __('Sil') }}" aria-label="{{ $activity->name }} sil"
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
                <span class="hidden items-center gap-1.5 font-medium text-emerald-700" data-order-saved="activities">✓ {{ __('Sıra kaydedildi') }}</span>
                <span>{{ __('Toplam') }} <strong class="font-semibold text-slate-700">{{ $activities->total() }}</strong> {{ __('aktivite') }}</span>
                @if ($activities->hasPages()) {{ $activities->links() }} @endif
            </div>
        @endif
    </x-admin.card>
@endsection
