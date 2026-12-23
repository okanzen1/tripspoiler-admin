<?php

namespace App\Http\Controllers;

use App\Jobs\SyncHolidays;
use App\Services\Holidays;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Yönetim › Tatil Takvimi: sitedeki /holidays sayfalarının bilgisi (App\Services\Holidays). Elle yazılan bir şey yok;
 * ülkeler, tatiller ve uzun hafta sonları ayda bir kendiliğinden güncellenir, burada görülür ve istenirse hemen güncellenir.
 */
class HolidayController extends Controller
{
    public function index(Request $request)
    {
        $years = Holidays::years();
        $year = in_array((int) $request->get('year'), $years, true) ? (int) $request->get('year') : $years[0];
        $code = preg_match('/^[A-Z]{2}$/', strtoupper((string) $request->get('country'))) ? strtoupper($request->get('country')) : null;

        $countries = DB::table('public_holidays')->where('year', $year)
            ->selectRaw('country_code, count(*) as total, sum(tentative) as tentative')
            ->groupBy('country_code')->get()
            ->map(function ($row) {
                $row->name = \Locale::getDisplayRegion('-' . $row->country_code, 'tr') ?: $row->country_code;

                return $row;
            })->sortBy('name', SORT_LOCALE_STRING)->values();

        $selected = $code ? [
            'code' => $code,
            'name' => \Locale::getDisplayRegion('-' . $code, 'tr') ?: $code,
            'holidays' => DB::table('public_holidays')->where('country_code', $code)->where('year', $year)->orderBy('date')->get(),
            'weekends' => DB::table('holiday_long_weekends')->where('country_code', $code)->where('year', $year)->orderBy('start_date')->get(),
            'translations' => DB::table('holiday_names')->pluck('translations', 'name')->map(fn ($t) => json_decode((string) $t, true) ?: []),
        ] : null;

        $names = DB::table('holiday_names')->count();

        return view('admin.holidays.index', [
            'years' => $years,
            'year' => $year,
            'countries' => $countries,
            'selected' => $selected,
            'last' => Holidays::last(),
            'running' => Holidays::running() || DB::table('jobs')->where('payload', 'like', '%SyncHolidays%')->exists(),
            'holidayCount' => DB::table('public_holidays')->where('year', $year)->count(),
            'names' => $names,
            'untranslated' => $names ? DB::table('holiday_names')->whereNull('translations')->count() : 0,
            'siteUrl' => rtrim((string) config('site.url'), '/'),
        ]);
    }

    /** Şimdi güncelle: arka plana alınır (bütün ülkeler birkaç dakika sürer) */
    public function sync()
    {
        if (!Holidays::running() && !DB::table('jobs')->where('payload', 'like', '%SyncHolidays%')->exists()) {
            SyncHolidays::dispatch();
        }

        return back()->with('success', __('Güncelleme başladı. Birkaç dakika sürer; bu sayfa kendiliğinden yenilenir.'));
    }
}
