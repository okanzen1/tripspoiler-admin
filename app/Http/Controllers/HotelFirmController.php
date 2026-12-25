<?php

namespace App\Http\Controllers;

use App\Models\AffiliateClick;
use App\Support\HotelFirms;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;

/** Yönetim › Otel firmaları (sadece admin): otel ortağı ekle, düzenle, aç/kapat, sil. Kayıtlar App\Support\HotelFirms */
class HotelFirmController extends Controller
{
    public function index()
    {
        $firms = HotelFirms::all();

        return view('admin.hotel-firms.index', [
            'firms' => $firms,
            'clicks' => AffiliateClick::human()->where('type', 'hotel')->whereIn('partner', $firms->keys())->where('created_at', '>=', now()->subDays(30))
                ->selectRaw('partner, COUNT(*) as total')->groupBy('partner')->pluck('total', 'partner'),
        ]);
    }

    public function create()
    {
        // ilk firma Stay22: adresi hazır gelsin
        $first = HotelFirms::all()->isEmpty();

        return view('admin.hotel-firms.form', ['firm' => ['code' => null, 'name' => $first ? 'Stay22' : '', 'url' => $first ? HotelFirms::STAY22_URL : '', 'key' => null, 'active' => true]]);
    }

    public function store(Request $request)
    {
        $data = $this->data($request);
        $code = Str::limit(Str::slug($data['name']), 50, '');
        if ($code === '' || HotelFirms::all()->has($code)) {
            return back()->withInput($request->except('api_key'))->withErrors(['name' => $code === '' ? __('Firma adında harf ya da rakam olmalı.') : __('Bu firma zaten var.')]);
        }
        HotelFirms::save(['code' => $code, 'name' => $data['name'], 'url' => $data['url'], 'key' => self::key($data, null), 'active' => true]);

        return redirect()->route('hotel-firms.index')->with('success', __(':name eklendi.', ['name' => $data['name']]));
    }

    public function edit(string $firm)
    {
        return view('admin.hotel-firms.form', ['firm' => HotelFirms::find($firm)]);
    }

    public function update(Request $request, string $firm)
    {
        $old = HotelFirms::find($firm);
        $data = $this->data($request);
        // kod değişmez: eski tıklamalar firmada kalsın
        HotelFirms::save(['name' => $data['name'], 'url' => $data['url'], 'key' => $request->boolean('remove_key') ? null : self::key($data, $old['key'] ?? null)] + $old);

        return redirect()->route('hotel-firms.index')->with('success', __(':name kaydedildi.', ['name' => $data['name']]));
    }

    public function toggle(Request $request, string $firm)
    {
        $old = HotelFirms::find($firm);
        HotelFirms::save(['active' => !$old['active']] + $old);
        $message = $old['active'] ? __(':name kapatıldı.', ['name' => $old['name']]) : __(':name açıldı.', ['name' => $old['name']]);

        return $request->expectsJson() ? response()->json(['active' => !$old['active'], 'message' => $message]) : back()->with('success', $message);
    }

    public function destroy(string $firm)
    {
        $name = HotelFirms::find($firm)['name'];
        HotelFirms::delete($firm);

        return redirect()->route('hotel-firms.index')->with('success', __(':name silindi.', ['name' => $name]));
    }

    private function data(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:50'],
            'url' => ['required', 'string', 'max:1000', 'starts_with:https://', fn ($attribute, $value, $fail) => str_contains($value, '{city}') ?: $fail(__('Adreste {city} geçmeli; yoksa her şehir aynı yere gider.'))],
            'api_key' => ['nullable', 'string', 'max:300'],
        ], [], ['name' => __('firma adı'), 'url' => __('adres'), 'api_key' => __('anahtar')]);
    }

    /** Boş bırakılırsa kayıtlı anahtar kalır */
    private static function key(array $data, ?string $old): ?string
    {
        return filled($data['api_key'] ?? null) ? Crypt::encryptString(trim($data['api_key'])) : $old;
    }
}
