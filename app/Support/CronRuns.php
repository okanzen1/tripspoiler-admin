<?php

namespace App\Support;

use Cron\CronExpression;
use Illuminate\Console\Events\ScheduledBackgroundTaskFinished;
use Illuminate\Console\Events\ScheduledTaskFailed;
use Illuminate\Console\Events\ScheduledTaskFinished;
use Illuminate\Console\Events\ScheduledTaskSkipped;
use Illuminate\Console\Events\ScheduledTaskStarting;
use Illuminate\Console\Scheduling\CallbackEvent;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event as Events;
use Illuminate\Support\Str;

/**
 * Zamanlanmış görevlerin (cron) günlük karnesi: cron_runs tablosunda görev başına günde bir satır.
 * Yönetim › Raporlar › Günlük rapor: "dün hangi görev kaç kez çalıştı, hata verdi mi" kontrol listesi.
 */
class CronRuns
{
    /** Görevlerin anlaşılır adı ve ne işe yaradığı (rapor listesi bu sırayla) */
    public const LABELS = [
        'pinterest:send' => ['Pinterest paylaşımı', 'Blog, yer ve aktiviteleri Pinterest\'e gönderir (saat başı)'],
        'tumblr:send' => ['Tumblr paylaşımı', 'Blog ve aktiviteleri Tumblr\'a gönderir (saat başı)'],
        'channels:send' => ['Diğer sosyal kanallar', 'Bluesky, Mastodon, Telegram, Facebook, Threads… (saat başı)'],
        'social:publish' => ['Instagram / TikTok', 'Saati gelen planlı paylaşımları gönderir (her dakika)'],
        'instagram:sync' => ['Instagram kutusu', 'Sitedeki Instagram sayılarını ve son paylaşımları çeker (saat başı)'],
        'indexnow:sync' => ['IndexNow', 'Yeni / değişen sayfaları Bing, Yandex\'e bildirir (saat başı)'],
        'gsc:sync' => ['Search Console', 'Google arama verisini panele çeker (her sabah)'],
        'relations:fill' => ['Blog / ürün / yer eşleştirme', 'Yeni ürünleri bloglara ve yerlere bağlar (saat başı, :43)'],
        'wiki:refresh' => ['Popülerlik (Wikipedia)', 'Aktivitelerin ilgi puanını günceller (her gece)'],
        'queue:work' => ['Sıradaki işler', 'Panelden tek kayıt çevirisi, e-posta gibi sıradaki işleri yapar (2 dakikada bir; tek kayıt çevirisi bekliyorsa her dakika)'],
        'translations:work' => ['Çeviri sırası', 'Sıradaki kayıtları 11 dile çevirir; en fazla 30 sn (2 dakikada bir, sunucu yoğunsa atlanır)'],
        'translations:repair' => ['Çeviri taraması', 'Çevirisi eksik / yarım kalan kayıtları sıraya alır (saatte bir yalnızca değişenler, gece 04:20 hepsi)'],
        'shop:relay' => ['Mağaza aracı maili', 'Mağaza taleplerini satıcıya iletir (her dakika)'],
        'notify:scan' => ['Panel bildirimleri', 'Yeni talep, yorum, abone bildirimleri (her dakika)'],
        'mailbox:check' => ['E-posta kontrolü', 'Okunmamış e-posta sayısı (5 dakikada bir)'],
        'panel:refresh-counters' => ['Menü sayaçları', 'Çevirisi / SEO\'su eksik sayıları (5 dakikada bir, yalnızca değişen kayıtlar)'],
        'site:cache-refresh' => ['Site önbelleği', 'Arka plan değişikliklerini sitedeki hazır sayfalara yansıtır (30 dakikada bir)'],
        'media:prune' => ['Resim temizliği', 'Hiçbir yerde kullanılmayan resim dosyalarını siler (her gece)'],
        'media:clear-missing' => ['Kayıp resim kontrolü', 'Dosyası olmayan resim kayıtlarını boşaltır (her gece)'],
        'media:beacon' => ['Resim klasörü bildirimi', 'Resim klasörünün yerini siteye bildirir; site resimleri kendi adresinden verir (saat başı)'],
        'model:prune' => ['Eski kayıt temizliği', 'Eski ziyaret, tıklama ve işlem kayıtlarını siler (her gece)'],
        'notifications-prune' => ['Eski bildirim temizliği', '90 günden eski bildirimleri siler (her gece)'],
        'cron-runs-prune' => ['Eski rapor temizliği', '1 yıldan eski görev kayıtlarını siler (her gece)'],
        'ai-crawler-hits-prune' => ['Yapay zekâ sayaç temizliği', '180 günden eski yapay zekâ tarayıcı sayılarını siler (her gece)'],
        'embed-usage-prune' => ['Gömülü araç sayaç temizliği', '400 günden eski gömülü araç görüntüleme sayılarını siler (her gece)'],
        'bot-hits-prune' => ['Robot sayaç temizliği', '180 günden eski robot sayılarını, 30 günden eski saatlik grafiği siler (her gece)'],
        'visits-judge' => ['Robot elemesi', 'Ziyaretlerin insan mı robot mu olduğuna bakar, robotları trafikten çıkarır (her dakika)'],
        'dropped-visitors-prune' => ['Düşürülen ziyaretçi temizliği', 'Trafikten düşürülüp 30 günü geçenleri kalıcı siler (her gece)'],
        'auth:clear-resets' => ['Şifre sıfırlama temizliği', 'Eski şifre sıfırlama kayıtlarını siler (saat başı)'],
        'scheduler-heartbeat' => ['Nabız', 'Zamanlayıcının çalıştığını gösterir (her dakika)'],
        'passport-keys' => ['Claude bağlantı anahtarı', 'Claude bağlantısının anahtarlarını kontrol eder (her dakika)'],
    ];

