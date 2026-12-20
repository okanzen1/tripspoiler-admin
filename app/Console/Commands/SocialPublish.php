<?php

namespace App\Console\Commands;

use App\Services\Social\SocialPublisher;
use Illuminate\Console\Command;

/**
 * Saati gelen planlı paylaşımları Instagram / TikTok'a gönderir (Yönetim › Social Media). Her dakika çalışır.
 */
class SocialPublish extends Command
{
    protected $signature = 'social:publish';

    protected $description = 'Saati gelen sosyal medya paylaşımlarını Instagram / TikTok\'a gönderir';

    public function handle(SocialPublisher $publisher): int
    {
        $counts = $publisher->run();
        $this->info("{$counts['published']} yayınlandı, {$counts['failed']} başarısız, {$counts['waiting']} bekliyor.");

        return self::SUCCESS;
    }
}
