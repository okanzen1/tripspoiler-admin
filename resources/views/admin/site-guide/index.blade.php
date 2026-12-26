@extends('layouts.admin')

@section('title', 'Site kılavuzu')

@section('header')
    <x-admin.page-header :title="__('Site kılavuzu')" :breadcrumb="['Yönetim' => route('management.index')]"
        :description="__('Bilgisayarda sağda çıkan yuvarlak düğmeler, telefonda ve tablette sağ alttaki “Bölümler” düğmesi. Kapatınca ikisi de gizlenir.')">
        <x-slot:icon><circle cx="12" cy="4.5" r="2.5" /><circle cx="12" cy="12" r="2.5" /><circle cx="12" cy="19.5" r="2.5" /><path d="M12 7v2.5M12 14.5V17" /></x-slot:icon>
        <div class="inline-flex items-center gap-2.5 rounded-full bg-white py-1.5 pl-3.5 pr-1.5 shadow-sm ring-1 ring-slate-200" data-section-toggle data-guide-master>
            <span class="text-sm font-semibold {{ $config['active'] ? 'text-emerald-700' : 'text-slate-500' }}" data-section-state
                data-on="{{ __('Sitede yayında') }}" data-off="{{ __('Sitede gizli') }}">{{ $config['active'] ? __('Sitede yayında') : __('Sitede gizli') }}</span>
            <x-admin.toggle :action="route('site-guide.toggle-all')" :active="$config['active']" :label="__('Site kılavuzu yayında')" />
        </div>
        <a href="{{ route('site-guide.create') }}"
            class="inline-flex items-center gap-2 rounded-xl bg-brand-900 px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-brand-800">
            <x-admin.icon name="plus" /> {{ __('Yeni düğme') }}
        </a>
    </x-admin.page-header>
@endsection

@section('content')
    <div @class(['mb-5 rounded-2xl bg-amber-50 px-5 py-4 text-sm text-amber-900 ring-1 ring-amber-200', 'hidden' => $config['active']]) data-guide-closed>
        <strong class="font-semibold">{{ __('Site kılavuzu kapalı: düğmelerin hiçbiri sitede görünmüyor.') }}</strong>
        {{ __('Kampanyalar, iletişim ve dil seçimi yine sayfanın en üstündeki menüde ve en altında duruyor.') }}
    </div>

    <p class="mb-4 inline-flex items-center gap-1.5 text-xs text-slate-500">
        {{ __('Soldaki tutamaçtan sürükle: sitede de yukarıdan aşağıya bu sırayla dizilir. Hazır düğmeler silinmez, pasife alınır.') }}
        <span class="hidden font-semibold text-emerald-700" data-order-saved="side_dock">✓ {{ __('Sıra kaydedildi') }}</span>
    </p>

    <x-admin.card class="overflow-hidden">
        <ul @class(['divide-y divide-slate-100 transition', 'opacity-50' => !$config['active']]) data-sortable-grid data-sortable-list data-guide-list
            data-order-key="side_dock" data-order-url="{{ route('site-guide.order') }}">
            @foreach ($config['order'] as $key)
                @php
                    $custom = $config['custom'][$key] ?? null;
                    [$name, $hint, $icon, $color] = $custom
                        ? [$texts->get('dock_' . $key)?->getTranslation('title', 'en', false) ?: $key, $custom['link'] ?? '', $custom['icon'] ?? 'star', $custom['color'] ?? 'indigo']
                        : [__(\App\Support\SiteGuide::BUILT_IN[$key][0]), __(\App\Support\SiteGuide::BUILT_IN[$key][1]), \App\Support\SiteGuide::BUILT_IN[$key][2], \App\Support\SiteGuide::BUILT_IN[$key][3]];
                    $on = !in_array($key, $config['off'], true);
                @endphp
                <li class="flex items-center gap-3 bg-surface px-3 py-3.5 transition hover:bg-white sm:gap-4 sm:px-4" data-card="{{ $key }}">
                    <span data-drag-handle draggable="true" title="{{ __('Sürükleyerek sırala') }}" aria-label="{{ __('Sürükleyerek sırala') }}"
                        class="grid h-9 w-6 shrink-0 cursor-grab place-items-center rounded-lg text-slate-300 transition hover:bg-slate-100 hover:text-slate-600 active:cursor-grabbing">
                        <svg class="size-4" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><circle cx="9" cy="6" r="1.5"/><circle cx="15" cy="6" r="1.5"/><circle cx="9" cy="12" r="1.5"/><circle cx="15" cy="12" r="1.5"/><circle cx="9" cy="18" r="1.5"/><circle cx="15" cy="18" r="1.5"/></svg>
                    </span>
                    <div @class(['flex min-w-0 flex-1 items-center gap-3.5 transition', 'opacity-50 grayscale' => !$on]) data-guide-body>
                        <span class="grid size-11 shrink-0 place-items-center rounded-full bg-white shadow-sm ring-1 ring-slate-200 {{ \App\Support\SiteGuide::COLORS[$color][1] ?? 'text-slate-700' }}">{!! \App\Support\FeatureIcons::svg($icon, 'size-5') !!}</span>
                        <span class="min-w-0 flex-1">
                            <span class="block truncate font-semibold text-slate-900">{{ $name }}</span>
                            <span class="mt-0.5 block truncate text-sm text-slate-500">{{ $hint }}</span>
                        </span>
                    </div>
                    <x-admin.toggle :action="route('site-guide.toggle', $key)" :active="$on" :label="__('Yayında')" />
                    <div class="flex w-20 shrink-0 items-center justify-end gap-1">
                        @if ($custom)
                            <a href="{{ route('site-guide.edit', $key) }}" title="{{ __('Düzenle') }}" class="grid size-9 place-items-center rounded-lg text-slate-400 transition hover:bg-slate-100 hover:text-brand-900"><x-admin.icon name="pencil" class="size-[18px]" /></a>
                            <form action="{{ route('site-guide.destroy', $key) }}" method="POST" data-confirm="{{ __('Bu düğme silinsin mi?') }}">
                                @csrf
                                @method('DELETE')
                                <button type="submit" title="{{ __('Sil') }}" class="grid size-9 place-items-center rounded-lg text-slate-400 transition hover:bg-red-50 hover:text-red-600"><x-admin.icon name="trash" class="size-[18px]" /></button>
                            </form>
                        @endif
                    </div>
                </li>
            @endforeach
        </ul>
    </x-admin.card>
@endsection

@push('scripts')
    <script>
        // Anahtar değişince satır / liste yenilemeden soluklaşır
        document.addEventListener('toggled', (e) => {
            const on = e.detail.active;
            if (e.target.closest('[data-guide-master]')) {
                document.querySelector('[data-guide-closed]').classList.toggle('hidden', on);
                document.querySelector('[data-guide-list]').classList.toggle('opacity-50', !on);
                return;
            }
            const body = e.target.closest('[data-card]')?.querySelector('[data-guide-body]');
            body?.classList.toggle('opacity-50', !on);
            body?.classList.toggle('grayscale', !on);
        });
    </script>
@endpush
