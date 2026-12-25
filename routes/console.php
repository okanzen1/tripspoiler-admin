<?php

use App\Support\ServerLoad;
use Illuminate\Support\Facades\Schedule;

// 2026-12-25 İŞLEMCİ ACİLİ: Hostinger hesabın işlemcisi %92–100'de kalınca LiteSpeed sitedeki HERKESE "Bot Verification"
// sayfası gösterdi. En ağırları: panel:refresh-counters (her dakika 27 bin kaydı baştan tarıyordu, artık artımlı ve 5 dk'da bir),
// translations:repair --sweep (10 dk'da bir tam tarama → saatte bir artımlı + gece tam), iki ayrı sayfa ısıtıcı (panelinki
// kapandı, sitenin page-cache:warm'ı 30 dk'da bir küçük bütçeyle). Ağır işler sunucu yoğunken o tur atlanır (App\Support\ServerLoad).

// Hiçbir kayda bağlı olmayan resim dosyalarını her gece temizle (canlıda cron: * * * * * php artisan schedule:run)
Schedule::command('media:prune')->dailyAt('04:00')->withoutOverlapping();
// Dosyası olmayan resim kayıtlarını boşalt (site boş kutu yerine varsayılan resmi gösterir)
Schedule::command('media:clear-missing')->dailyAt('04:15')->withoutOverlapping();
// Resim klasörünün tam yolu siteye bildirilir (ortak veritabanı, Setting media_disk_root): site kendi media:link
// komutuyla tripspoiler.com/media → bu klasör bağlantısını kurar, resimler ana alan adından da açılır (Google Görseller)
Schedule::command('media:beacon')->hourlyAt(41)->withoutOverlapping(5);

// Eski kayıtları sil: işlem kayıtları 1 yıl, ziyaret ve partner tıklamaları 6 ay, yardım talepleri 12 ay (modellerin prunable())
Schedule::command('model:prune', ['--model' => [\App\Models\ActivityLog::class, \App\Models\Visit::class, \App\Models\AffiliateClick::class, \App\Models\PageClick::class, \App\Models\HelpRequest::class, \App\Models\ShopRequest::class]])->dailyAt('04:30');
// Şifre sıfırlama kayıtları (e-posta içerir) bir saatten fazla tutulmaz
Schedule::command('auth:clear-resets')->hourly();


// Nabız: zamanlayıcı (cron) her dakika çalışıyor mu? Yönetim › Arka plan işleri bunu gösterir
// Görev listesi de saklanır: Yönetim › Günlük rapor "kaç kez çalışmalıydı"yı buradan hesaplar (App\Support\CronRuns)
Schedule::call(function () {
    \Illuminate\Support\Facades\Cache::forever('scheduler:last_run', now()->timestamp);
    \App\Support\CronRuns::rememberSchedule(app(\Illuminate\Console\Scheduling\Schedule::class)->events());
})->everyMinute()->name('scheduler-heartbeat');
// Menüdeki E-posta rozeti: okunmamış sayısı 5 dakikada bir (sayfaya girmeden de doğru görünsün)
Schedule::command('mailbox:check')->everyFiveMinutes()->withoutOverlapping();

// Claude bağlantısının (OAuth, routes/ai.php) şifreleme anahtarları: güvenlik için git'e gönderilmez; sunucuda yoksa
// zamanlayıcı bir kez oluşturur (yoksa /mcp "Server Error" verir ve Claude bağlanamaz)
Schedule::call(function () {
    if (!file_exists(storage_path('oauth-private.key')) || !file_exists(storage_path('oauth-public.key'))) {
        \Illuminate\Support\Facades\Artisan::call('passport:keys', ['--force' => true]);
    }
    // 13 Kasım 2026'daki bağlantı denemesinden kalan zararsız "probe" kaydı
    \Illuminate\Support\Facades\DB::table('oauth_clients')->where('name', 'probe')->where('redirect_uris', 'like', '%example.invalid%')->delete();
})->everyMinute()->name('passport-keys')->withoutOverlapping();

