{{-- İngilizce paylaşım açıklaması + hashtag'ler. Uzunsa ilk satırlar görünür, tıklanınca tamamı. $post, $both (iki platformda aynı) --}}
@php
    $text = $post->captionText();
    $tags = $post->hashtags();
@endphp
<div class="mt-3 rounded-xl bg-slate-50 p-3.5 ring-1 ring-slate-200/70">
    <p class="mb-1.5 flex items-center gap-1.5 text-[11px] font-semibold uppercase tracking-wide text-slate-400">
        {{ __('Paylaşım açıklaması') }}
        @if ($both ?? false)
            <span class="rounded-full bg-white px-1.5 py-px normal-case tracking-normal text-slate-500 ring-1 ring-slate-200">{{ __('iki platformda aynı') }}</span>
        @endif
    </p>
    @if ($text !== '')
        <details class="group">
            <summary class="cursor-pointer list-none [&::-webkit-details-marker]:hidden">
                <p lang="en" class="line-clamp-3 whitespace-pre-line text-sm leading-relaxed text-slate-700 group-open:line-clamp-none">{{ $text }}</p>
                @if (mb_strlen($text) > 180 || substr_count($text, "\n") > 2)
                    <span class="mt-1 inline-block text-xs font-semibold text-brand-700 group-open:hidden">{{ __('Devamını göster') }}</span>
                    <span class="mt-1 hidden text-xs font-semibold text-brand-700 group-open:inline-block">{{ __('Kısalt') }}</span>
                @endif
            </summary>
        </details>
    @endif
    @if ($tags)
        <div class="mt-2 flex flex-wrap gap-1.5">
            @foreach ($tags as $tag)
                <span class="rounded-full bg-white px-2 py-0.5 text-xs font-medium text-brand-700 ring-1 ring-brand-100">#{{ $tag }}</span>
            @endforeach
        </div>
    @endif
</div>
