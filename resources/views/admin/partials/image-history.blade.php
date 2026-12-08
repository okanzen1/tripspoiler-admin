{{--
    Banner'ın önceki resimleri (App\Models\ImageHistory): küçük resim + "Bunu kullan". Düğme sayfanın altındaki
    #image-history-form formunu gönderir (ana formun içinde form açılamaz). $slot, $current, $mobile (dik önizleme)
--}}
@php($previous = \App\Models\ImageHistory::previous($slot, $current))
@if ($previous->isNotEmpty())
    <div class="mt-4 rounded-xl bg-slate-50 p-3 ring-1 ring-slate-200">
        <p class="mb-2 flex items-center gap-1.5 text-xs font-semibold text-slate-600">
            <svg class="size-4 text-slate-400" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 12a9 9 0 1 0 3-6.7L3 8" /><path d="M3 3v5h5M12 7v5l3 2" /></svg>
            {{ __('Önceki resimler (:count)', ['count' => $previous->count()]) }}
            <span class="font-normal text-slate-400">— {{ __('silinmez; tıklayıp geri kullanabilirsin') }}</span>
        </p>
        <div class="flex gap-2 overflow-x-auto pb-1">
            @foreach ($previous as $item)
                <div class="w-28 shrink-0">
                    <div class="{{ ($mobile ?? false) ? 'aspect-[9/16] w-16' : 'aspect-video w-28' }} overflow-hidden rounded-lg bg-slate-200 ring-1 ring-slate-200">
                        <img src="{{ $item->thumbUrl() }}" alt="" loading="lazy" decoding="async" class="size-full object-cover">
                    </div>
                    <p class="mt-1 text-[10px] text-slate-400">{{ $item->updated_at?->format('d.m.Y') }}</p>
                    <button type="submit" form="image-history-form" name="id" value="{{ $item->id }}"
                        class="mt-0.5 w-full rounded-lg bg-white px-2 py-1 text-xs font-semibold text-brand-900 ring-1 ring-slate-200 transition hover:bg-brand-900 hover:text-white">{{ __('Bunu kullan') }}</button>
                </div>
            @endforeach
        </div>
    </div>
@endif
