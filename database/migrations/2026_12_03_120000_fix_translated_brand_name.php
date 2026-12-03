<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Google Çeviri marka adını da çevirmişti ("TripSpoiler" → "Gezi Spoyleri", "VoyageSpoiler", "旅行剧透", "트립스포일러"…).
 * Çok dilli (JSON) bütün alanlarda İngilizce dışındaki dillerde bunlar yeniden "TripSpoiler" yapılır.
 * Bundan sonra çeviride marka adı korunur (App\Services\Translation\GoogleTranslator::request).
 */
return new class extends Migration
{
    /** Google'ın marka adı için ürettiği çeviriler (2026-12-03'te 11 dilde denendi) */
    private const VARIANTS = ['Gezi Spoyleri', 'Gezi Spoiler', 'Seyahat Spoyleri', 'VoyageSpoiler', 'ViajeSpoiler', 'ViaggioSpoiler', 'ReiseSpoiler',
        'Spoiler de viagem', 'Spoiler de Viagem', 'Spoiler di viaggio', '旅行剧透', '旅行劇透', 'TripSoiler', 'トリップスポイラー', '트립스포일러',
        'Триспойлер', 'ТрипСпойлер', 'ПоездкаСпойлер', 'Трипспойлер', 'تريب سبويلر', 'Tripspoiler'];

    public function up(): void
    {
        if (DB::getDriverName() !== 'mysql') {
            return; // testlerdeki boş sqlite veritabanında düzeltilecek veri yok
        }
        $db = DB::getDatabaseName();
        $columns = collect(DB::select('select TABLE_NAME as t, COLUMN_NAME as c from information_schema.COLUMNS where TABLE_SCHEMA = ? and DATA_TYPE = ?', [$db, 'json']))
            ->reject(fn ($r) => in_array($r->c, ['slug', 'slugs', 'activity_types'], true))
            ->groupBy('t');

        foreach ($columns as $table => $cols) {
            $cols = $cols->pluck('c')->all();
            if (!\Illuminate\Support\Facades\Schema::hasColumn($table, 'id')) {
                continue;
            }
            DB::table($table)->select(['id', ...$cols])->orderBy('id')->chunk(200, function ($rows) use ($table, $cols) {
                foreach ($rows as $row) {
                    $changes = [];
                    foreach ($cols as $col) {
                        $data = is_string($row->$col) ? json_decode($row->$col, true) : null;
                        if (!is_array($data)) {
                            continue;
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
                    }
                }
            });
        }
    }

    public function down(): void
    {
        // geri alınmaz (yanlış çeviri geri getirilmez)
    }
};
