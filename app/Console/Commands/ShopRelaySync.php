<?php

namespace App\Console\Commands;

use App\Services\Shop\ShopRelay;
use Illuminate\Console\Command;

/**
 * Mağaza aracı maili: yeni talepleri satıcıya iletir, gelen kutusundaki "[MG-…]" e-postalarını karşı tarafa iletir.
 */
class ShopRelaySync extends Command
{
    protected $signature = 'shop:relay';

    protected $description = 'Mağaza taleplerini satıcıya iletir ve misafir–satıcı yazışmasını aracı adresten taşır';

    public function handle(ShopRelay $relay): int
    {
        if (!ShopRelay::enabled() || !\Illuminate\Support\Facades\Schema::hasTable('shop_request_messages')) {
            return self::SUCCESS;
        }

        $result = $relay->run();
        $this->info("{$result['notified']} talep iletildi, {$result['forwarded']} mesaj taşındı, {$result['skipped']} e-postaya dokunulmadı.");

        return self::SUCCESS;
    }
}
