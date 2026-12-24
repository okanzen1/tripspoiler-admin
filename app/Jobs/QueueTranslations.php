<?php

namespace App\Jobs;

use App\Support\BulkTranslation;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * ESKİ: "Tümünü sırayla çevir" çok kayıtlıysa kayıtları arka planda sıraya alıyordu. Artık sıraya alma hızlı
 * (App\Support\TranslationQueue, kayıt başına tek satır) ve istekte yapılıyor; bu sınıf yalnızca jobs tablosunda kalmış
 * eski işler için durur (translations:repair onları da taşır).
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
