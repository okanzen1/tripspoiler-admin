{{-- Takvimde bir yazının o günkü kayıtları: küçük görsel, başlık, platformlar, saat; durum rengi soldaki çizgide. $group, $wide --}}
@php
    $title = $group['blog']?->getTranslation('title', 'en', false) ?: __('Silinmiş yazı');
    $first = $group['posts']->first();
    $state = fn ($p) => $p->needsStatusCheck() ? 'overdue' : $p->status;
    // en çok dikkat isteyen durum çizgiyi boyar: başarısız > doğrulanmadı > planlandı > yayınlandı > iptal
    $order = ['failed', 'overdue', 'scheduled', 'published', 'cancelled'];
    $worst = $group['posts']->map($state)->sortBy(fn ($s) => array_search($s, $order))->first();
    $bar = ['failed' => 'border-rose-500', 'overdue' => 'border-amber-500', 'scheduled' => 'border-sky-500', 'published' => 'border-emerald-500', 'cancelled' => 'border-slate-400'][$worst] ?? 'border-slate-300';
    $time = $first->shared_at ?? $first->created_at;
    $statusText = $group['posts']->map(fn ($p) => ucfirst($p->platform) . ': ' . [
        'scheduled' => __('Planlandı'), 'overdue' => __('Saati geçti · doğrulanmadı'), 'published' => __('Yayınlandı'), 'failed' => __('Başarısız'), 'cancelled' => __('İptal edildi'),
    ][$state($p)] ?? $p->status)->implode(' · ');
@endphp
<div class="flex items-center gap-1.5 rounded-lg border-l-[3px] bg-white py-1 pl-1.5 pr-1 shadow-[0_1px_2px_rgba(15,23,42,0.06)] ring-1 ring-slate-200/80 {{ $bar }}" title="{{ $title }} — {{ $statusText }}">
    <div class="{{ ($wide ?? false) ? 'w-10' : 'w-7' }} shrink-0">
        @include('admin.social-media._image', ['url' => $group['images'][0] ?? null, 'alt' => $title, 'small' => true])
    </div>
    <div class="min-w-0 flex-1">
        <p class="truncate text-[11px] font-semibold leading-tight text-slate-800 {{ ($wide ?? false) ? 'text-xs' : '' }}">{{ $title }}</p>
        <div class="mt-0.5 flex items-center gap-1">
            @foreach ($group['posts']->pluck('platform')->unique() as $platform)
                @include('admin.social-media._platform', ['platform' => $platform, 'compact' => true])
            @endforeach
            <span class="text-[10px] tabular-nums text-slate-500">{{ $time->copy()->setTimezone(config('app.timezone'))->format('H:i') }}</span>
            @if (($wide ?? false))
                <span class="truncate text-[10px] text-slate-500">· {{ $statusText }}</span>
            @endif
        </div>
    </div>
</div>