// Popülerlik: aktivitelerin Wikipedia ilgisi (son 30 gün okunma) her gece güncellenir; site her şehrin en ilgi göreni öne çıkarır
Schedule::command('wiki:refresh')->dailyAt('05:00')->withoutOverlapping();

// Pinterest: yayındaki bloglar sırayla, günde en fazla Yönetim › Pinterest'teki sayı (09–21 arası saat başı, güne yayılır)
Schedule::command('pinterest:send')->hourlyAt(7)->withoutOverlapping(10);

// Tumblr: yayındaki bloglar sırayla, günde en fazla Yönetim › Tumblr'daki sayı (10–20 arası saat başı, güne yayılır)
Schedule::command('tumblr:send')->hourlyAt(17)->withoutOverlapping(10);

// Paylaşım kanalları (Bluesky, Mastodon, Telegram, Facebook sayfası, Threads): bağlı olanlara sıradakiler, günlük sayıyla
Schedule::command('channels:send')->hourlyAt(27)->withoutOverlapping(15);

// IndexNow: site haritasındaki yeni / değişen sayfalar saatte bir Bing, Yandex… arama motorlarına bildirilir
Schedule::command('indexnow:sync')->hourlyAt(37)->withoutOverlapping(15)->skip(fn () => ServerLoad::busy('indexnow:sync'));

// Instagram: sitedeki Instagram kutusunun profil sayıları ve son paylaşımları saatte bir (bağlı değilse hemen biter)
Schedule::command('instagram:sync')->hourlyAt(23)->withoutOverlapping(15);

// Sosyal medya: saati gelen planlı paylaşımlar Instagram / TikTok'a gider (Metricool yerine; bağlı platform yoksa hemen biter)
Schedule::command('social:publish')->everyMinute()->withoutOverlapping(10)->runInBackground();

// Tatil Takvimi: resmi tatiller ve uzun hafta sonları haftada bir (bu yıl + gelecek yıl; App\Services\Holidays).
// Son güncelleme 7 günden eskiyse (ya da hiç yapılmadıysa) çalışır; yalnızca yeni tatil adları çevrilir.
// Panelde "Şimdi güncelle"ye basılınca (holidays_force) 5 dk içinde başlar. Ayrı süreçte çalışır (runInBackground):
// çeviri molalarıyla ~1 saat sürer, diğer görevleri ve çeviri sırasını bekletmez.
Schedule::command('holidays:sync')->everyFiveMinutes()->withoutOverlapping(180)->runInBackground()
    ->when(fn () => \Illuminate\Support\Facades\Schema::hasTable('public_holidays') && !\App\Services\Holidays::running()
        && (\App\Models\Setting::get('holidays_force') || (\App\Services\Holidays::last()['at'] ?? 0) < now()->subDays(7)->timestamp));
// Çevirisi yarım kalan tatil adları (sunucu işi kestiyse, Google cevap vermediyse) bir ay beklemesin: saatte bir tamamlanır
Schedule::command('holidays:sync --names')->hourlyAt(57)->withoutOverlapping(180)->runInBackground()
    ->when(fn () => \Illuminate\Support\Facades\Schema::hasTable('holiday_names') && !\App\Services\Holidays::running()
        && \Illuminate\Support\Facades\DB::table('holiday_names')->where(fn ($q) => $q->whereNull('translations')->orWhere('translations', 'not like', '%"zh"%'))->exists())
    ->skip(fn () => ServerLoad::busy('holidays:sync'));

// Search Console: son 28 günün Google verisi her sabah panele çekilir (Google verisi 2–3 gün geriden gelir)
Schedule::command('gsc:sync')->dailyAt('07:10')->withoutOverlapping(30);

// Panel bildirimleri: siteden gelen yardım talebi, yorum, abone ve başarısız işler (dakikada bir); 90 günden eski bildirimler silinir
// Mağaza aracı maili: yeni talepler satıcıya, "[MG-…]" cevapları karşı tarafa (App\Services\Shop\ShopRelay)
Schedule::command('shop:relay')->everyMinute()->withoutOverlapping(5)->runInBackground();
Schedule::command('notify:scan')->everyMinute()->withoutOverlapping(5)->runInBackground();
Schedule::call(fn () => \Illuminate\Support\Facades\DB::table('notifications')->where('created_at', '<', now()->subDays(90))->delete())->dailyAt('04:45')->name('notifications-prune');

