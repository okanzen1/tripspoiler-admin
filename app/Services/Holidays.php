<?php

namespace App\Services;

use App\Models\Language;
use App\Models\Setting;
use App\Services\Translation\GoogleTranslator;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Tatil Takvimi: ülkelerin resmi tatilleri ve uzun hafta sonları ücretsiz Nager.Date servisinden (anahtar yok, MIT)
 * çekilip public_holidays / holiday_long_weekends tablolarına yazılır; site (/holidays/{ülke}/{yıl}) yalnızca bu
 * tablolardan okur, servis kapansa da bilgi kaybolmaz. Bu yıl + gelecek yıl çekilir, geçmiş yıllar silinir.
 * Tatil adları (İngilizce ad başına bir kez) ücretsiz Google Çeviri ile sitenin dillerine çevrilir (holiday_names).
 * Ayda bir zamanlayıcı çalıştırır (holidays:sync); Yönetim › Tatil Takvimi'nde "Şimdi güncelle" düğmesi de var.
 */
class Holidays
{
    public const API = 'https://date.nager.at/api/v3';

    /** Hiç gösterilmeyen ülkeler (kullanıcı kararı, 2026-12-23: İsrail tanıtılmaz). Kaynak eklese de çekilmez. */
    public const EXCLUDED = ['IL'];

    /** Son çalışmanın özeti (Setting, JSON): at, countries, holidays, translated, error */
    public const RESULT_KEY = 'holidays_last_result';

    /** Tatil adı çevirisinde bağlam ipucu (çeviriden sonra iki noktaya kadar olan kısım atılır) */
    private const HINT = 'Public holiday: ';

    /** Çeviri paketleri arası bekleme (saniye) */
    private const TRANSLATE_PAUSE = 20;

    /** Çalışırken düğmeye tekrar basılırsa ikinci kez başlamasın */
    private const LOCK = 'holidays:sync';

    /** @return list<int> çekilen yıllar */
    public static function years(): array
    {
        return [(int) now()->year, (int) now()->year + 1];
    }

    /** @return array{at:int, countries:int, holidays:int, translated:int, error:?string}|null */
    public static function last(): ?array
    {
        $value = json_decode((string) Setting::get(self::RESULT_KEY), true);

        return is_array($value) ? $value : null;
    }

    public static function running(): bool
    {
        return Cache::has(self::LOCK . ':running');
    }

    /**
     * Bütün ülkeleri çeker. $progress her ülkeden sonra çağrılır (komut satırında ilerleme yazmak için).
     *
     * @return array{at:int, countries:int, holidays:int, translated:int, error:?string}
     */
    public function sync(?\Closure $progress = null): array
    {
        $lock = Cache::lock(self::LOCK, 3 * 3600);
        if (!$lock->get()) {
            return ['at' => time(), 'countries' => 0, 'holidays' => 0, 'translated' => 0, 'error' => 'Güncelleme zaten sürüyor.'];
        }
        Cache::put(self::LOCK . ':running', true, 3 * 3600);
        Setting::put('holidays_force', null);

        try {
            $result = $this->run($progress);
        } catch (Throwable $e) {
            report($e);
            $result = ['at' => time(), 'countries' => 0, 'holidays' => 0, 'translated' => 0, 'error' => mb_substr($e->getMessage(), 0, 300)];
        } finally {
            Cache::forget(self::LOCK . ':running');
            $lock->release();
        }

        Setting::put(self::RESULT_KEY, json_encode($result));
        // Site önbelleğindeki ülke listesi hemen yenilensin (front: App\Support\Holidays). Site ile panel aynı
        // önbellek tablosunu farklı önekle kullanıyor; Cache::forget sitenin anahtarına ulaşmaz, satır doğrudan silinir.
        self::clearSiteCache();

        return $result;
    }

