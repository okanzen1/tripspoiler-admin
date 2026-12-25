{{-- Oteller listesinde şehre tıklanınca altında açılan bölüm --}}
<div class="border-l-4 border-indigo-500 bg-slate-50 p-4 sm:p-5">
    @if ($cards)
        <table class="w-full overflow-hidden rounded-2xl bg-white text-left text-sm ring-1 ring-slate-200">
            <tbody class="divide-y divide-slate-100">
                @include('admin.hotels._cards')
            </tbody>
        </table>
    @endif
    <a href="{{ route('hotels.show', $city) }}" class="mt-3 inline-block text-sm font-semibold text-brand-900 hover:underline">{{ __(':city otel listesi', ['city' => $city->name]) }} →</a>
</div>