// Menüdeki "çevirisi eksik" / "SEO'su eksik" sayıları: bir kayıt değiştiyse arka planda yeniden hesaplanır (panel beklemez).
// 5 dk'da bir ve ARTIMLI: yalnızca son hesaplamadan sonra değişen kayıtlar (App\Support\TranslationTodo::refresh); SEO listesi en fazla 10 dk'da bir
Schedule::command('panel:refresh-counters')->everyFiveMinutes()->withoutOverlapping(10)->runInBackground();

// İlişkiler: blog ↔ aktivite ↔ yer arasındaki eksik bağlar (App\Console\Commands\RelationsFill). İlk çalışmada hepsi,
// sonra saatte bir yalnızca yeni / değişen kayıtlar; hiçbir bağ silinmez
Schedule::command('relations:fill')->hourlyAt(43)->withoutOverlapping(30)->skip(fn () => ServerLoad::busy('relations:fill'));

// Site hızı: arka plan işlerinin (toplu çeviri…) değişikliklerini 30 dk'da bir toplu yansıtır (App\Console\Commands\SiteCacheRefresh).
// Sayfaları önceden hazırlama artık YALNIZCA sitenin page-cache:warm'ında (5 ve 35. dakikalar); ikisi aynı sayfaları iki kez hazırlıyordu.
// Eskiden 10 dk'da bir: toplu çeviri sürekli kayıt kaydettiği için sitedeki bütün hazır sayfalar 10 dk'da bir eskiyordu.
Schedule::command('site:cache-refresh')->cron('0,30 * * * *')->withoutOverlapping(15)->runInBackground()
    ->skip(fn () => ServerLoad::busy('site:cache-refresh'));

// Sıradaki işler (panelden tek kayıt "Çevir", e-posta…): her dakika işlenir, sırada iş yoksa hemen biter.
// Paylaşımlı sunucuda sürekli çalışan kuyruk işçisi olmadığı için (cron: * * * * * php artisan schedule:run)
// EN SONDA: uzun bir çeviri dakikalarca sürebilir; zamanlayıcı işleri sırayla çalıştırdığı için yukarıdakiler
// (nabız, gece işleri) onu beklemeden önce çalışır. Önceki işçi sürerken yenisi başlamaz (withoutOverlapping).
// Kilit en fazla 20 dk: işçi sunucu tarafından yarıda öldürülürse kilit 24 saat kalıp sırayı dondurmasın
// Sıralar öncelikle: tek kayıt çevirisi (high) → diğer işler → toplu çevirinin yarım kalan kaydı → toplu çeviri (App\Support\Queues)
// 2026-12-25: 2 dakikada bir, en fazla 30 sn; panelden basılan tek kayıt çevirisi (high) bekliyorsa her dakika.
// Sunucu yoğunken toplu çevirinin eski işleri (bulk) alınmaz, yalnızca high + default.
Schedule::command('queue:work --queue=' . (ServerLoad::high() ? \App\Support\Queues::HIGH . ',' . \App\Support\Queues::DEFAULT : \App\Support\Queues::worker()) . ' --stop-when-empty --max-time=30 --tries=3')
    ->everyMinute()->withoutOverlapping(20)
    ->when(fn () => now()->minute % 2 === 0 || rescue(fn () => \Illuminate\Support\Facades\DB::table('jobs')->where('queue', \App\Support\Queues::HIGH)->whereNull('reserved_at')->exists(), false, false));

// Çeviri sırası (App\Support\TranslationQueue: kayıt başına TEK satır, sıra boyu hiçbir zaman kayıt sayısını geçmez).
// 2 dakikada bir en fazla 30 sn yeni dil başlatılır (2026-12-25: eskiden her dakika 40 sn), tek süreç; sunucu yoğunsa o tur
// atlanır. Google "çok istek" derse devre kesici 5–60 dk bekletir. Panelden basılan tek kayıt çevirisi (high) bekliyorsa önce o (queue:work) biter.
Schedule::command('translations:work --max-time=30')->everyTwoMinutes()->withoutOverlapping(10)
    ->skip(fn () => ServerLoad::busy('translations:work'));