    private function run(?\Closure $progress): array
    {
        $countries = $this->get('/AvailableCountries');
        if (!is_array($countries) || !$countries) {
            return ['at' => time(), 'countries' => 0, 'holidays' => 0, 'translated' => 0, 'error' => 'Tatil servisi cevap vermedi (date.nager.at). Eski bilgiler yerinde duruyor; sonra tekrar denenir.'];
        }

        $years = self::years();
        $done = 0;
        $total = 0;
        foreach ($countries as $country) {
            $code = strtoupper((string) ($country['countryCode'] ?? ''));
            if (!preg_match('/^[A-Z]{2}$/', $code) || in_array($code, self::EXCLUDED, true)) {
                continue;
            }
            $found = false;
            foreach ($years as $year) {
                $holidays = $this->get("/PublicHolidays/{$year}/{$code}");
                if (!is_array($holidays) || !$holidays) {
                    continue; // bu ülke / yıl için bilgi yok ya da servis hata verdi: eskisi kalır
                }
                $weekends = $this->get("/LongWeekend/{$year}/{$code}");
                $total += $this->store($code, $year, $holidays, is_array($weekends) ? $weekends : []);
                $found = true;
            }
            $done += $found ? 1 : 0;
            if ($progress) {
                $progress($code);
            }
        }

        DB::table('public_holidays')->whereIn('country_code', self::EXCLUDED)->delete();
        DB::table('holiday_long_weekends')->whereIn('country_code', self::EXCLUDED)->delete();

        // Geçmiş yıllar artık gösterilmiyor
        DB::table('public_holidays')->where('year', '<', $years[0])->delete();
        DB::table('holiday_long_weekends')->where('year', '<', $years[0])->delete();

        // Resmi kaynakla doğrulanmış tarihler (ör. Diyanet: Ramazan Bayramı 2027) servisin tahmininin üstüne yazılır
        \App\Support\HolidayCorrections::apply();

        // Ülkeler hazır: sitenin listesi çeviriyi beklemeden yenilensin (İngilizce sayfalar hemen açılır)
        self::clearSiteCache();

        return ['at' => time(), 'countries' => $done, 'holidays' => $total, 'translated' => $this->translateNames(), 'error' => null];
    }

    /** Bir ülkenin bir yılını baştan yazar */
    private function store(string $code, int $year, array $holidays, array $weekends): int
    {
        $rows = [];
        foreach ($holidays as $h) {
            if (empty($h['date']) || empty($h['name'])) {
                continue;
            }
            [$name, $tentativeName] = self::clean((string) $h['name']);
            [$localName, $tentativeLocal] = self::clean((string) ($h['localName'] ?? $h['name']));
            $rows[] = [
                'country_code' => $code,
                'year' => $year,
                'date' => substr((string) $h['date'], 0, 10),
                'local_name' => mb_substr($localName, 0, 191),
                'name' => mb_substr($name, 0, 191),
                'tentative' => $tentativeName || $tentativeLocal,
                'global' => (bool) ($h['global'] ?? true),
                'counties' => !empty($h['counties']) ? json_encode(array_values($h['counties'])) : null,
                'types' => !empty($h['types']) ? json_encode(array_values($h['types'])) : null,
            ];
        }
        if (!$rows) {
            return 0;
        }

        $long = [];
        foreach ($weekends as $w) {
            if (empty($w['startDate']) || empty($w['endDate'])) {
                continue;
            }
            $long[] = [
                'country_code' => $code,
                'year' => $year,
                'start_date' => substr((string) $w['startDate'], 0, 10),
                'end_date' => substr((string) $w['endDate'], 0, 10),
                'day_count' => min(255, (int) ($w['dayCount'] ?? 0)),
                'bridge_days' => !empty($w['bridgeDays']) ? json_encode(array_map(fn ($d) => substr((string) $d, 0, 10), $w['bridgeDays'])) : null,
            ];
        }

        DB::transaction(function () use ($code, $year, $rows, $long) {
            DB::table('public_holidays')->where('country_code', $code)->where('year', $year)->delete();
            DB::table('public_holidays')->insert($rows);
            DB::table('holiday_long_weekends')->where('country_code', $code)->where('year', $year)->delete();
            if ($long) {
                DB::table('holiday_long_weekends')->insert($long);
            }
        });

        return count($rows);
    }

    /**
     * "(Tentative Date)" gibi ekleri ayırır: dini bayramlar aya göre belirlendiği için servis tarihi "tahmini" işaretler.
     *
     * @return array{0:string, 1:bool}
     */
    public static function clean(string $name): array
    {
        $tentative = (bool) preg_match('/\((tentative|estimated)[^)]*\)/i', $name);
        $name = trim(preg_replace('/\s*\((tentative|estimated)[^)]*\)\s*/i', ' ', $name));

        return [preg_replace('/\s{2,}/', ' ', $name), $tentative];
    }

