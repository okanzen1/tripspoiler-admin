<?php

namespace App\Jobs;

use App\Services\Holidays;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Yönetim › Tatil Takvimi › "Şimdi güncelle": bütün ülkeler birkaç dakika sürdüğü için arka planda çalışır. */
class SyncHolidays implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 3 * 3600;

    public function handle(Holidays $holidays): void
    {
        $holidays->sync();
    }
}
