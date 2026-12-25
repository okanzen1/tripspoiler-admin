@extends('layouts.admin')

@php
    $editing = $blog->exists;
    $steps = ['Temel bilgiler', 'İçerik', 'Kapak görseli', 'Etiketler ve aktiviteler', 'SSS', 'SEO', 'Yayın'];
    $stepFields = [
        ['title', 'slug', 'kind', 'city_scope', 'city_ids', 'city_ids.*', 'excerpt'],
        ['content'],
        ['cover', 'remove_cover'],
        ['tags', 'activity_ids', 'activity_ids.*', 'shop_product_ids', 'shop_product_ids.*'],
        ['faqs', 'faqs.*'],
        ['meta_title', 'meta_description'],
        ['active', 'published_at'],
    ];
    if (!$editing) {
        $steps[] = 'Onay';
    }
    $start = collect($stepFields)->search(fn ($fields) => $errors->hasAny($fields));
    $field = 'block w-full rounded-xl border bg-white px-3.5 py-2.5 text-sm outline-none transition placeholder:text-slate-400 focus:border-brand-900 focus:ring-4 focus:ring-brand-900/10';
    $selectedActivities = array_map('intval', (array) old('activity_ids', $blog->activities->pluck('id')->all()));
    $selectedProducts = array_map('intval', (array) old('shop_product_ids', $blog->exists ? $blog->shopProducts->pluck('id')->all() : []));
    $faqRows = old('faqs', $editing ? $blog->faqs->map(fn ($f) => ['id' => $f->id, 'question' => $f->question, 'answer' => $f->answer])->all() : []);
@endphp

@section('title', $editing ? $blog->title : 'Yeni yazı')

@section('header')
    <x-admin.page-header :title="$editing ? $blog->title : 'Yeni yazı'" :breadcrumb="['Blog' => route('blogs.index')]"
        :description="$editing ? __(':count dk okuma', ['count' => $blog->readingMinutes()]) . ($blog->published_at ? ' · ' . $blog->published_at->locale(app()->getLocale())->translatedFormat('j F Y') : '') : 'Adım adım yeni bir blog yazısı ekle.'">
        <x-slot:icon><path d="M12 20h9" /><path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4Z" /></x-slot:icon>
        @if ($editing)
            <span @class([
                'inline-flex items-center gap-1.5 rounded-full px-3 py-1 text-sm font-semibold',
                'bg-emerald-50 text-emerald-700' => $blog->active,
                'bg-slate-100 text-slate-600' => !$blog->active,
            ])><span @class(['size-2 rounded-full', 'bg-emerald-500' => $blog->active, 'bg-slate-400' => !$blog->active])></span>{{ __($blog->active ? 'Yayında' : 'Taslak') }}</span>
        @endif
    </x-admin.page-header>
@endsection

