<?php

namespace App\Console\Commands;

use App\Services\Holidays;
use Illuminate\Console\Command;

/**
 * Tatil Takvimi: bütün ülkelerin bu yılki ve gelecek yılki resmi tatillerini, uzun hafta sonlarını çeker,
 * yeni tatil adlarını çevirir (App\Services\Holidays).
 */
class HolidaysSync extends Command
{
    protected $signature = 'holidays:sync {--names : Yalnızca çevirisi eksik tatil adlarını çevir}';

    protected $description = 'Resmi tatilleri ve uzun hafta sonlarını Nager.Date servisinden günceller';

    public function handle(Holidays $holidays): int
    {
        if ($this->option('names')) {
            $this->info($holidays->translateNames() . ' yeni çeviri.');

            return self::SUCCESS;
        }
        $result = $holidays->sync(fn (string $code) => $this->output->write($code . ' '));
        $this->newLine();
        $result['error']
            ? $this->error($result['error'])
            : $this->info("{$result['countries']} ülke, {$result['holidays']} tatil, {$result['translated']} yeni çeviri.");

        return self::SUCCESS;
    }
}
