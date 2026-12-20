{{-- Elle durum güncelleme (gerekirse; panel normalde kendisi yazar): durum, gerçekleşen zaman, gönderi linki, hata notu. $post --}}
@php
    $field = 'mt-1 block h-9 w-full rounded-lg border border-slate-200 bg-white px-2.5 text-sm outline-none focus:border-brand-900 focus:ring-4 focus:ring-brand-900/10';
    $actual = $post->published_at ?? ($post->status === 'published' ? $post->shared_at : null) ?? $post->shared_at;
@endphp
<details class="group/edit mt-2.5" @if ($errors->any() && (int) old('post_id') === $post->id) open @endif>
    <summary class="inline-flex cursor-pointer list-none items-center gap-1.5 rounded-lg px-2 py-1 text-xs font-semibold text-brand-700 ring-1 ring-slate-200 transition hover:bg-slate-50 [&::-webkit-details-marker]:hidden">
        <svg class="size-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 20h9" /><path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4Z" /></svg>
        {{ __('Durumu değiştir') }}
    </summary>
    <form method="POST" action="{{ route('social-media.update', $post) }}" class="mt-2 grid gap-3 rounded-xl bg-slate-50 p-3 ring-1 ring-slate-200 sm:grid-cols-2">
        @csrf
        @method('PATCH')
        <input type="hidden" name="post_id" value="{{ $post->id }}" />
        @if ($errors->any() && (int) old('post_id') === $post->id)
            <p class="rounded-lg bg-rose-50 px-3 py-2 text-xs font-medium text-rose-700 sm:col-span-2">{{ $errors->first() }}</p>
        @endif
        <label class="block text-xs font-semibold text-slate-500">{{ __('Durum') }}
            <select name="status" class="{{ $field }}">
                @foreach (['scheduled' => 'Planlandı', 'published' => 'Yayınlandı', 'failed' => 'Başarısız', 'cancelled' => 'İptal edildi'] as $value => $label)
                    <option value="{{ $value }}" @selected($post->status === $value)>{{ __($label) }}</option>
                @endforeach
            </select>
        </label>
        <label class="block text-xs font-semibold text-slate-500">{{ __('Gerçekleşen yayın zamanı') }}
            <input type="datetime-local" name="published_at" value="{{ $actual?->copy()->setTimezone(config('app.timezone'))->format('Y-m-d\TH:i') }}" class="{{ $field }}" />
            <span class="mt-0.5 block font-normal text-slate-400">{{ __('Yalnız “Yayınlandı” seçilirse kaydedilir.') }}</span>
        </label>
        <label class="block text-xs font-semibold text-slate-500">{{ __('Gönderi linki (Instagram / TikTok)') }}
            <input type="url" name="post_url" value="{{ $post->post_url }}" placeholder="https://www.instagram.com/p/…" class="{{ $field }}" />
        </label>
        <label class="block text-xs font-semibold text-slate-500">{{ __('Hata notu') }}
            <input type="text" name="error" value="{{ $post->error }}" maxlength="2000" placeholder="{{ __('Yalnız “Başarısız” için') }}" class="{{ $field }}" />
        </label>
        <div class="sm:col-span-2">
            <button type="submit" class="h-9 rounded-lg bg-brand-900 px-4 text-sm font-semibold text-white shadow-sm transition hover:bg-brand-800">{{ __('Kaydet') }}</button>
        </div>
    </form>
</details>