    /**
     * Yeni tatil adlarını sitenin dillerine çevirir (her ad bir kez; daha önce çevrilen dile tekrar gitmez).
     * Çeviri yarıda kalırsa bir sonraki çalışmada kaldığı yerden devam eder.
     */
    public function translateNames(): int
    {
        $names = DB::table('public_holidays')->distinct()->pluck('name');
        $existing = DB::table('holiday_names')->pluck('translations', 'name')->map(fn ($t) => json_decode((string) $t, true) ?: []);
        $now = now();
        $new = $names->reject(fn ($n) => $existing->has($n))->map(fn ($n) => ['name' => $n, 'translations' => null, 'created_at' => $now, 'updated_at' => $now])->values()->all();
        foreach (array_chunk($new, 500) as $chunk) {
            DB::table('holiday_names')->insertOrIgnore($chunk);
        }

        $locales = Language::active()->where('code', '!=', Language::SOURCE)->pluck('code')->all();
        $translator = app(GoogleTranslator::class);
        $count = 0;
        $all = DB::table('holiday_names')->whereIn('name', $names)->get(['id', 'name', 'translations']);
        foreach ($locales as $locale) {
            $todo = $all->filter(fn ($row) => blank((json_decode((string) $row->translations, true) ?: [])[$locale] ?? null))->values();
            foreach ($todo->chunk(60) as $chunk) {
                // Google'ı yormamak için paketler arasında 20 sn (kullanıcı: hız değil güvenlik; ~150 paket ≈ 50 dk)
                if ($count > 0) {
                    sleep(self::TRANSLATE_PAUSE);
                }
                try {
                    // "Public holiday: …" ipucuyla çevrilir, sonra ipucu atılır: tek başına kısa ad yanlış anlaşılıyor
                    // ("Assumption Day" → "Varsayım Günü", "Whit Monday" → "Pazartesi"; ipucuyla "Göğe Kabul Günü")
                    // 60 ad tek istekte (satır satır): tek tek göndermek 747 ad × 11 dilde saatler sürüyordu
                    $hinted = $chunk->map(fn ($row) => self::HINT . str_replace(["\r", "\n"], ' ', $row->name))->values()->all();
                    $lines = preg_split('/\R/u', trim((string) ($translator->translate([implode("\n", $hinted)], $locale)[0] ?? '')));
                    if (count($lines) !== count($hinted)) {
                        $lines = $translator->translate($hinted, $locale); // satır sayısı tutmadıysa tek tek
                    }
                    $out = array_map(function ($text) {
                        $parts = preg_split('/[:：]/u', (string) $text, 2);

                        return trim(count($parts) === 2 ? $parts[1] : $parts[0]);
                    }, $lines);
                } catch (Throwable $e) {
                    report($e);
                    // Google "çok istek" dedi (devre kesici açık): diğer dilleri de deneme, saatlik tamamlama sürdürür
                    if (\App\Support\TranslationThrottle::open()) {
                        break 2;
                    }

                    continue 2; // bu dil sonraki çalışmaya kalsın
                }
                foreach ($chunk->values() as $i => $row) {
                    $text = trim((string) ($out[$i] ?? ''));
                    if ($text === '') {
                        continue;
                    }
                    $fresh = json_decode((string) DB::table('holiday_names')->where('id', $row->id)->value('translations'), true) ?: [];
                    $fresh[$locale] = mb_substr($text, 0, 191);
                    DB::table('holiday_names')->where('id', $row->id)->update(['translations' => json_encode($fresh, JSON_UNESCAPED_UNICODE), 'updated_at' => now()]);
                    $count++;
                }
            }
        }

        return $count;
    }

    /** Sitenin önbellekteki ülke listesi (site ile panel aynı önbellek tablosunu farklı önekle kullanıyor) */
    public static function clearSiteCache(): void
    {
        Cache::forget('holidays:countries');
        rescue(fn () => DB::table(config('cache.stores.database.table', 'cache'))->where('key', 'like', '%holidays:countries')->delete(), null, false);
    }

    private function get(string $path): mixed
    {
        usleep(80_000); // servisi yormayalım
        try {
            $response = Http::timeout(20)->retry(2, 1000, throw: false)->acceptJson()
                ->withUserAgent('TripSpoiler holiday calendar')->get(self::API . $path);
        } catch (Throwable) {
            return null;
        }

        return $response->successful() && $response->status() !== 204 ? $response->json() : null;
    }
}
