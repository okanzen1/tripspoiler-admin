<?php

namespace App\Console\Commands;

use App\Models\Setting;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

/**
 * Resim klasörünün sunucudaki tam yolunu ortak veritabanına yazar (Setting media_disk_root).
 * Site (ön yüz) "php artisan media:link" ile bu yolu okur ve public/media → bu klasör bağlantısını kurar; böylece resimler
 * admin.tripspoiler.com/storage/media/… yerine tripspoiler.com/media/… adresinden de açılır (Google Görseller ana siteyi
 * kaynak gösterir). Yol değişmedikçe veritabanına yazılmaz. Zamanlayıcı: saatte bir (routes/console.php).
 */
class MediaBeacon extends Command
{
    public const SETTING = 'media_disk_root';

    protected $signature = 'media:beacon';

    protected $description = 'Resim klasörünün tam yolunu siteye bildirir (site resimleri kendi alan adından verebilsin)';

    public function handle(): int
    {
        $root = realpath(rtrim(Storage::disk('media')->path(''), '/\\'));
        if ($root === false || !is_dir($root)) {
            $this->error('Resim klasörü bulunamadı: ' . Storage::disk('media')->path(''));

            return self::FAILURE;
        }

        if (Setting::get(self::SETTING) !== $root) {
            Setting::put(self::SETTING, $root);
            $this->info('Resim klasörü bildirildi: ' . $root);
        } else {
            $this->line('Resim klasörü aynı: ' . $root);
        }

        return self::SUCCESS;
    }
}
