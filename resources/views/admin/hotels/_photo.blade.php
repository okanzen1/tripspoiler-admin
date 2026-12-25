{{-- Otelin resim düğmeleri: bilgisayardan seç + üret + yapıştır (resources/js/ai-image.js, hotel-photo.js) --}}
@php $tool = 'grid size-9 shrink-0 cursor-pointer place-items-center rounded-lg ring-1 transition'; @endphp
<span @class(['flex items-center gap-1.5', 'flex-wrap justify-center' => $choice->isCard()]) data-ai-row-slot>
    <button type="button" data-hotel-photo-remove data-image-remove @if (!$choice->image) hidden @endif data-tip="{{ $choice->isCard() ? __('Resmi kaldır') : __('Resmi kaldır, otelin kendi fotoğrafı görünsün') }}" aria-label="{{ __('Resmi kaldır') }}" class="{{ $tool }} text-slate-400 ring-slate-200 hover:bg-red-50 hover:text-red-600"><x-admin.icon name="trash" class="size-[18px]" /></button>
    <label data-tip="{{ __('Bilgisayardan resim seç') }}" class="{{ $tool }} bg-blue-50 text-blue-700 ring-blue-100 hover:bg-blue-100">
        <svg class="size-[18px]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 16V4M7 9l5-5 5 5M4 16v3a1 1 0 0 0 1 1h14a1 1 0 0 0 1-1v-3" /></svg>
        <input type="file" accept="image/jpeg,image/png,image/webp" class="sr-only" aria-label="{{ __('Bilgisayardan resim seç') }}" data-ai-quick @if ($choice->image) data-ai-has-image @endif data-ai-size="1600x900"
            data-ai-title="{{ $choice->aiTitle() }}" data-ai-context="{{ \App\Models\HotelChoice::AI_CONTEXT }}"
            data-upload-url="{{ route('quick-cover.store', ['hotel', $choice->id]) }}"
            data-auto-url="{{ \App\Support\QuickCover::autoUrl('hotel', $choice->id) }}" data-status-url="{{ route('chatgpt-image.status', ['hotel', $choice->id]) }}">
    </label>
</span>