@section('content')
    @if ($editing && ($retiredTo = \App\Models\Blog::retired()[$blog->id] ?? null) && !$blog->active)
        <div class="mb-5 flex flex-wrap items-center justify-between gap-3 rounded-2xl bg-slate-50 px-5 py-3.5 text-sm text-slate-600 ring-1 ring-slate-200">
            <p>{{ __('Yönlendirildi') }} → <strong class="font-semibold text-slate-800">{{ $retiredTo }}</strong> · {{ __('Bu yazı bilerek yayından kaldırıldı (arşiv); toplu yayına alma ve çeviri atlar.') }}</p>
            <form method="POST" action="{{ route('blogs.unretire', $blog) }}" data-confirm="{{ __('Bu yazı yönlendirilmiş; yayına alırsan yönlendirme kaldırılsın mı?') }}" data-confirm-button="{{ __('Evet, kaldır ve yayına al') }}">
                @csrf @method('PATCH')
                <button type="submit" class="rounded-lg bg-white px-3 py-1.5 text-xs font-semibold text-slate-700 ring-1 ring-slate-200 transition hover:bg-slate-100">{{ __('Yayına al') }}</button>
            </form>
        </div>
    @endif
    @if ($editing)
        <x-admin.translation-bar type="blog" :model="$blog" />

        {{-- Pinterest: son gönderim ve elle gönder / tekrar gönder (Yönetim › Pinterest, sadece admin) --}}
        @can('admin')
            @php
                $lastPin = $blog->pinterestPins()->sent()->first();
                $failedPin = $lastPin ? null : $blog->pinterestPins()->failed()->first();
                // birden çok pin: kaç kez gitti, sıradaki pin en erken ne zaman (ya da neden gitmez)
                $pinCount = $lastPin ? $blog->pinterestPins()->sent()->count() : 0;
                $pinBlocker = $lastPin ? \App\Services\Pinterest::blocker($blog) : null;
            @endphp
            <div data-live="pinterest-blog-{{ $blog->id }}" class="mb-5 flex flex-wrap items-center justify-between gap-3 rounded-2xl bg-white px-5 py-3.5 text-sm ring-1 ring-slate-200">
                <p class="flex items-center gap-2.5 text-slate-700">
                    <span class="grid size-8 shrink-0 place-items-center rounded-lg bg-[#e60023] text-sm font-black text-white">P</span>
                    @if ($lastPin)
                        <span>{{ __('Pinterest\'e gönderildi: :date', ['date' => $lastPin->created_at->format('d.m.Y H:i')]) }}
                            @if ($pinCount > 1) ({{ __(':count pin', ['count' => $pinCount]) }}) @endif
                            · <a href="{{ $lastPin->url() }}" target="_blank" rel="noopener" class="font-semibold text-brand-900 hover:underline">{{ __('Pini aç') }} ↗</a>
                            <span class="block text-xs text-slate-500">{{ $pinBlocker ?? __('Sıradaki pin hazır: yeni resim ve yeni başlıkla gidecek.') }}</span></span>
                    @elseif ($failedPin)
                        <span class="text-red-600">{{ __('Pinterest\'e gönderilemedi (:date): :error', ['date' => $failedPin->created_at->format('d.m H:i'), 'error' => $failedPin->error]) }}</span>
                    @elseif (!$blog->cover_path)
                        <span class="text-slate-500">{{ __('Pinterest\'e gitmesi için kapak resmi gerekli.') }}</span>
                    @else
                        <span class="text-slate-500">{{ __('Henüz Pinterest\'e gönderilmedi.') }}</span>
                    @endif
                </p>
                @if ($blog->cover_path && (!$lastPin || $pinBlocker === null))
                    <form method="POST" action="{{ route('pinterest.send', $blog) }}">
                        @csrf
                        <button type="submit" class="inline-flex items-center gap-2 rounded-xl px-3.5 py-2 text-sm font-semibold text-[#e60023] ring-1 ring-[#e60023]/30 transition hover:bg-red-50">
                            {{ __('Pinterest\'e gönder') }}
                        </button>
                    </form>
                @endif
            </div>
        @endcan
    @endif

    <x-admin.wizard :action="$editing ? route('blogs.update', $blog) : route('blogs.store')" :method="$editing ? 'PUT' : null"
        :steps="$steps" :start="$start === false ? 0 : $start" :free="$editing"
        :submit-label="$editing ? 'Kaydet' : 'Yazıyı oluştur'" :cancel-url="route('blogs.index')">

        {{-- 1. Temel bilgiler --}}
        <section data-step class="space-y-5">
            <x-admin.step-heading :title="__('Temel bilgiler')" :description="__('Başlık ve özet sitede İngilizce görünür.')" />
            <x-admin.input name="title" :label="__('Başlık')" :value="$blog->title" required maxlength="255" placeholder="{{ __('Hagia Sophia: History, Visiting Tips and How to Skip the Lines') }}" autocomplete="off" />
            <x-admin.input name="slug" :label="__('URL adı')" :value="$blog->slug" data-slug-from="title" prefix="/blog/" autocomplete="off"
                :hint="$editing ? 'Değiştirirsen eski link çalışmaz; yayındaki yazıda dikkatli ol.' : 'Boş bırakırsan başlıktan otomatik üretilir.'" />
            {{-- Tür: sitede iki ayrı akış — Destination Guides (şehre göre) ve Travel News (şehirden bağımsız) --}}
            @php
                $kind = old('kind', $blog->kind ?? 'guide');
            @endphp
            <fieldset>
                <legend class="block text-sm font-medium text-slate-700">{{ __('Tür') }}</legend>
                <div class="mt-1.5 grid gap-3 sm:grid-cols-2">
                    @foreach ([
                        'guide' => [__('Rehber'), __('Şehir, müze, aktivite ve gezi rehberi. Sitede "Destination Guides"ta, seçilen şehrin listesinde görünür.')],
                        'news' => [__('Haber'), __('Güncel seyahat haberi (vize, ulaşım, etkinlik, turizm). Sitede "Travel News"te görünür, şehir listelerine karışmaz.')],
                    ] as $value => [$label, $hint])
                        <label class="flex cursor-pointer items-start gap-3 rounded-xl border border-slate-200 bg-white p-4 transition hover:border-slate-300 has-[:checked]:border-brand-900 has-[:checked]:bg-brand-50/60 has-[:checked]:ring-2 has-[:checked]:ring-brand-900/15">
                            <input type="radio" name="kind" value="{{ $value }}" data-label="{{ $label }}" class="mt-0.5 size-4 accent-brand-900" @checked($kind === $value) />
                            <span>
                                <span class="block text-sm font-semibold text-slate-900">{{ $label }}</span>
                                <span class="mt-0.5 block text-xs text-slate-500">{{ $hint }}</span>
                            </span>
                        </label>
                    @endforeach
                </div>
                @error('kind') <p class="mt-1.5 text-xs font-medium text-red-600">{{ $message }}</p> @enderror
            </fieldset>

            {{-- Şehirler: genel (her şehirde) ya da seçilen şehirler (birden fazla) — blog_city --}}
            @php
                $cityScope = old('city_scope', $blog->exists && $blog->cities->isEmpty() ? 'general' : 'cities');
                $selectedCities = array_map('intval', (array) old('city_ids', $blog->exists ? $blog->cities->pluck('id')->all() : []));
            @endphp
            <fieldset class="group">
                <legend class="block text-sm font-medium text-slate-700">{{ __('Nerede görünsün?') }}</legend>
                <div class="mt-1.5 grid gap-3 sm:grid-cols-2">
                    <label class="flex cursor-pointer items-start gap-3 rounded-xl border border-slate-200 bg-white p-4 transition hover:border-slate-300 has-[:checked]:border-brand-900 has-[:checked]:bg-brand-50/60 has-[:checked]:ring-2 has-[:checked]:ring-brand-900/15">
                        <input type="radio" id="city-scope-general" name="city_scope" value="general" data-label="{{ __('Genel (tüm şehirler)') }}" class="mt-0.5 size-4 accent-brand-900" @checked($cityScope === 'general') />
                        <span>
                            <span class="block text-sm font-semibold text-slate-900">{{ __('Genel') }}</span>
                            <span class="mt-0.5 block text-xs text-slate-500">{{ __('Hiçbir şehre bağlı değil (haberler ve her yer için geçerli rehberler).') }}</span>
                        </span>
                    </label>
                    <label class="flex cursor-pointer items-start gap-3 rounded-xl border border-slate-200 bg-white p-4 transition hover:border-slate-300 has-[:checked]:border-brand-900 has-[:checked]:bg-brand-50/60 has-[:checked]:ring-2 has-[:checked]:ring-brand-900/15">
                        <input type="radio" id="city-scope-cities" name="city_scope" value="cities" data-label="{{ __('Seçtiğim şehirler') }}" class="mt-0.5 size-4 accent-brand-900" @checked($cityScope === 'cities') />
                        <span>
                            <span class="block text-sm font-semibold text-slate-900">{{ __('Seçtiğim şehirler') }}</span>
                            <span class="mt-0.5 block text-xs text-slate-500">{{ __('Yalnızca işaretlediğin şehirlerde görünür (birden fazla seçebilirsin).') }}</span>
                        </span>
                    </label>
                </div>

                {{-- şehir seçici: yalnızca "Seçtiğim şehirler" işaretliyken. Seçilenler üstte etiket, altta aramalı liste --}}
                <div data-city-picker class="mt-3 hidden group-has-[#city-scope-cities:checked]:block">
                    <div data-city-chips class="mb-2 flex flex-wrap gap-2"></div>
                    <div class="relative">
                        <x-admin.icon name="search" class="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-slate-400" />
                        <input type="search" data-city-search placeholder="{{ __('Şehir ara ve seç…') }}" autocomplete="off"
                            class="block w-full rounded-xl border border-slate-200 bg-white py-2.5 pl-9 pr-3 text-sm outline-none focus:border-brand-900 focus:ring-2 focus:ring-brand-900/15" />
                    </div>
                    <ul data-city-list hidden class="mt-1.5 max-h-64 divide-y divide-slate-100 overflow-y-auto rounded-xl border border-slate-200 bg-white shadow-lg">
                        @foreach ($cities as $city)
                            <li data-search="{{ mb_strtolower($city->name . ' ' . ($city->country->name ?? '')) }}">
                                <label class="flex cursor-pointer items-center gap-3 px-4 py-2.5 text-sm text-slate-700 transition hover:bg-slate-50">
                                    <input type="checkbox" name="city_ids[]" value="{{ $city->id }}" data-label="{{ $city->country->flag }} {{ $city->name }}" class="sr-only"
                                        @checked(in_array($city->id, $selectedCities, true)) />
                                    <span>{{ $city->country->flag }}</span>
                                    <span class="font-medium">{{ $city->name }}</span>
                                </label>
                            </li>
                        @endforeach
                        <li data-city-empty hidden class="px-4 py-3 text-sm text-slate-400">{{ __('Şehir bulunamadı.') }}</li>
                    </ul>
                </div>
                <script>
                    (() => {
                        const picker = document.querySelector('[data-city-picker]');
                        const chips = picker.querySelector('[data-city-chips]');
                        const search = picker.querySelector('[data-city-search]');
                        const list = picker.querySelector('[data-city-list]');
                        const empty = picker.querySelector('[data-city-empty]');
                        const boxes = [...list.querySelectorAll('input[type=checkbox]')];

                        // seçilenler üstte etiket (× ile kaldırılır), listede seçilenler gizli; aramaya göre süzülür
                        const render = () => {
                            chips.replaceChildren(...boxes.filter((b) => b.checked).map((b) => {
                                const chip = document.createElement('button');
                                chip.type = 'button';
                                chip.className = 'inline-flex items-center gap-1.5 rounded-full bg-brand-900 py-1.5 pl-3.5 pr-2.5 text-sm font-medium text-white transition hover:bg-brand-800';
                                chip.textContent = b.dataset.label;
                                const x = document.createElement('span');
                                x.className = 'text-white/70';
                                x.textContent = '×';
                                chip.append(x);
                                chip.addEventListener('click', () => { b.checked = false; render(); });
                                return chip;
                            }));
                            const q = search.value.trim().toLocaleLowerCase('tr');
                            let shown = 0;
                            boxes.forEach((b) => {
                                const li = b.closest('li');
                                li.hidden = b.checked || !li.dataset.search.includes(q);
                                if (!li.hidden) shown++;
                            });
                            empty.hidden = shown > 0;
                        };

                        search.addEventListener('focus', () => { list.hidden = false; });
                        search.addEventListener('input', () => { list.hidden = false; render(); });
                        search.addEventListener('keydown', (e) => {
                            if (e.key === 'Escape') { list.hidden = true; }
                            // Enter: listedeki ilk şehri seçer (form gönderilmez)
                            if (e.key === 'Enter') {
                                e.preventDefault();
                                const first = boxes.find((b) => !b.closest('li').hidden);
                                if (first) { first.checked = true; search.value = ''; render(); }
                            }
                        });
                        boxes.forEach((b) => b.addEventListener('change', () => { search.value = ''; render(); search.focus(); }));
                        document.addEventListener('click', (e) => { if (!picker.contains(e.target)) list.hidden = true; });
                        render();
                    })();
                </script>
                @error('city_ids') <p class="mt-1.5 text-xs font-medium text-red-600">{{ $message }}</p> @enderror
                @error('city_ids.*') <p class="mt-1.5 text-xs font-medium text-red-600">{{ $message }}</p> @enderror
            </fieldset>
            <div>
                <div class="flex items-center justify-between"><label for="excerpt" class="text-sm font-medium text-slate-700">{{ __('Özet') }}</label><span class="text-xs text-slate-400" data-counter-for="excerpt" data-limit="200"></span></div>
                <textarea id="excerpt" name="excerpt" rows="3" maxlength="500" placeholder="{{ __('Blog listesinde başlığın altında görünen 1-2 cümle.') }}"
                    @class([$field, 'mt-1.5 resize-y', 'border-slate-200' => !$errors->has('excerpt'), 'border-red-300' => $errors->has('excerpt')])>{{ old('excerpt', $blog->excerpt) }}</textarea>
                @error('excerpt') <p class="mt-1.5 text-xs font-medium text-red-600">{{ $message }}</p> @enderror
            </div>
        </section>

        {{-- 2. İçerik --}}
        <section data-step hidden class="space-y-5">
            <x-admin.step-heading :title="__('İçerik')" :description="__('Yazının metni (İngilizce). Başlıklar, kalın yazı, liste, link ve görsel kullanabilirsin.')" />
            <div class="overflow-hidden rounded-xl border border-slate-200 bg-white" data-rich-editor="content" data-upload-url="{{ route('editor-images.store') }}" data-media-url="{{ \App\Services\ImageUploader::baseUrl() }}" data-placeholder="{{ __('Yazını buraya yaz…') }}">
                <div></div>
            </div>
            <input type="hidden" name="content" value="{{ old('content', $blog->content) }}" />
            @error('content') <p class="text-xs font-medium text-red-600">{{ $message }}</p> @enderror
        </section>

        {{-- 3. Kapak görseli --}}
        <section data-step hidden class="space-y-5">
            <x-admin.step-heading :title="__('Kapak görseli')" :description="__('Blog listesinde ve yazının en üstünde görünür. Yatay (ör. 1600x900) bir görsel en iyisi.')" />
            <x-admin.image-upload name="cover" shape="wide" :label="__('Kapak')" :current="($orig = \App\Services\ImageUploader::originalOf($blog->cover_path)) ? \App\Services\ImageUploader::url($orig) : $blog->coverUrl()" :focus="$blog->cover_crop['x'] ?? $blog->cover_focus ?? 50" :crop="$blog->cover_crop" band :contain="(bool) $blog->cover_contain" placeholder="{{ __('Görsel yok') }}" :hint="__('JPG, PNG ya da WebP · en fazla 5 MB · 1600 px\'e küçültülür')" />

            {{-- Ek resimler: sitede yazının üstünde kapakla birlikte slider (kapak ilk resim) --}}
            <div class="rounded-2xl bg-white p-5 ring-1 ring-slate-200" data-blog-gallery>
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <p class="text-sm font-semibold text-slate-800">{{ __('Ek resimler (slider)') }}</p>
                        <p class="mt-0.5 text-xs text-slate-500">{{ __('Eklersen blogun üstünde kapakla birlikte kayan resimler olur. Kapak her zaman ilk resimdir. Birden fazla seçebilirsin.') }}</p>
                    </div>
                    <label class="inline-flex cursor-pointer items-center gap-1.5 rounded-xl bg-brand-900 px-3.5 py-2 text-sm font-semibold text-white shadow-sm transition hover:bg-brand-800">
                        <x-admin.icon name="plus" class="size-4" /> {{ __('Resim ekle') }}
                        <input type="file" name="gallery[]" multiple accept="image/jpeg,image/png,image/webp" class="sr-only" data-gallery-input />
                    </label>
                </div>
                <div class="mt-4 grid grid-cols-3 gap-3 sm:grid-cols-4 lg:grid-cols-6" data-gallery-grid>
                    @foreach ($blog->images as $image)
                        <label class="group relative block aspect-square cursor-pointer overflow-hidden rounded-xl bg-slate-100 ring-1 ring-slate-200 has-checked:ring-2 has-checked:ring-red-500">
                            <img src="{{ $image->url('sm') }}" alt="" class="size-full object-cover transition group-has-checked:opacity-30" loading="lazy" />
                            <input type="checkbox" name="remove_gallery[]" value="{{ $image->id }}" class="peer sr-only" />
                            <span class="absolute right-1.5 top-1.5 grid size-7 place-items-center rounded-lg bg-white/95 text-red-600 shadow ring-1 ring-black/5 peer-checked:bg-red-600 peer-checked:text-white" title="{{ __('Kaldır') }}"><x-admin.icon name="trash" class="size-4" /></span>
                            <span class="absolute inset-x-0 bottom-0 hidden bg-red-600 py-1 text-center text-[11px] font-semibold text-white peer-checked:block">{{ __('Kaydedince silinecek') }}</span>
                        </label>
                    @endforeach
                </div>
                <p @class(['mt-1 text-xs text-slate-400', 'hidden' => $blog->images->isNotEmpty()]) data-gallery-empty>{{ __('Henüz ek resim yok.') }}</p>
                @foreach (['gallery', 'gallery.*'] as $key)
                    @error($key) <p class="mt-2 text-xs font-medium text-red-600">{{ $message }}</p> @enderror
                @endforeach
            </div>
            @push('scripts')
                <script>
                    // Ek resimler: seçilenler kaydetmeden önce küçük resim olarak görünür (yeni eklenenler "Yeni" etiketli)
                    document.querySelectorAll('[data-blog-gallery]').forEach((box) => {
                        const input = box.querySelector('[data-gallery-input]');
                        const grid = box.querySelector('[data-gallery-grid]');
                        input.addEventListener('change', () => {
                            grid.querySelectorAll('[data-new]').forEach((el) => el.remove());
                            [...input.files].forEach((file) => {
                                const tile = document.createElement('div');
                                tile.dataset.new = '';
                                tile.className = 'relative aspect-square overflow-hidden rounded-xl bg-slate-100 ring-2 ring-emerald-500';
                                tile.innerHTML = `<img src="${URL.createObjectURL(file)}" alt="" class="size-full object-cover"><span class="absolute inset-x-0 bottom-0 bg-emerald-600 py-1 text-center text-[11px] font-semibold text-white">{{ __('Yeni') }}</span>`;
                                grid.append(tile);
                            });
                            box.querySelector('[data-gallery-empty]').classList.toggle('hidden', grid.children.length > 0);
                        });
                    });
                </script>
            @endpush
        </section>

        {{-- 4. Etiketler ve aktiviteler --}}
        <section data-step hidden class="space-y-5">
            <x-admin.step-heading :title="__('Etiketler ve aktiviteler')" :description="__('Etiketler yazıyı gruplar; seçtiğin aktiviteler yazının altında \'ilgili turlar\', mağaza ürünleri de ürün kartı olarak çıkar.')" />
            <x-admin.input name="tags" :label="__('Etiketler')" :value="implode(', ', (array) $blog->tags)" placeholder="{{ __('Istanbul, History, Museums') }}" autocomplete="off"
                :hint="__('Virgülle ayır.')" />

            <div class="overflow-hidden rounded-2xl bg-white ring-1 ring-slate-200" data-activity-picker>
                <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 bg-gradient-to-r from-brand-50/70 to-white px-5 py-4">
                    <span class="flex items-center gap-3">
                        <span class="grid size-10 place-items-center rounded-xl bg-white text-brand-900 shadow-sm ring-1 ring-brand-100">
                            <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 7h16v4a2 2 0 0 0 0 4v4H4v-4a2 2 0 0 0 0-4Z" /><path d="M14 7v12" stroke-dasharray="2 2" /></svg>
                        </span>
                        <span>
                            <span class="block text-sm font-semibold text-slate-900">{{ __('İlgili aktiviteler') }}</span>
                            <span class="block text-xs text-slate-500"><span data-picked-count class="font-bold text-brand-900">{{ count($selectedActivities) }}</span> {{ __('seçili') }} · {{ __('yazının altında "ilgili turlar" olarak çıkar') }}</span>
                        </span>
                    </span>
                    <div class="relative w-full sm:w-80">
                        <x-admin.icon name="search" class="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-slate-400" />
                        <input type="search" data-picker-search placeholder="{{ __('Ad, ID, partner ya da ürün ID ile ara…') }}" autocomplete="off"
                            class="block w-full rounded-xl border border-slate-200 bg-white py-2 pl-9 pr-3 text-sm outline-none focus:border-brand-900 focus:ring-2 focus:ring-brand-900/15" />
                    </div>
                </div>
                <ul class="max-h-[28rem] divide-y divide-slate-100 overflow-y-auto">
                    @forelse ($activities as $activity)
                        <li data-search="{{ mb_strtolower($activity->name . ' ' . $activity->city->name . ' #' . $activity->id . ' ' . $activity->id . ' ' . ($activity->partner?->name ?? '') . ' ' . ($activity->partner_product_id ?? '')) }}">
                            <label class="flex cursor-pointer items-center gap-4 px-5 py-3 transition hover:bg-slate-50 has-[:checked]:bg-brand-50/70">
                                <input type="checkbox" name="activity_ids[]" value="{{ $activity->id }}" data-label="{{ $activity->name }}" class="size-[18px] shrink-0 rounded accent-brand-900"
                                    @checked(in_array($activity->id, $selectedActivities, true)) />
                                @if ($thumb = $activity->cover?->url('sm'))
                                    <img src="{{ $thumb }}" alt="" loading="lazy" class="h-11 w-16 shrink-0 rounded-lg object-cover ring-1 ring-slate-200">
                                @else
                                    <span class="h-11 w-16 shrink-0 rounded-lg bg-slate-100 ring-1 ring-slate-200"></span>
                                @endif
                                <span class="min-w-0 flex-1">
                                    <span class="block truncate text-sm font-semibold text-slate-900">{{ $activity->name }}</span>
                                    <span class="mt-1 flex flex-wrap items-center gap-1.5 text-[11px]">
                                        <span class="rounded-md bg-slate-100 px-1.5 py-0.5 font-bold tabular-nums text-slate-600" title="{{ __('Bizdeki ID') }}">#{{ $activity->id }}</span>
                                        @if ($activity->partner)
                                            <span class="inline-flex items-center gap-1 rounded-md bg-white py-0.5 pl-0.5 pr-1.5 font-semibold text-slate-700 ring-1 ring-slate-200">
                                                <x-admin.partner-logo :partner="$activity->partner" class="size-4" /> {{ $activity->partner->name }}
                                            </span>
                                        @else
                                            <span class="rounded-md bg-amber-50 px-1.5 py-0.5 font-semibold text-amber-700">{{ __('Partner yok') }}</span>
                                        @endif
                                        @if ($activity->partner_product_id)
                                            <span class="rounded-md bg-violet-50 px-1.5 py-0.5 font-semibold tabular-nums text-violet-700" title="{{ __('Partnerdeki ürün ID') }}">{{ __('Ürün ID') }}: {{ $activity->partner_product_id }}</span>
                                        @endif
                                        @unless ($activity->active)
                                            <span class="rounded-md bg-slate-100 px-1.5 py-0.5 font-semibold text-slate-500">{{ __('Pasif') }}</span>
                                        @endunless
                                    </span>
                                </span>
                                <span class="hidden shrink-0 items-center gap-1 text-xs text-slate-500 sm:inline-flex">{{ $activity->city->country?->flag }} {{ $activity->city->name }}</span>
                            </label>
                        </li>
                    @empty
                        <li class="px-4 py-6 text-sm text-slate-500">{{ __('Henüz aktivite yok.') }}</li>
                    @endforelse
                </ul>
            </div>

            {{-- Mağaza ürünleri: aktiviteler gibi bağlanır; sitede yazının altında ürün kartları --}}
            <div class="overflow-hidden rounded-2xl bg-white ring-1 ring-slate-200" data-activity-picker>
                <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 bg-gradient-to-r from-fuchsia-50/70 to-white px-5 py-4">
                    <span class="flex items-center gap-3">
                        <span class="grid size-10 place-items-center rounded-xl bg-white text-fuchsia-700 shadow-sm ring-1 ring-fuchsia-100">
                            <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 7h12l1 13H5z" /><path d="M9 7a3 3 0 0 1 6 0" /></svg>
                        </span>
                        <span>
                            <span class="block text-sm font-semibold text-slate-900">{{ __('İlgili mağaza ürünleri') }}</span>
                            <span class="block text-xs text-slate-500"><span data-picked-count class="font-bold text-fuchsia-700">{{ count($selectedProducts) }}</span> {{ __('seçili') }} · {{ __('yazının altında ürün kartı olarak çıkar') }}</span>
                        </span>
                    </span>
                    <div class="relative w-full sm:w-80">
                        <x-admin.icon name="search" class="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-slate-400" />
                        <input type="search" data-picker-search placeholder="{{ __('Ürün adı, mağaza ya da ID ile ara…') }}" autocomplete="off"
                            class="block w-full rounded-xl border border-slate-200 bg-white py-2 pl-9 pr-3 text-sm outline-none focus:border-brand-900 focus:ring-2 focus:ring-brand-900/15" />
                    </div>
                </div>
                <ul class="max-h-[22rem] divide-y divide-slate-100 overflow-y-auto">
                    @forelse ($shopProducts as $product)
                        <li data-search="{{ mb_strtolower($product->name . ' ' . ($product->seller?->name ?? '') . ' #' . $product->id . ' ' . $product->id) }}">
                            <label class="flex cursor-pointer items-center gap-4 px-5 py-3 transition hover:bg-slate-50 has-[:checked]:bg-fuchsia-50/70">
                                <input type="checkbox" name="shop_product_ids[]" value="{{ $product->id }}" data-label="{{ $product->name }}" class="size-[18px] shrink-0 rounded accent-fuchsia-600"
                                    @checked(in_array($product->id, $selectedProducts, true)) />
                                @if ($thumb = $product->cover?->url('sm'))
                                    <img src="{{ $thumb }}" alt="" loading="lazy" class="size-11 shrink-0 rounded-lg object-cover ring-1 ring-slate-200">
                                @else
                                    <span class="size-11 shrink-0 rounded-lg bg-slate-100 ring-1 ring-slate-200"></span>
                                @endif
                                <span class="min-w-0 flex-1">
                                    <span class="block truncate text-sm font-semibold text-slate-900">{{ $product->name }}</span>
                                    <span class="mt-1 flex flex-wrap items-center gap-1.5 text-[11px]">
                                        <span class="rounded-md bg-slate-100 px-1.5 py-0.5 font-bold tabular-nums text-slate-600">#{{ $product->id }}</span>
                                        @if ($product->seller)
                                            <span class="rounded-md bg-fuchsia-50 px-1.5 py-0.5 font-semibold text-fuchsia-700">{{ $product->seller->name }}</span>
                                        @endif
                                        @unless ($product->active)
                                            <span class="rounded-md bg-slate-100 px-1.5 py-0.5 font-semibold text-slate-500">{{ __('Pasif') }}</span>
                                        @endunless
                                    </span>
                                </span>
                            </label>
                        </li>
                    @empty
                        <li class="px-4 py-6 text-sm text-slate-500">{{ __('Mağazada henüz ürün yok.') }}</li>
                    @endforelse
                </ul>
            </div>
        </section>

        {{-- 5. SSS --}}
        @include('admin.partials.faq-step', [
            'rows' => $faqRows,
            'description' => 'Yazının sonunda görünecek soru-cevaplar (İngilizce). Google bu soruları arama sonuçlarında da gösterebilir. İsteğe bağlı.',
        ])

        {{-- 6. SEO --}}
        <section data-step hidden class="space-y-5">
            <x-admin.step-heading :title="__('SEO')" :description="__('Google\'da nasıl görüneceği. Boş bırakırsan başlık ve özet kullanılır.')" />
            @include('admin.partials.seo-fields', [
                'metaTitle' => $blog->meta_title,
                'metaDescription' => $blog->meta_description,
                'base' => 'blog',
                'fallbackTitle' => 'Yazı başlığı',
                'titlePlaceholder' => 'Hagia Sophia Guide: History & Tips | TripSpoiler',
            ])
        </section>

        {{-- 7. Yayın --}}
        <section data-step hidden class="space-y-5">
            <x-admin.step-heading :title="__('Yayın')" :description="__('Yazı sitede görünsün mü?')" />
            <x-admin.status-picker :active="$blog->active" />
            <div class="max-w-xs">
                <x-admin.input name="published_at" :label="__('Yayın tarihi')" type="date" :value="$blog->published_at?->format('Y-m-d')"
                    :hint="__('Yazıda ve listede görünen tarih. Boşsa yayına alındığı gün.')" />
            </div>
        </section>

        {{-- 8. Onay (sadece eklerken) --}}
        @unless ($editing)
            <section data-step hidden class="space-y-5">
                <x-admin.step-heading :title="__('Onay')" :description="__('Bilgileri kontrol et, doğruysa yazıyı oluştur.')" />
                <dl class="divide-y divide-slate-100 overflow-hidden rounded-2xl bg-white ring-1 ring-slate-200">
                    @foreach (['Başlık' => 'title', 'URL adı' => 'slug', 'Tür' => 'kind', 'Şehir' => 'city_scope', 'Etiketler' => 'tags', 'Kapak' => 'cover', 'Durum' => 'active', 'Yayın tarihi' => 'published_at'] as $label => $name)
                        <div class="grid grid-cols-3 gap-4 px-5 py-3.5 text-sm">
                            <dt class="text-slate-500">{{ __($label) }}</dt>
                            <dd class="col-span-2 break-all font-medium text-slate-900" data-summary-for="{{ $name }}">—</dd>
                        </div>
                    @endforeach
                    <div class="grid grid-cols-3 gap-4 px-5 py-3.5 text-sm">
                        <dt class="text-slate-500">{{ __('İlgili aktiviteler') }}</dt>
                        <dd class="col-span-2 font-medium text-slate-900"><span data-picked-count>{{ count($selectedActivities) }}</span> {{ __('seçili') }}</dd>
                    </div>
                </dl>
            </section>
        @endunless
    </x-admin.wizard>
@endsection
