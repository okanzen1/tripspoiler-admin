<?php

namespace App\Jobs;

use App\Support\BulkTranslation;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * "Tümünü sırayla çevir" çok kayıtlıysa (ör. 25.000): kayıtları toplu çeviri sırasına arka planda alır.
 * Panel isteği bunu beklemez; binlerce iş tek istekte yazılınca istek zaman aşımına düşebilirdi.
 */
class QueueTranslations implements ShouldQueue
{
    use Queueable;

    public int $timeout = 900;

    public int $tries = 1;

    /**
     * @param  list<string>  $keys  "tür:id"
     */
    public function __construct(public array $keys, public ?int $userId) {}

    public function handle(): void
    {
        foreach (array_chunk($this->keys, 500) as $chunk) {
            BulkTranslation::queue($chunk, null, $this->userId);
        }
    }
}
