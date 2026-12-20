<?php

namespace App\Console\Commands;

use App\Services\Channels\Channels;
use Illuminate\Console\Command;

/**
 * Bağlı paylaşım kanallarına (Bluesky, Mastodon, Telegram, Facebook sayfası, Threads) sıradaki blogları ve
 * aktiviteleri gönderir (her kanalın günlük sayısıyla, gün içine yayılır); süresi yaklaşan anahtarları yeniler.
 */
class ChannelsSend extends Command
{
    protected $signature = 'channels:send';

    protected $description = 'Sıradaki blog ve aktiviteleri paylaşım kanallarına gönderir';

    public function handle(): int
    {
        foreach (Channels::all() as $key => $channel) {
            try {
                $channel->maintain();
                $count = $channel->sendScheduled();
                $this->info("{$key}: {$count}");
            } catch (\Throwable $e) {
                // bir kanalın hatası diğerlerini durdurmasın
                report($e);
                $this->error("{$key}: ".$e->getMessage());
            }
        }

        return self::SUCCESS;
    }
}