// Tarama: sitenin kuralına göre çevirisi eksik / yarım her kayıt sırada mı; unutulan kalmasın. Saatte bir ARTIMLI (yalnızca
// son taramadan sonra değişen kayıtlar), günde bir kez gece 04:20'de baştan (komut kendisi karar verir; 2026-12-25: eskiden
// 10 dk'da bir baştan, çok ağırdı). "Olmadı" satırları yalnızca İngilizce değişince ya da 1 gün sonra bir kez daha denenir
Schedule::command('translations:repair --sweep')->hourlyAt(20)->withoutOverlapping(30)
    ->skip(fn () => ServerLoad::busy('translations:repair'));

// Ziyaretler insan mı robot mu (App\Services\VisitJudge): yeni ve son 24 saatteki kayıtlar; robotlar sayılmaz, silinmez
Schedule::call(fn () => \App\Services\VisitJudge::run())->everyMinute()->name('visits-judge')->withoutOverlapping(5);

// Günlük rapor: 1 yıldan eski görev kayıtları silinir
// Trafikten düşürülen ziyaretçiler 30 gün geri alınabilir, sonra silinir
Schedule::call(fn () => \App\Support\AnalyticsIps::pruneDropped())->dailyAt('04:55')->name('dropped-visitors-prune');
// Yapay zekâ tarayıcı sayaçları (günlük toplam satırlar) 180 gün saklanır (App\Services\AiVisibility::KEEP_DAYS)
Schedule::call(fn () => \Illuminate\Support\Facades\Schema::hasTable('ai_crawler_hits')
    && \Illuminate\Support\Facades\DB::table('ai_crawler_hits')->where('date', '<', now()->subDays(\App\Services\AiVisibility::KEEP_DAYS)->toDateString())->delete())
    ->dailyAt('04:40')->name('ai-crawler-hits-prune');
// Gömülü araç kullanımı (günlük toplam satırlar, site yazar) 400 gün saklanır (App\Services\EmbedUsageStats::KEEP_DAYS); site listesi kalır
Schedule::call(fn () => \App\Services\EmbedUsageStats::ready()
    && \Illuminate\Support\Facades\DB::table('embed_usage_daily')->where('date', '<', now()->subDays(\App\Services\EmbedUsageStats::KEEP_DAYS)->toDateString())->delete())
    ->dailyAt('04:42')->name('embed-usage-prune');
// Robot ziyaretleri (site yazar, bots:aggregate): günlük satırlar 180 gün, saatlik grafik 30 gün saklanır (App\Services\BotTrafficStats)
Schedule::call(function () {
    if (\Illuminate\Support\Facades\Schema::hasTable('bot_hits')) {
        \Illuminate\Support\Facades\DB::table('bot_hits')->where('date', '<', now(\App\Services\Analytics::TIMEZONE)->subDays(\App\Services\BotTrafficStats::KEEP_DAYS)->toDateString())->delete();
        \Illuminate\Support\Facades\DB::table('bot_hits_hourly')->where('hour', '<', now(\App\Services\Analytics::TIMEZONE)->subDays(\App\Services\BotTrafficStats::HOURLY_KEEP_DAYS)->startOfDay()->format('Y-m-d H:i:s'))->delete();
    }
})->dailyAt('04:44')->name('bot-hits-prune');
Schedule::call(fn () => \Illuminate\Support\Facades\DB::table('cron_runs')->where('date', '<', now()->subYear()->toDateString())->delete())->dailyAt('04:50')->name('cron-runs-prune');

// Günlük rapor: komut görevlerinin çıktısı saklanır, son satırı raporda "ne yaptı" olarak görünür (her çalışmada üzerine yazılır)
foreach (Schedule::events() as $event) {
    if (! $event instanceof \Illuminate\Console\Scheduling\CallbackEvent && $event->output === $event->getDefaultOutput()) {
        $event->storeOutput();
    }
}
