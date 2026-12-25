<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Partnerin ne sattığı (aktivite, otel, araç kiralama; birden fazla olabilir) ve türün bilgileri: otel / araç adresi,
 * otel listesi anahtarı (şifreli). Eski "Otel firmaları" ayarındaki firmalar partnere taşınır (anahtar şifreli haliyle).
 * İki kez çalışabilir.
 */
return new class extends Migration
{
    private const COLUMNS = ['types' => 'json', 'hotel_url' => 'text', 'hotel_key' => 'text', 'car_url' => 'text'];

    public function up(): void
    {
        $missing = array_filter(self::COLUMNS, fn ($type, $column) => !Schema::hasColumn('partners', $column), ARRAY_FILTER_USE_BOTH);
        if ($missing) {
            Schema::table('partners', function (Blueprint $table) use ($missing) {
                foreach ($missing as $column => $type) {
                    $table->{$type}($column)->nullable();
                }
            });
        }
        DB::table('partners')->whereNull('types')->update(['types' => json_encode(['activity'])]);

        $this->moveFirms();
    }

    private function moveFirms(): void
    {
        $firms = json_decode((string) DB::table('settings')->where('key', 'travel_hotel_firms')->value('value'), true);
        DB::transaction(function () use ($firms) {
            foreach (is_array($firms) ? $firms : [] as $firm) {
                // partner kodu harf ve rakamdır (stay-22 → stay22)
                $slug = Str::limit(Str::slug((string) ($firm['code'] ?? $firm['name'] ?? ''), ''), 50, '');
                if ($slug === '') {
                    continue;
                }
                $partner = DB::table('partners')->where('slug', $slug)->first();
                if ($partner) {
                    DB::table('partners')->where('id', $partner->id)->update([
                        'types' => json_encode(array_values(array_unique([...(json_decode((string) $partner->types, true) ?: ['activity']), 'hotel']))),
                        'hotel_url' => $partner->hotel_url ?: ($firm['url'] ?? null),
                        'hotel_key' => $partner->hotel_key ?: ($firm['key'] ?? null),
                        'updated_at' => now(),
                    ]);
                } else {
                    DB::table('partners')->insert([
                        'name' => $firm['name'] ?? $slug, 'slug' => $slug, 'types' => json_encode(['hotel']),
                        'hotel_url' => $firm['url'] ?? null, 'hotel_key' => $firm['key'] ?? null,
                        'active' => (bool) ($firm['active'] ?? false), 'show_on_site' => false,
                        'sort_order' => (int) DB::table('partners')->max('sort_order') + 1, 'created_at' => now(), 'updated_at' => now(),
                    ]);
                }
            }
            DB::table('settings')->where('key', 'travel_hotel_firms')->delete();
        });
    }

    public function down(): void
    {
        Schema::table('partners', fn (Blueprint $table) => $table->dropColumn(array_values(array_filter(array_keys(self::COLUMNS), fn ($column) => Schema::hasColumn('partners', $column)))));
    }
};
