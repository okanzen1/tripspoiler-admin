<?php

namespace App\Console\Commands;

use App\Services\Tumblr;
use Illuminate\Console\Command;

/**
 * Yayındaki blogları sırayla Tumblr'a gönderir (günde en fazla Yönetim › Tumblr'daki sayı, gün içine yayılır).
 */
class TumblrSend extends Command
{
    protected $signature = 'tumblr:send';

    protected $description = 'Sıradaki blogları Tumblr\'a gönderir (günlük sınırla)';

    public function handle(Tumblr $tumblr): int
    {
        $count = $tumblr->sendScheduled();
        $this->info("{$count} blog gönderildi.");

        return self::SUCCESS;
    }
}
