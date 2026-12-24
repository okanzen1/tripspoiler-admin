<?php

namespace App\Jobs;

use App\Services\Translation\ModelTranslator;
use App\Support\Queues;
use App\Support\TranslationQueue;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Queue\Queueable;

/**
 * ESKİ toplu çeviri işi. 2026-12-25'ten beri çeviri sırası App\Support\TranslationQueue'dadır (kayıt başına tek satır,
 * php artisan translations:work işler). Bu sınıf yalnızca jobs tablosunda kalmış eski işler için durur: çalışınca çeviri
 * yapmaz, kaydı yeni sıraya alır (zaten oradaysa bir şey değişmez). Yeni kodda kullanma: TranslationQueue::push.
 */
class TranslateModel implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 60;

    /** (eski) */
    public bool $onlyPending = false;

    /** Verilen diller güncel olsa da baştan çevrilir ("yeniden çevir") */
    public bool $force = false;

    /**
     * @param  list<string>|null  $locales
     */
    public function __construct(public Model $model, public ?array $locales = null)
    {
        $this->onQueue(Queues::DEFAULT);
    }

    public function handle(ModelTranslator $translator): void
    {
        if (!TranslationQueue::ready()) {
            // tablo yoksa (migrate öncesi) eskisi gibi burada çevir
            $translator->translate($this->model, $this->force ? $this->locales : null, null, $this->force);

            return;
        }
        $priority = match ($this->queue) {
            Queues::HIGH => TranslationQueue::HIGH,
            Queues::BULK, Queues::BULK_NEXT => TranslationQueue::BULK,
            default => TranslationQueue::DEFAULT,
        };
        TranslationQueue::push($this->model, $priority, $this->force ? $this->locales : null);
    }
}
