{{-- Durum rozeti. Planlanan saati geçmiş ama durumu bildirilmemiş kayıt "yayınlandı" sayılmaz, ayrıca işaretlenir. $post --}}
@php
    $key = $post->needsStatusCheck() ? 'overdue' : $post->status;
    [$label, $tone] = [
        'scheduled' => ['Planlandı', 'bg-sky-50 text-sky-700 ring-sky-200'],
        'overdue' => ['Saati geçti · doğrulanmadı', 'bg-amber-50 text-amber-800 ring-amber-200'],
        'published' => ['Yayınlandı', 'bg-emerald-50 text-emerald-700 ring-emerald-200'],
        'failed' => ['Başarısız', 'bg-rose-50 text-rose-700 ring-rose-200'],
        'cancelled' => ['İptal edildi', 'bg-slate-100 text-slate-600 ring-slate-200'],
    ][$key] ?? [$post->status, 'bg-slate-100 text-slate-600 ring-slate-200'];
@endphp
<span @if ($key === 'overdue') title="{{ __('Planlanan saat geçti ama yayınlandığı bildirilmedi. Metricool\'dan kontrol edilip güncellenmeli.') }}" @endif
    class="inline-flex shrink-0 items-center gap-1.5 rounded-full px-2.5 py-1 text-xs font-semibold ring-1 {{ $tone }}">
    <span class="size-1.5 rounded-full bg-current"></span>{{ __($label) }}
</span>
