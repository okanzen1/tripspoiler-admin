{{-- $partner: düzenlenen partner, yeni kayıtta null --}}
<x-admin.image-upload name="logo" accept=".svg,image/svg+xml,image/png,image/webp,image/jpeg" :label="__('Logo')" :current="$partner?->logoUrl()" :placeholder="$partner?->initials() ?? 'LOGO'"
    :hint="__('SVG, şeffaf PNG ya da WebP en iyisi · en fazla 2 MB')" />
<div class="grid gap-5 sm:grid-cols-2">
    <x-admin.input name="name" :label="__('Partner adı')" :value="$partner?->name" required placeholder="{{ __('GetYourGuide') }}" autocomplete="off" />
    @if ($partner)
        <x-admin.input name="slug" :label="__('Kod')" :value="$partner->slug" readonly
            :hint="__('Tıklama geçmişi bu koda bağlı olduğu için değiştirilemez.')" />
    @else
        <x-admin.input name="slug" :label="__('Kod')" data-slug-from="name" data-slug-separator="" autocomplete="off"
            :hint="__('Tıklamalar bu kodla kaydedilir. Boş bırakırsan addan üretilir (ör. getyourguide).')" />
    @endif
</div>
<x-admin.input name="website" :label="__('Web sitesi')" type="url" :value="$partner?->website" placeholder="{{ __('https://www.getyourguide.com') }}" />
<x-admin.input name="dashboard_url" :label="__('Kazanç paneli adresi')" type="url" :value="$partner?->dashboard_url" placeholder="https://" maxlength="500" autocomplete="off"
    :hint="__('Kazancını gördüğün sayfa. Partnerler listesinde “Kazanç paneli” düğmesi burayı açar; sitede görünmez.')" />

{{-- Ne satıyor: birden fazla seçilebilir; seçilen türün alanları açılır (resources/js/partner-form.js) --}}
@php
    $sold = (array) old('types', $partner?->types ?? ['activity']);
    $addressHelp = __('Tek adres bütün şehirlere yeter: {city} yerine şehrin, {country} yerine ülkenin adı gelir. {campaign} tıklamanın hangi şehirden geldiğini söyler.');
    $hotelUrl = $partner?->hotel_url ?: ($partner?->isStay22() ? \App\Support\HotelFirms::STAY22_URL : '');
@endphp
<fieldset data-partner-types data-stay22-url="{{ \App\Support\HotelFirms::STAY22_URL }}" data-required="{{ __('Ne sattığını seç: en az biri işaretli olmalı.') }}">
    <legend class="text-sm font-medium text-slate-700">{{ __('Ne satıyor?') }} <span class="font-normal text-slate-400">{{ __('(birden fazla olabilir)') }}</span></legend>
    <div class="mt-1.5 grid gap-3 sm:grid-cols-3">
        @foreach (\App\Models\Partner::TYPES as $value => $label)
            <label class="flex cursor-pointer items-center gap-3 rounded-2xl border-2 border-slate-200 px-4 py-3.5 text-sm font-semibold text-slate-900 transition hover:border-slate-300 has-checked:border-brand-900 has-checked:bg-brand-50/60">
                <input type="checkbox" name="types[]" value="{{ $value }}" data-label="{{ __($label) }}" class="size-4 accent-brand-900" @checked(in_array($value, $sold, true))>
                {{ __($label) }}
            </label>
        @endforeach
    </div>
    @if ($errors->has('types') || $errors->has('types.*'))
        <p class="mt-1.5 text-xs font-medium text-red-600">{{ $errors->first('types') ?: $errors->first('types.*') }}</p>
    @endif
</fieldset>
<div data-partner-type="hotel" @class(['space-y-5', 'hidden' => !in_array('hotel', $sold, true)])>
    <x-admin.input name="hotel_url" :label="__('Otel adresi')" :value="$hotelUrl" data-type-required maxlength="1000" autocomplete="off" :hint="$addressHelp" />
    <div>
        <x-admin.input name="hotel_key" type="password" :label="__('Otel listesi anahtarı (isteğe bağlı)')" maxlength="300" autocomplete="new-password"
            placeholder="{{ $partner?->hotel_key ? __('Kayıtlı. Değiştirmek için yenisini yapıştır') : __('Anahtarı buraya yapıştır') }}"
            :hint="__('Otellerin adı, resmi ve puanı bununla gelir; şimdilik sadece Stay22 için (Stay22 › Settings › API tokens).')" />
        @if ($partner?->hotel_key)
            <label class="mt-3 flex items-center gap-2 text-sm text-slate-600"><input type="checkbox" name="remove_hotel_key" value="1" class="rounded border-slate-300"> {{ __('Kayıtlı anahtarı sil') }}</label>
        @endif
    </div>
</div>
<div data-partner-type="car" @class(['hidden' => !in_array('car', $sold, true)])>
    <x-admin.input name="car_url" :label="__('Araç adresi')" :value="$partner?->car_url" data-type-required maxlength="1000" autocomplete="off" :hint="$addressHelp" />
</div>

{{-- Footer'ın üstündeki partnerler şeridi --}}
<label class="flex cursor-pointer items-start gap-3 rounded-2xl bg-slate-50 p-4 ring-1 ring-slate-200 transition hover:bg-white has-[:checked]:bg-emerald-50 has-[:checked]:ring-emerald-300">
    <input type="hidden" name="show_on_site" value="0">
    <input type="checkbox" name="show_on_site" value="1" @checked(old('show_on_site', $partner?->show_on_site)) class="mt-0.5 size-4 rounded border-slate-300 text-emerald-600 focus:ring-emerald-500">
    <span>
        <span class="block text-sm font-semibold text-slate-900">{{ __('“Destekçilerimiz ve partnerlerimiz” alanında göster') }}</span>
        <span class="block text-xs text-slate-500">{{ __('Sitenin her sayfasında, footer’ın hemen üstünde kayan logolar arasında yer alır. Logo yüklü olmalı.') }}</span>
    </span>
</label>
