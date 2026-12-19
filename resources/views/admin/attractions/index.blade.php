@extends('layouts.admin')

@section('title', 'Yerler')

@section('header')
    <x-admin.page-header :title="__('Yerler')" :description="__('Topkapı Sarayı, Akropolis gibi yer sayfaları: o yerin bütün biletleri, açılış saatleri, nasıl gidilir ve SSS. Google\'da “topkapi palace tickets” gibi aramalara cevap verir.')">
        <x-slot:icon><path d="M3 21h18M5 21V10l7-5 7 5v11M9 21v-6h6v6" /></x-slot:icon>
        <a href="{{ route('attractions.create') }}" class="inline-flex items-center gap-2 rounded-xl bg-brand-900 px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-brand-800">
            <x-admin.icon name="plus" /> {{ __('Yeni yer') }}
        </a>
    </x-admin.page-header>
@endsection

@section('content')
    <x-admin.todo-list :types="['attraction']" />
    <x-admin.content-todo :types="['attraction']" />
    <x-admin.badge-note :count="$missingImages" :text="__('Menüdeki kırmızı sayı: :n yerin resmi yok. Resimsiz yer sitede görünmez; resim eklenince kendiliğinden yayına girer.', ['n' => $missingImages])"
        :href="route('attractions.index', ['image' => 'no'])" :link="__('Resmi eksikleri göster')" />
    <x-admin.badge-note tone="sky" :count="\App\Support\LinkTodo::attractionsWithoutActivity()" :text="__('Menüdeki mavi sayı: :n yere hiç aktivite bağlı değil. Sayfada bilet görünmez; o yerin ürününü ekleyip bağla.', ['n' => \App\Support\LinkTodo::attractionsWithoutActivity()])"
        :href="route('attractions.index', ['linked' => 'no'])" :link="__('Aktivitesi olmayanları göster')" />
    {{-- Bütün şehirlerdeki resimsiz yerler sırayla ChatGPT'de üretilir; üretim sürerken "Durdur" olur (resources/js/ai-image.js) --}}
    <div class="mb-5 grid gap-3 [grid-template-columns:repeat(auto-fit,minmax(18rem,1fr))]">
        <div data-ai-all="tile" data-ai-jobs="{{ $imageJobs->toJson() }}" data-ai-size="1600x900" data-ai-scope="{{ __('Bütün şehirlerdekiler, sırayla tek tek') }}"></div>
    </div>
    <x-admin.card class="overflow-hidden">
        <x-admin.filter-bar :search="$search" placeholder="Yer adı ya da URL ara…"
            :tabs="['name' => 'status', 'value' => $status, 'options' => ['' => ['Tümü', $totalCount], 'active' => ['Yayında', $activeCount], 'passive' => ['Kapalı', $totalCount - $activeCount]]]"
            :filters="[
                ['name' => 'city', 'label' => 'Şehir', 'value' => $selectedCity?->id, 'options' => $menu->filter(fn ($m) => $m['city'])->mapWithKeys(fn ($m) => [$m['city']->id => trim(($m['city']->country?->flag ?? '') . ' ' . $m['city']->name) . ' (' . $m['count'] . ')' . ($m['missing'] ? ' · ' . __(':n resim eksik', ['n' => $m['missing']]) : '')])->all(), 'icon' => 'pin'],
                ['name' => 'linked', 'label' => 'Aktivite', 'value' => $linked, 'options' => ['no' => __('Aktivitesi olmayanlar'), 'yes' => __('Aktivitesi olanlar')], 'icon' => 'ticket'],
                ['name' => 'image', 'label' => 'Resim', 'value' => $image, 'options' => ['no' => __('Resmi eksik'), 'yes' => __('Resmi var')], 'icon' => 'image'],
            ]" />

        @if ($menu->isEmpty())
            <div class="border-t border-slate-100 px-6 py-16 text-center">
                <p class="text-sm font-semibold text-slate-900">{{ $filtered ? __('Yer bulunamadı') : __('Henüz yer yok') }}</p>
                <p class="mt-1 text-sm text-slate-500">{{ $filtered ? __('Filtreyi değiştir.') : __('İlk yeri ekle (ör. Topkapı Sarayı) ve biletlerini bağla.') }}</p>
            </div>
        @elseif (!$selectedCity && blank($search))
            {{-- Şehir seçilmemişse önce şehirler listelenir; tıklanınca o şehrin yerleri açılır. Resmi eksik şehirler en altta. --}}
            <ul class="divide-y divide-slate-100 border-t border-slate-100">
                @foreach ($menu->filter(fn ($m) => $m['city'])->sortBy(fn ($m) => $m['missing'] ? 1 : 0)->values() as $m)
                    <li>
                        <a href="{{ route('attractions.index', array_merge(request()->except('city', 'page'), ['city' => $m['city']->id])) }}" class="group flex flex-wrap items-center gap-x-4 gap-y-2 px-6 py-3 transition hover:bg-slate-50">
                            <span class="grid size-9 shrink-0 place-items-center rounded-xl bg-slate-100 text-lg leading-none">{{ $m['city']->country?->flag ?: '📍' }}</span>
                            <div class="min-w-0 flex-1">
                                <div class="flex flex-wrap items-center gap-2">
                                    <p class="font-semibold text-slate-900">{{ $m['city']->name }}</p>
                                    <span class="text-sm text-slate-500">{{ $m['city']->country?->name }} · {{ __(':n yer', ['n' => $m['count']]) }}</span>
                                    @if ($m['missing'])
                                        <span class="inline-flex items-center gap-1 rounded-full bg-rose-50 px-2 py-0.5 text-[11px] font-semibold text-rose-700 ring-1 ring-rose-200">{{ __(':n resim eksik', ['n' => $m['missing']]) }}</span>
                                    @endif
                                </div>
                            </div>
                            <span class="text-sm font-semibold text-brand-900 transition group-hover:translate-x-1">{{ __('Aç') }} →</span>
                        </a>
                    </li>
                @endforeach
            </ul>
        @else
            @if ($selectedCity)
                <a href="{{ route('attractions.index', request()->except('city', 'page')) }}" class="flex items-center gap-2 border-t border-slate-100 px-6 py-3 text-sm font-semibold text-brand-900 hover:bg-slate-50">← {{ __('Bütün şehirler') }} <span class="font-normal text-slate-400">· {{ $selectedCity->name }}</span></a>
            @endif
            <ul class="divide-y divide-slate-100 border-t border-slate-100">
                @foreach ($items as $attraction)
                    <li class="relative flex items-center gap-4 px-6 py-4 transition hover:bg-slate-50/60">
                        <span class="relative z-10 size-14 shrink-0 overflow-hidden rounded-xl bg-slate-100">
                            @if ($attraction->image_path)<img data-zoom data-image-thumb src="{{ $attraction->imageUrl('sm') }}" alt="" class="size-full object-cover">@else<span data-image-thumb data-thumb-class="size-full object-cover" class="grid size-full place-items-center text-rose-300 ring-1 ring-inset ring-rose-200"><svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="4" width="18" height="16" rx="2" /><circle cx="9" cy="10" r="2" /><path d="m21 16-5-5L5 20" /></svg></span>@endif
                        </span>
                        <div class="min-w-0 flex-1">
                            {{-- satırın her yeri tıklanır (bağlantı satırı kaplar); sağdaki rozet ve "Sitede aç" üstte kalır --}}
                            <a href="{{ route('attractions.edit', $attraction) }}" class="block truncate font-semibold text-slate-900 after:absolute after:inset-0 hover:text-brand-900">{{ $attraction->getTranslation('name', 'en', false) }}</a>
                            <p class="mt-0.5 flex flex-wrap items-center gap-x-2 gap-y-1 text-sm text-slate-500">
                                @if ($attraction->activities_count)
                                    {{ __(':n aktivite bağlı', ['n' => $attraction->activities_count]) }}
                                @else
                                    <span class="rounded-md bg-sky-50 px-1.5 py-0.5 text-[11px] font-semibold text-sky-700 ring-1 ring-sky-200" title="{{ __('Bu yerin sayfasında bilet/ürün görünmez') }}">{{ __('Aktivite yok') }}</span>
                                @endif
                                @unless ($selectedCity)<span class="text-slate-400">· {{ $attraction->city?->name }}</span>@endunless
                                @unless ($attraction->image_path)<span data-image-gone class="rounded-md bg-rose-50 px-1.5 py-0.5 text-[11px] font-semibold text-rose-700 ring-1 ring-rose-200" title="{{ __('Resim eklenince sitede kendiliğinden görünür') }}">{{ __('Resim eksik · sitede görünmüyor') }}</span>@endunless
                            </p>
                        </div>
                        {{-- ChatGPT ile üret + Yapıştır: düzenleme sayfasına girmeden kaydedilir (resources/js/ai-image.js) --}}
                        <div class="relative z-10 hidden shrink-0 items-center gap-1.5 sm:flex" data-ai-row-slot>
                            <input type="file" accept="image/jpeg,image/png,image/webp" class="hidden" data-ai-quick @if ($attraction->image_path) data-ai-has-image @endif data-ai-size="1600x900"
                                data-ai-title="{{ $attraction->getTranslation('name', 'en', false) }}" data-ai-context="{{ $attraction->city ? 'City: ' . $attraction->city->name : '' }}"
                                data-upload-url="{{ route('quick-cover.store', ['attraction', $attraction->id]) }}"
                                data-auto-url="{{ \App\Support\QuickCover::autoUrl('attraction', $attraction->id) }}" data-status-url="{{ route('chatgpt-image.status', ['attraction', $attraction->id]) }}">
                        </div>
                        <span class="relative z-10"><x-admin.todo-pill type="attraction" :id="$attraction->id" /></span>
                        {{-- Yayında/Kapalı: sayfa yenilenmeden açılıp kapanır (toggle.js); kapalıyken "Sitede aç" pasif --}}
                        <span data-attraction-state class="relative z-10 flex items-center gap-2">
                            <span data-state-label data-on="{{ __('Yayında') }}" data-off="{{ __('Kapalı') }}" @class(['w-14 text-right text-xs font-semibold', 'text-emerald-700' => $attraction->active, 'text-slate-500' => !$attraction->active])>{{ $attraction->active ? __('Yayında') : __('Kapalı') }}</span>
                            <x-admin.toggle :action="route('attractions.toggle', $attraction)" :active="$attraction->active" :label="__('Yayında')" />
                        </span>
                        <span class="relative z-10"><x-admin.view-on-site :url="config('site.url') . '/en/attractions/' . $attraction->slug" :active="$attraction->active" :toggle="route('attractions.toggle', $attraction)" /></span>
                    </li>
                @endforeach
            </ul>
        @endif
    </x-admin.card>

    @push('scripts')
        <script>
            // Anahtar değişince yazıyı güncelle (sayfa yenilenmez)
            document.addEventListener('toggled', (e) => {
                const row = e.target.closest('li');
                const box = e.target.closest('[data-attraction-state]');
                if (!row || !box) return;
                const on = !!e.detail.active, label = box.querySelector('[data-state-label]');
                label.textContent = on ? label.dataset.on : label.dataset.off;
                label.classList.toggle('text-emerald-700', on);
                label.classList.toggle('text-slate-500', !on);
            });
        </script>
    @endpush
@endsection