    /** @var array<string, float> başlayan görevlerin başlangıç anı (süre hesabı) */
    private static array $started = [];

    public static function register(): void
    {
        Events::listen(ScheduledTaskStarting::class, fn ($e) => self::$started[self::key($e->task)] = microtime(true));
        Events::listen(ScheduledTaskSkipped::class, fn ($e) => self::write($e->task, 'skipped'));
        Events::listen(ScheduledTaskFinished::class, function ($e) {
            // Arka planda çalışan görev burada yalnızca başlatıldı; sonucu ScheduledBackgroundTaskFinished'de
            $failed = !$e->task->runInBackground && $e->task->exitCode !== null && $e->task->exitCode !== 0;
            self::write($e->task, 'runs', $failed ? self::lastLine($e->task) ?: __('Çıkış kodu :code', ['code' => $e->task->exitCode]) : null, $e->task->runInBackground ? null : self::lastLine($e->task));
        });
        Events::listen(ScheduledTaskFailed::class, fn ($e) => self::write($e->task, 'runs', Str::limit(trim(strtok($e->exception->getMessage(), "\n")), 480) ?: class_basename($e->exception)));
        Events::listen(ScheduledBackgroundTaskFinished::class, function ($e) {
            $failed = $e->task->exitCode !== null && $e->task->exitCode !== 0;
            self::write($e->task, null, $failed ? (self::lastLine($e->task) ?: __('Çıkış kodu :code', ['code' => $e->task->exitCode])) : null, self::lastLine($e->task));
        });
    }

    /** Görevin kısa adı: closure'da ->name(), komutta "artisan" sonrası ilk kelime (pinterest:send) */
    public static function key(Event $event): string
    {
        if ($event instanceof CallbackEvent || blank($event->command)) {
            return Str::limit((string) ($event->description ?: 'closure'), 110, '');
        }
        $command = preg_replace('/^.*?artisan[\'"]?\s+/', '', (string) $event->command);

        return Str::limit(trim(strtok(trim($command, '\'" '), ' '), '\'"'), 110, '');
    }

    public static function label(string $task): string
    {
        return self::LABELS[$task][0] ?? $task;
    }

    public static function hint(string $task): ?string
    {
        return self::LABELS[$task][1] ?? null;
    }

