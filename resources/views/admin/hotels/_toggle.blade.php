{{-- Oteller sitede açık mı (yalnızca admin) --}}
@can('admin')
    <x-admin.card class="flex items-center justify-between gap-5 p-6">
        <div>
            <p class="font-semibold text-slate-900">{{ __('Sitede göster') }}</p>
            <p class="mt-1 text-sm text-slate-500">{{ __("Açınca menüde Aktiviteler'in yanına \"Oteller\" gelir; şehir sayfalarında ve \"nerede kalınır\" yazılarında otel kutusu çıkar. Kapatınca hepsi kalkar.") }}</p>
        </div>
        <x-admin.toggle :action="route('hotels.toggle')" :active="$active" :label="__('Oteller sitede görünsün')" />
    </x-admin.card>
@endcan
