<?php

namespace App\Console\Commands;

use App\Services\Instagram;
use Illuminate\Console\Command;

/**
 * Sitedeki Instagram kutusu: profil sayıları ve son paylaşımlar (Yönetim › Instagram).
 */
class InstagramSync extends Command
{
    protected $signature = 'instagram:sync';

    protected $description = 'Instagram profilini ve son paylaşımları siteye çeker';

    public function handle(Instagram $instagram): int
    {
        if (!Instagram::connected()) {
            $this->info('Instagram bağlı değil.');

            return self::SUCCESS;
        }
        try {
            $feed = $instagram->sync();
        } catch (\Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }
        $this->info(count($feed['items']) . ' paylaşım çekildi.');

        return self::SUCCESS;
    }
}
