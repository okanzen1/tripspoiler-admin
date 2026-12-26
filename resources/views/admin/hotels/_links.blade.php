{{-- Şehrin firma bağlantısı ve sitedeki sayfası (otel listesi varsa başlıkta, yoksa sayfanın ortasında) --}}
@foreach ($firms as $firm)
    <a href="{{ \App\Support\HotelFirms::link($firm, $city) }}" target="_blank" rel="noopener noreferrer"
        class="inline-flex items-center gap-2 rounded-xl px-4 py-2.5 text-sm font-semibold text-slate-700 ring-1 ring-slate-200 transition hover:bg-slate-50">{{ __('Bağlantıyı dene') }}: {{ $firm['name'] }} ↗</a>
@endforeach
@if ($active)
    <a href="{{ \App\Support\HotelFirms::siteUrl($city) }}" target="_blank" rel="noopener"
        class="inline-flex items-center gap-2 rounded-xl px-4 py-2.5 text-sm font-semibold text-slate-700 ring-1 ring-slate-200 transition hover:bg-slate-50">{{ __('Sayfayı aç') }} ↗</a>
@endif
