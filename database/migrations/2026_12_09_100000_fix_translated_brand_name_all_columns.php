<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 2026_12_03_120000'in tekrarı: o düzeltme sadece "json" tipindeki sütunlara bakıyordu. Canlı sunucuda (MariaDB) JSON sütunları
 * "longtext" görünür, bu yüzden hiçbir şey düzelmedi (canlıda hâlâ "Gezi Spoyleri", "VoyageSpoiler", "旅行剧透"…).
 * Burada metin tipli bütün sütunlar taranır; sadece dil→metin JSON'u olan ("en" anahtarlı) değerlerde, İngilizce dışındaki dillerde düzeltilir.
 */
return new class extends Migration
{
    /** Google'ın marka adı için ürettiği çeviriler (büyük/küçük harf duyarlı: "tripspoiler.com" adreslerine dokunulmaz) */
    private const VARIANTS = ['Gezi Spoyleri', 'Gezi spoyleri', 'Gezi Spoiler', 'Seyahat Spoyleri', 'Seyahat spoyleri',
        'VoyageSpoiler', 'Voyage Spoiler', 'ViajeSpoiler', 'Viaje Spoiler', 'ViaggioSpoiler', 'Viaggio Spoiler', 'ReiseSpoiler', 'Reise Spoiler',
        'Spoiler de viagem', 'Spoiler de Viagem', 'Spoiler di viaggio', 'Spoiler de viaje', 'Spoiler de voyage',
        '旅行剧透', '旅行劇透', 'TripSoiler', 'トリップスポイラー', '트립스포일러',
        'Триспойлер', 'ТрипСпойлер', 'ПоездкаСпойлер', 'Трипспойлер', 'Поездка Спойлер', 'تريب سبويلر', 'Tripspoiler', 'Trip Spoiler'];

    private const TYPES = ['json', 'longtext', 'mediumtext', 'text'];

    public function up(): void
    {
        if (!in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            return; // testlerdeki boş sqlite veritabanında düzeltilecek veri yok
        }
        $columns = collect(DB::select('select TABLE_NAME as t, COLUMN_NAME as c from information_schema.COLUMNS where TABLE_SCHEMA = ? and DATA_TYPE in (' . implode(',', array_fill(0, count(self::TYPES), '?')) . ')',
            [DB::getDatabaseName(), ...self::TYPES]))
            ->reject(fn ($r) => in_array($r->c, ['slug', 'slugs', 'activity_types'], true) || in_array($r->t, ['migrations', 'jobs', 'failed_jobs', 'job_batches', 'sessions', 'cache', 'cache_locks', 'activity_logs'], true))
            ->groupBy('t');

        $total = 0;
        foreach ($columns as $table => $cols) {
            $cols = $cols->pluck('c')->all();
            if (!Schema::hasColumn($table, 'id')) {
                continue;
            }
            DB::table($table)->select(['id', ...$cols])->orderBy('id')->chunkById(200, function ($rows) use ($table, $cols, &$total) {
                foreach ($rows as $row) {
                    $changes = [];
                    foreach ($cols as $col) {
                        $raw = $row->$col;
                        if (!is_string($raw) || !str_starts_with(ltrim($raw), '{')) {
                            continue;
                        }
                        $data = json_decode($raw, true);
                        if (!is_array($data) || !array_key_exists('en', $data)) {
                            continue; // dil→metin JSON'u değil
                        }
                        $fixed = $data;
                        foreach ($fixed as $locale => $text) {
                            if ($locale !== 'en' && is_string($text)) {
                                $fixed[$locale] = str_replace(self::VARIANTS, 'TripSpoiler', $text);
                            }
                        }
                        if ($fixed !== $data) {
                            $changes[$col] = json_encode($fixed, JSON_UNESCAPED_UNICODE);
                        }
                    }
                    if ($changes) {
                        DB::table($table)->where('id', $row->id)->update($changes);
                        $total++;
                    }
                }
            });
        }
        if (app()->runningInConsole()) {
            echo "  TripSpoiler adı düzeltilen kayıt: {$total}\n";
        }
    }

    public function down(): void
    {
        // geri alınmaz (yanlış çeviri geri getirilmez)
    }
};
