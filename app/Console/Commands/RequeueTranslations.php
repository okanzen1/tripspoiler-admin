<?php

namespace App\Console\Commands;

use App\Support\Queues;
use App\Support\TranslationQueue;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Eski ad: artık translations:repair'i çalıştırır (tekrarlı işleri siler, çevirisi eksik her kaydı BİR kez sıraya alır).
 * Yeni sıra tablosu henüz yoksa (migrate öncesi, eski migration) yalnızca toplu sıradaki bekleyen işleri siler.
 */
class RequeueTranslations extends Command
{
    protected $signature = 'translations:requeue';

    protected $description = 'translations:repair ile aynı (eski ad)';

    public function handle(): int
    {
        if (!TranslationQueue::ready()) {
            $deleted = DB::table('jobs')->whereIn('queue', [Queues::BULK, Queues::BULK_NEXT])->whereNull('reserved_at')->delete();
            $this->line("Silinen tekrarlı iş: {$deleted} (yeni çeviri sırası için önce: php artisan migrate --force)");

            return self::SUCCESS;
        }

        return $this->call('translations:repair');
    }
}
