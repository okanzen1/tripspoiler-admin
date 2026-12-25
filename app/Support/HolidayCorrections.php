<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/**
 * Tatil verisinin elle düzeltmeleri: Nager.Date dini bayramları "tahmini" verir ve bazen bir gün kaydırır.
 * Resmi kaynakla doğrulanan tarihler burada durur; her senkronizasyondan sonra (App\Services\Holidays::run) ve
 * `php artisan holidays:fix` ile tabloya yeniden uygulanır, yani haftalık güncelleme bunları ezmez.
 *
 * Yeni düzeltme: ülke kodu → yıl → 'holidays' (İngilizce ad, "(Tentative Date)" eki olmadan → doğru tarih) ve
 * gerekirse 'long_weekends' (bu tarih aralığıyla kesişen uzun hafta sonları silinir, yerine yazılanlar konur).
 */
class HolidayCorrections
{
    public const LIST = [
        // Türkiye 2027 — Diyanet İşleri Başkanlığı, 2027 Yılı Dini Günler (https://vakithesaplama.diyanet.gov.tr/icerik.php?icerik=154):
        // Ramazan Bayramı 9–11 Mart (Salı–Perşembe, arife 8 Mart); Nager 10–12 Mart diyordu. Kurban Bayramı 16–19 Mayıs (Nager ile aynı, artık kesin).
        'TR' => [
            2027 => [
                'holidays' => [
                    'Eid al-Fitr First Day' => '2027-03-09',
                    'Eid al-Fitr Second Day' => '2027-03-10',
                    'Eid al-Fitr Third Day' => '2027-03-11',
                    'Eid al-Adha First Day' => '2027-05-16',
                    'Eid al-Adha Second Day' => '2027-05-17',
                    'Eid al-Adha Third Day' => '2027-05-18',
                    'Eid al-Adha Fourth Day' => '2027-05-19',
                ],
                'long_weekends' => [
                    // Salı–Perşembe bayram: Pazartesi (arife) ve Cuma köprü → 6–14 Mart, 9 gün
                    'overlapping' => ['2027-03-09', '2027-03-12'],
                    'with' => [
                        ['start_date' => '2027-03-06', 'end_date' => '2027-03-14', 'day_count' => 9, 'bridge_days' => ['2027-03-08', '2027-03-12']],
                    ],
                ],
            ],
        ],
    ];

    /**
     * Düzeltmeleri tabloya uygular (tekrar tekrar çalıştırılabilir). $code / $year verilirse yalnızca o ülke-yıl.
     *
     * @return int değişen satır sayısı
     */
    public static function apply(?string $code = null, ?int $year = null): int
    {
        $changed = 0;
        foreach (self::LIST as $country => $years) {
            if ($code !== null && $country !== $code) {
                continue;
            }
            foreach ($years as $y => $fix) {
                if ($year !== null && $y !== $year) {
                    continue;
                }
                DB::transaction(function () use ($country, $y, $fix, &$changed) {
                    foreach ($fix['holidays'] ?? [] as $name => $date) {
                        $changed += DB::table('public_holidays')
                            ->where('country_code', $country)->where('year', $y)->where('name', $name)
                            ->where(fn ($q) => $q->where('date', '!=', $date)->orWhere('tentative', true))
                            ->update(['date' => $date, 'tentative' => false]);
                    }
                    if ($weekends = $fix['long_weekends'] ?? null) {
                        [$from, $to] = $weekends['overlapping'];
                        $existing = DB::table('holiday_long_weekends')->where('country_code', $country)->where('year', $y)
                            ->where('start_date', '<=', $to)->where('end_date', '>=', $from)->get(['start_date', 'end_date', 'day_count', 'bridge_days']);
                        $wanted = collect($weekends['with']);
                        $same = $existing->count() === $wanted->count() && $wanted->every(fn ($w) => $existing->contains(fn ($e) => (string) $e->start_date === $w['start_date']
                            && (string) $e->end_date === $w['end_date'] && (int) $e->day_count === $w['day_count']
                            && json_decode((string) $e->bridge_days, true) == $w['bridge_days']));
                        if (!$same) {
                            DB::table('holiday_long_weekends')->where('country_code', $country)->where('year', $y)
                                ->where('start_date', '<=', $to)->where('end_date', '>=', $from)->delete();
                            DB::table('holiday_long_weekends')->insert($wanted->map(fn ($w) => [
                                'country_code' => $country,
                                'year' => $y,
                                'start_date' => $w['start_date'],
                                'end_date' => $w['end_date'],
                                'day_count' => $w['day_count'],
                                'bridge_days' => $w['bridge_days'] ? json_encode($w['bridge_days']) : null,
                            ])->all());
                            $changed += $wanted->count();
                        }
                    }
                });
            }
        }

        return $changed;
    }
}
