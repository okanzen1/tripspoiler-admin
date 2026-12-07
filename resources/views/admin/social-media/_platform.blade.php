{{-- Platform rozeti: Instagram / TikTok. $platform, $compact (yalnız ikon) --}}
@php($compact = $compact ?? false)
@if ($platform === 'instagram')
    <span title="Instagram" class="inline-flex shrink-0 items-center gap-1 rounded-full bg-gradient-to-br from-fuchsia-500 via-pink-500 to-amber-400 font-semibold text-white {{ $compact ? 'size-4 justify-center' : 'px-2.5 py-1 text-xs' }}">
        <svg class="{{ $compact ? 'size-2.5' : 'size-3.5' }}" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="3" width="18" height="18" rx="5" /><circle cx="12" cy="12" r="4" /><path d="M17.5 6.5h.01" /></svg>
        {{ $compact ? '' : 'Instagram' }}
    </span>
@elseif ($platform === 'tiktok')
    <span title="TikTok" class="inline-flex shrink-0 items-center gap-1 rounded-full bg-slate-900 font-semibold text-white {{ $compact ? 'size-4 justify-center' : 'px-2.5 py-1 text-xs' }}">
        <svg class="{{ $compact ? 'size-2.5' : 'size-3.5' }}" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M14 3v11.5a3.5 3.5 0 1 1-3.5-3.5" /><path d="M14 3c.4 2.6 2.2 4.4 5 4.6" /></svg>
        {{ $compact ? '' : 'TikTok' }}
    </span>
@else
    <span class="inline-flex rounded-full bg-slate-100 px-2.5 py-1 text-xs font-semibold text-slate-600">{{ $platform }}</span>
@endif