    /**
     * @param  'runs'|'skipped'|null  $counter  null: yalnızca sonucu güncelle (arka plan görevinin bitişi)
     */
    private static function write(Event $event, ?string $counter, ?string $error = null, ?string $output = null): void
    {
        try {
            $task = self::key($event);
            $now = now();
            $ms = isset(self::$started[$task]) ? (int) round((microtime(true) - self::$started[$task]) * 1000) : null;
            unset(self::$started[$task]);

            $row = ['date' => $now->toDateString(), 'task' => $task, 'runs' => 0, 'skipped' => 0, 'failed' => 0, 'first_at' => $now, 'last_at' => $now];
            $update = [];
            if ($counter) {
                $row[$counter] = 1;
                $update[$counter] = DB::raw("$counter + 1");
                $update['last_at'] = $now;
            }
            if ($error !== null) {
                $row['failed'] = 1;
                $row['last_error'] = Str::limit($error, 490);
                $update['failed'] = DB::raw('failed + 1');
                $update['last_error'] = $row['last_error'];
            }
            if ($counter === 'runs' && $ms !== null && !$event->runInBackground) {
                $row['last_ms'] = $update['last_ms'] = $ms;
            }
            if (filled($output)) {
                $row['last_output'] = $update['last_output'] = Str::limit($output, 490);
            }
            if ($update) {
                DB::table('cron_runs')->upsert([$row], ['date', 'task'], $update);
            }
        } catch (\Throwable $e) {
            report($e);
        }
    }

    /** Görevin çıktı dosyasındaki son anlamlı satır (routes/console.php: storeOutput) */
    private static function lastLine(Event $event): ?string
    {
        $file = $event->output;
        if (!$file || $file === $event->getDefaultOutput() || !is_file($file) || filesize($file) === 0) {
            return null;
        }
        $handle = fopen($file, 'r');
        fseek($handle, max(0, filesize($file) - 4000));
        $tail = (string) fread($handle, 4000);
        fclose($handle);
        $lines = array_values(array_filter(array_map(fn ($l) => trim(preg_replace('/\e\[[\d;]*m/', '', $l)), explode("\n", $tail))));

        return $lines ? Str::limit(end($lines), 490) : null;
    }

    /** Zamanlayıcıdaki görevlerin listesi (nabız her dakika kaydeder; panel web isteğinde zamanlayıcıyı göremez) */
    public static function rememberSchedule(iterable $events): void
    {
        $list = [];
        foreach ($events as $event) {
            $list[self::key($event)] = ['expression' => $event->expression, 'timezone' => (string) ($event->timezone ?: config('app.timezone'))];
        }
        Cache::forever('scheduler:manifest', $list);
    }

    /** @return array<string, array{expression: string, timezone: string}> */
    public static function schedule(): array
    {
        return Cache::get('scheduler:manifest', []);
    }

    /** O gün (bugünse şu ana kadar) görevin kaç kez çalışması gerekirdi */
    public static function expected(string $expression, string $timezone, Carbon $day, ?Carbon $from = null): int
    {
        $start = $day->copy()->startOfDay();
        // Kaydın başladığı gün: o saatten önceki çalışmalar beklenmez
        if ($from && $from->greaterThan($start)) {
            $start = $from->copy()->startOfMinute();
        }
        $end = $day->isToday() ? now() : $day->copy()->endOfDay();
        if ($expression === '* * * * *') {
            return max(0, (int) floor($start->diffInMinutes($end)) + ($day->isToday() ? 0 : 1));
        }
        try {
            $cron = new CronExpression($expression);
            $count = 0;
            $at = $start->copy()->setTimezone($timezone);
            for ($i = 0; $i < 1500; $i++) {
                $next = Carbon::instance($cron->getNextRunDate($at, 0, $i === 0, $timezone));
                if ($next->greaterThan($end)) {
                    break;
                }
                $count++;
                $at = $next;
            }

            return $count;
        } catch (\Throwable) {
            return 0;
        }
    }
}
