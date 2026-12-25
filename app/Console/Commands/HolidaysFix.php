<?php

namespace App\Console\Commands;

use App\Services\Holidays;
use App\Support\HolidayCorrections;
use Illuminate\Console\Command;

/**
 * Elle doğrulanmış tatil tarihlerini (App\Support\HolidayCorrections) tabloya uygular ve sitenin tatil önbelleğini
 * tazeler. Senkronizasyon bunu kendisi de yapar; komut, düzeltmeyi beklemeden hemen yayına almak için.
 */
class HolidaysFix extends Command
{
    protected $signature = 'holidays:fix';

    protected $description = 'Resmi kaynakla doğrulanmış tatil tarihlerini uygular (ör. Ramazan Bayramı 2027)';

    public function handle(): int
    {
        $changed = HolidayCorrections::apply();
        Holidays::clearSiteCache();
        // Sitenin hazır sayfaları da tazelensin (tatil sayfaları, tatil kutuları)
        \App\Support\SiteCache::touch();
        $this->info("Düzeltilen satır: {$changed}");

        return self::SUCCESS;
    }
}
