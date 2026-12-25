<?php

namespace Tests\Feature;

use App\Services\Holidays;
use App\Support\HolidayCorrections;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class HolidayCorrectionsTest extends TestCase
{
    use RefreshDatabase;

    /** Nager.Date'in Türkiye 2027 verisi (Ramazan Bayramı bir gün kaymış, "Tentative") */
    private const NAGER_TR_2027 = [
        ['date' => '2027-01-01', 'name' => "New Year's Day", 'localName' => 'Yılbaşı', 'global' => true, 'types' => ['Public']],
        ['date' => '2027-03-10', 'name' => 'Eid al-Fitr First Day (Tentative Date)', 'localName' => 'Ramazan Bayramı 1. Gün (Tentative Date)', 'global' => true, 'types' => ['Public']],
        ['date' => '2027-03-11', 'name' => 'Eid al-Fitr Second Day (Tentative Date)', 'localName' => 'Ramazan Bayramı 2. Gün (Tentative Date)', 'global' => true, 'types' => ['Public']],
        ['date' => '2027-03-12', 'name' => 'Eid al-Fitr Third Day (Tentative Date)', 'localName' => 'Ramazan Bayramı 3. Gün (Tentative Date)', 'global' => true, 'types' => ['Public']],
        ['date' => '2027-05-16', 'name' => 'Eid al-Adha First Day (Tentative Date)', 'localName' => 'Kurban Bayramı 1. Gün (Tentative Date)', 'global' => true, 'types' => ['Public']],
    ];

    private const NAGER_LONG_TR_2027 = [
        ['startDate' => '2027-01-01', 'endDate' => '2027-01-03', 'dayCount' => 3, 'bridgeDays' => []],
        ['startDate' => '2027-03-10', 'endDate' => '2027-03-14', 'dayCount' => 5, 'bridgeDays' => []],
    ];

    private function ramadan(): array
    {
        return DB::table('public_holidays')->where('country_code', 'TR')->where('year', 2027)
            ->where('name', 'like', 'Eid al-Fitr%')->orderBy('date')->get(['date', 'tentative'])
            ->map(fn ($r) => [(string) $r->date, (bool) $r->tentative])->all();
    }

    private function seedWrongRows(): void
    {
        foreach (self::NAGER_TR_2027 as $h) {
            [$name, $tent] = Holidays::clean($h['name']);
            DB::table('public_holidays')->insert(['country_code' => 'TR', 'year' => 2027, 'date' => $h['date'], 'local_name' => Holidays::clean($h['localName'])[0],
                'name' => $name, 'tentative' => $tent, 'global' => true]);
        }
        DB::table('holiday_long_weekends')->insert([
            ['country_code' => 'TR', 'year' => 2027, 'start_date' => '2027-01-01', 'end_date' => '2027-01-03', 'day_count' => 3, 'bridge_days' => null],
            ['country_code' => 'TR', 'year' => 2027, 'start_date' => '2027-03-10', 'end_date' => '2027-03-14', 'day_count' => 5, 'bridge_days' => null],
        ]);
    }

    public function test_corrections_fix_ramadan_dates_and_long_weekend_idempotently(): void
    {
        $this->seedWrongRows();

        $this->assertGreaterThan(0, HolidayCorrections::apply());
        $this->assertSame([['2027-03-09', false], ['2027-03-10', false], ['2027-03-11', false]], $this->ramadan());

        $weekends = DB::table('holiday_long_weekends')->where('country_code', 'TR')->where('year', 2027)->orderBy('start_date')->get();
        $this->assertCount(2, $weekends);
        $this->assertSame(['2027-03-06', '2027-03-14', 9], [(string) $weekends[1]->start_date, (string) $weekends[1]->end_date, (int) $weekends[1]->day_count]);
        $this->assertSame(['2027-03-08', '2027-03-12'], json_decode($weekends[1]->bridge_days, true));
        // dokunulmayanlar aynen
        $this->assertSame('2027-01-01', (string) $weekends[0]->start_date);
        $this->assertSame('2027-01-01', (string) DB::table('public_holidays')->where('name', "New Year's Day")->value('date'));

        // ikinci çalışma hiçbir şey değiştirmez
        $this->assertSame(0, HolidayCorrections::apply());
    }

    public function test_sync_with_wrong_service_data_keeps_corrected_dates(): void
    {
        $this->travelTo('2026-12-25 10:00:00');
        Http::fake(function ($request) {
            $url = $request->url();

            return match (true) {
                str_ends_with($url, '/AvailableCountries') => Http::response([['countryCode' => 'TR', 'name' => 'Türkiye']]),
                str_contains($url, '/PublicHolidays/2027/TR') => Http::response(self::NAGER_TR_2027),
                str_contains($url, '/LongWeekend/2027/TR') => Http::response(self::NAGER_LONG_TR_2027),
                default => Http::response([], 204),
            };
        });
        // çeviri adımı Google'a gitmesin
        \App\Models\Language::query()->update(['active' => false]);

        app(Holidays::class)->sync();

        $this->assertSame([['2027-03-09', false], ['2027-03-10', false], ['2027-03-11', false]], $this->ramadan());
        $this->assertSame(9, (int) DB::table('holiday_long_weekends')->where('country_code', 'TR')->where('start_date', '2027-03-06')->value('day_count'));
        $this->assertSame(0, DB::table('holiday_long_weekends')->where('country_code', 'TR')->where('start_date', '2027-03-10')->count());
    }

    public function test_fix_command_applies_and_bumps_site_cache(): void
    {
        $this->seedWrongRows();
        $before = \App\Models\Setting::get('page_cache_version');

        $this->artisan('holidays:fix')->expectsOutputToContain('Düzeltilen satır')->assertSuccessful();

        $this->assertSame('2027-03-09', $this->ramadan()[0][0]);
        $this->assertNotSame($before, \App\Models\Setting::get('page_cache_version'));
    }
}
