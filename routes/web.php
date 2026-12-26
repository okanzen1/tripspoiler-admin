<?php

use App\Http\Controllers\ActivityController;
use App\Http\Controllers\AdminAuthController;
use App\Http\Controllers\AnalyticsController;
use App\Http\Controllers\AnnouncementController;
use App\Http\Controllers\CampaignController;
use App\Http\Controllers\BlogController;
use App\Http\Controllers\BlogSectionController;
use App\Http\Controllers\BlogSubscriberController;
use App\Http\Controllers\BulkEmailController;
use App\Http\Controllers\CityController;
use App\Http\Controllers\CountryController;
use App\Http\Controllers\EditorImageController;
use App\Http\Controllers\FaqController;
use App\Http\Controllers\FeatureController;
use App\Http\Controllers\LocaleController;
use App\Http\Controllers\LocationController;
use App\Http\Controllers\MailboxController;
use App\Http\Controllers\MailTemplateController;
use App\Http\Controllers\ManagementController;
use App\Http\Controllers\PageController;
use App\Http\Controllers\PartnerController;
use App\Http\Controllers\RedirectController;
use App\Http\Controllers\ReviewController;
use App\Http\Controllers\SectionTextController;
use App\Http\Controllers\SiteSettingsController;
use App\Http\Controllers\StepController;
use App\Http\Controllers\TranslationController;
use App\Http\Controllers\UserController;
use Illuminate\Support\Facades\Route;

// Panel dili (giriş sayfasında da seçilebilir)
Route::post('/dil', [LocaleController::class, 'update'])->middleware('throttle:120,1')->name('locale.update');

Route::middleware('guest')->group(function () {
    Route::get('/login', [AdminAuthController::class, 'showLoginForm'])->name('login');
    Route::post('/login', [AdminAuthController::class, 'login'])->middleware('throttle:5,1')->name('login.submit');
});

// E-postadaki "abonelikten çık" bağlantısı: giriş gerekmez, imzalı adres
// TikTok alan adı doğrulaması: panelden yüklenen tiktokXXXX.txt sitenin kökünde (resimler bu alan adından gider)
Route::get('/{name}.txt', [\App\Http\Controllers\TikTokController::class, 'verifyFile'])->where('name', 'tiktok[A-Za-z0-9]{4,80}')->middleware('throttle:30,1')->name('tiktok.verify-file');

Route::middleware(['signed', 'throttle:20,1'])->prefix('abonelik/{subscriber}')->group(function () {
    Route::get('/iptal', [BlogSubscriberController::class, 'unsubscribe'])->name('subscribers.unsubscribe');
    Route::post('/iptal', [BlogSubscriberController::class, 'confirmUnsubscribe'])->name('subscribers.unsubscribe.confirm');
});

// Admin + editör
// ChatGPT betiği üretilen resmi buraya gönderir (imzalı adres, giriş gerekmez; bkz. ChatGptImageController)
Route::post('/chatgpt-resim/{type}/{id}', [\App\Http\Controllers\ChatGptImageController::class, 'store'])
    ->middleware(['signed', 'throttle:120,1'])->whereNumber('id')->name('chatgpt-image.store');

Route::middleware(['auth', 'role:admin,editor'])->group(function () {
    Route::get('/chatgpt-resim/{type}/{id}/durum', [\App\Http\Controllers\ChatGptImageController::class, 'status'])->whereNumber('id')->name('chatgpt-image.status');
    Route::post('/hizli-kapak/{type}/{id}', [\App\Http\Controllers\ChatGptImageController::class, 'manual'])->whereNumber('id')->name('quick-cover.store');
    Route::get('/', [AnalyticsController::class, 'index'])->name('analytics.index');
    Route::get('/analitik/canli', [AnalyticsController::class, 'live'])->name('analytics.live');
    Route::get('/analitik/sicaklik-haritasi', [AnalyticsController::class, 'heatmap'])->name('analytics.heatmap');
    Route::get('/analitik/ziyaret/{visit}', [AnalyticsController::class, 'replay'])->whereNumber('visit')->name('analytics.replay');
    Route::post('/analitik/sayilmayan-ip', [AnalyticsController::class, 'ignoreIp'])->name('analytics.ignore-ip');
    Route::post('/analitik/trafikten-dusur', [AnalyticsController::class, 'dropVisitor'])->name('analytics.drop-visitor');
    Route::post('/analitik/trafikten-dusur/{dropped}/geri-al', [AnalyticsController::class, 'restoreVisitor'])->whereNumber('dropped')->name('analytics.restore-visitor');
    // Yapay zekâ: ChatGPT, Claude, Perplexity… tarayıcılarının okuduğu sayfalar ve asistanlardan gelen ziyaretçiler
    Route::get('/analitik/yapay-zeka', [\App\Http\Controllers\AiVisibilityController::class, 'index'])->name('ai-visibility.index');
    // Gömülü araçlar: araçlarımızı (tatil listesi, yerel saat, mesafe…) sayfasına koyan siteler ve kaynak bağlantısı kontrolü
    Route::get('/analitik/gomulu-araclar', [\App\Http\Controllers\EmbedUsageController::class, 'index'])->name('embed-usage.index');
    // Robotlar: Googlebot, GPTBot, facebookexternalhit… hangi sayfaları okuyor; trafiğe eklenmez (App\Services\BotTrafficStats)
    Route::get('/analitik/robotlar', [\App\Http\Controllers\BotTrafficController::class, 'index'])->name('bot-traffic.index');
    Route::post('/analitik/gomulu-araclar/kontrol', [\App\Http\Controllers\EmbedUsageController::class, 'check'])->name('embed-usage.check');
    // İçerik performansı: blog / aktivite / yer / şehir sayfaları tek tek
    Route::get('/analitik/icerik', [\App\Http\Controllers\ContentStatsController::class, 'index'])->name('content-stats.index');
    Route::get('/analitik/icerik/ara', [\App\Http\Controllers\ContentStatsController::class, 'search'])->name('content-stats.search');
    Route::get('/analitik/icerik/{type}/{id}', [\App\Http\Controllers\ContentStatsController::class, 'show'])->whereIn('type', ['blog', 'activity', 'attraction', 'city'])->whereNumber('id')->name('content-stats.show');
    Route::get('/analitik/ziyaretci/{who}', [AnalyticsController::class, 'visitor'])->where('who', '[A-Za-z0-9:.%_-]+')->name('analytics.visitor');
    Route::post('/logout', [AdminAuthController::class, 'logout'])->name('logout');
    // Bir kaydı (aktivite, blog, SSS, sayfa) diğer dillere çevir
    Route::get('/ceviri/{type}/{id}/{locale}', [TranslationController::class, 'edit'])->whereNumber('id')->name('translations.edit');
    Route::put('/ceviri/{type}/{id}/{locale}', [TranslationController::class, 'update'])->whereNumber('id')->name('translations.update');
    Route::get('/ceviri-durum', [TranslationController::class, 'jobs'])->name('translations.jobs');

    // Üst çubuktaki sayılar (yayındaki içerik + bugünün ziyaretçi/tıklama); sayfa açıkken 30 sn'de bir okunur
    Route::get('/ust-cubuk-sayilar', fn () => response()->json(\App\Support\HeaderStats::all()))->name('header-stats');

    // Bildirimler (sağ üstteki zil): okundu bilgisi kişiye özel
    Route::controller(\App\Http\Controllers\NotificationController::class)->prefix('bildirimler')->name('notifications.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/ozet', 'summary')->name('summary');
        Route::post('/tumu-okundu', 'readAll')->name('read-all');
        Route::delete('/okunanlar', 'clearRead')->name('clear-read');
        Route::get('/{id}/ac', 'open')->name('open');
        Route::post('/{id}/okundu', 'read')->name('read');
    });
    Route::post('/ceviri/{type}/{id}', [TranslationController::class, 'translate'])->whereNumber('id')->middleware('throttle:20,1')->name('translations.translate');
    Route::post('/editor-gorseli', [EditorImageController::class, 'store'])->middleware('throttle:60,1')->name('editor-images.store');

    // E-posta (info@tripspoiler.com) — sadece yönetici; editör göremez
    Route::middleware('role:admin')->group(function () {
        Route::controller(MailboxController::class)->prefix('e-posta')->name('mailbox.')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('/oku', 'show')->name('show');
            Route::get('/govde', 'body')->name('body');
            Route::get('/ek', 'attachment')->name('attachment');
            Route::get('/yaz', 'compose')->name('compose');
            Route::post('/gonder', 'send')->name('send');
            Route::patch('/okundu', 'seen')->name('seen');
            Route::patch('/tumu-okundu', 'seenAll')->name('seen-all');
            Route::patch('/yildiz', 'flag')->name('flag');
            Route::post('/tasi', 'move')->name('move');
            Route::delete('/sil', 'destroy')->name('destroy');
        });

        Route::get('/e-posta/toplu', [BulkEmailController::class, 'create'])->name('mailbox.bulk.create');
        Route::post('/e-posta/toplu', [BulkEmailController::class, 'store'])->name('mailbox.bulk.store');

        Route::controller(MailTemplateController::class)->prefix('e-posta/hazir-yanitlar')->name('mailbox.templates.')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::post('/', 'store')->name('store');
            Route::put('/imza', 'updateSignature')->name('signature');
            Route::put('/{mailTemplate}', 'update')->name('update');
            Route::delete('/{mailTemplate}', 'destroy')->name('destroy');
        });
    });

    // Aktiviteler
    Route::resource('aktiviteler', ActivityController::class)
        ->except('show')
        ->names('activities')
        ->parameters(['aktiviteler' => 'activity']);
    Route::patch('/aktiviteler-siralama', [ActivityController::class, 'reorder'])->name('activities.reorder');
    Route::patch('/aktiviteler/{activity}/durum', [ActivityController::class, 'toggle'])->name('activities.toggle');
    Route::patch('/aktiviteler/{activity}/populer', [ActivityController::class, 'togglePopular'])->name('activities.popular');
    // Oteller: şehir şehir bağlantılar ve tıklamalar (admin + editör); firmalar ve açma/kapama Yönetim'de, sadece admin
    Route::get('/oteller', [\App\Http\Controllers\HotelController::class, 'index'])->name('hotels.index');
    Route::get('/oteller/genel', [\App\Http\Controllers\HotelController::class, 'general'])->name('hotels.general');
    Route::post('/oteller/genel/fotograf', [\App\Http\Controllers\HotelController::class, 'photo'])->name('hotels.general-photo');
    Route::delete('/oteller/genel/fotograf', [\App\Http\Controllers\HotelController::class, 'removePhoto'])->name('hotels.general-photo.destroy');
    Route::controller(\App\Http\Controllers\HotelController::class)->prefix('/oteller/{city}')->whereNumber('city')->name('hotels.')->group(function () {
        Route::get('/', 'show')->name('show');
        Route::patch('/gizle', 'hide')->name('hide');
        Route::patch('/one-al', 'feature')->name('feature');
        Route::post('/fotograf', 'photo')->name('photo');
        Route::delete('/fotograf', 'removePhoto')->name('photo.destroy');
    });

    // Ürünler (sitede /shop) ve kategorileri: aktiviteler gibi admin + editör. Mağazalar Yönetim'de, sadece admin
    Route::resource('magaza/urunler', \App\Http\Controllers\ShopProductController::class)
        ->except('show')->names('shop-products')->parameters(['urunler' => 'product']);
    Route::patch('/magaza/urunler-siralama', [\App\Http\Controllers\ShopProductController::class, 'reorder'])->name('shop-products.reorder');
    Route::patch('/magaza/urunler/{product}/durum', [\App\Http\Controllers\ShopProductController::class, 'toggle'])->name('shop-products.toggle');
    Route::patch('/magaza/urunler/{product}/one-cikan', [\App\Http\Controllers\ShopProductController::class, 'toggleFeatured'])->name('shop-products.featured');
    Route::resource('magaza/kategoriler', \App\Http\Controllers\ShopCategoryController::class)
        ->except('show')->names('shop-categories')->parameters(['kategoriler' => 'category']);
    Route::patch('/magaza/kategoriler-siralama', [\App\Http\Controllers\ShopCategoryController::class, 'reorder'])->name('shop-categories.reorder');
    Route::patch('/magaza/kategoriler/{category}/durum', [\App\Http\Controllers\ShopCategoryController::class, 'toggle'])->name('shop-categories.toggle');

    // Partner bağlantıları: aktivite listesinin sonundaki "Aradığını bulamadın mı?" kartları
    Route::resource('partner-baglantilari', \App\Http\Controllers\PartnerLinkController::class)
        ->except('show')->names('partner-links')->parameters(['partner-baglantilari' => 'partnerLink']);
    Route::patch('/partner-baglantilari/{partnerLink}/durum', [\App\Http\Controllers\PartnerLinkController::class, 'toggle'])->name('partner-links.toggle');
    Route::patch('/partner-baglantilari/{partnerLink}/sira', [\App\Http\Controllers\PartnerLinkController::class, 'move'])->name('partner-links.move');

    // Blog
    // Şehir rehberi: alanlar (sabit adresler {city}'den önce) ve şehir başına içerik
    Route::controller(\App\Http\Controllers\CityGuideTopicController::class)->prefix('sehir-rehberi/alanlar')->name('city-guide-topics.')->group(function () {
        Route::get('/yeni', 'create')->name('create');
        Route::post('/', 'store')->name('store');
        Route::get('/{topic}/duzenle', 'edit')->name('edit');
        Route::put('/{topic}', 'update')->name('update');
        Route::delete('/{topic}', 'destroy')->name('destroy');
    });
    Route::controller(\App\Http\Controllers\CityGuideController::class)->prefix('sehir-rehberi')->name('city-guides.')->group(function () {
        Route::get('/', 'index')->name('index');
        // Hazır rehber yapıştır (Claude / ChatGPT HTML'i → bir ya da birkaç şehrin girişi + alanları)
        Route::get('/yapistir', 'importForm')->name('import');
        Route::post('/yapistir', 'import')->name('import.store');
        Route::get('/{city}', 'show')->name('show');
        Route::put('/{city}/giris', 'updateIntro')->name('intro');
        Route::put('/{city}/bilgiler', 'updateFacts')->name('facts');
        Route::patch('/{city}/sira', 'order')->name('order');
        Route::get('/{city}/alan/{section}', 'editSection')->name('sections.edit');
        Route::put('/{city}/alan/{section}', 'updateSection')->name('sections.update');
        Route::post('/{city}/alan/{section}/resim', 'updateSectionImage')->name('sections.image'); // listeden hızlı kapak (ChatGPT yapıştır)
    });

    // Hazır yazı yapıştır (Claude / ChatGPT HTML'i → taslak yazı)
    Route::get('/blog/yapistir', [BlogController::class, 'importForm'])->name('blogs.import');
    Route::post('/blog/yapistir', [BlogController::class, 'import'])->name('blogs.import.store');
    Route::resource('blog', BlogController::class)
        ->except('show')
        ->names('blogs')
        ->parameters(['blog' => 'blog']);
    Route::get('/blog-siralama', [BlogController::class, 'order'])->name('blogs.order');
    Route::patch('/blog-siralama', [BlogController::class, 'saveOrder'])->name('blogs.order.save');
    Route::patch('/blog-liste-siralama', [BlogController::class, 'reorder'])->name('blogs.reorder');
    Route::patch('/blog-tumunu-yayina-al', [BlogController::class, 'publishAll'])->name('blogs.publish-all');
    Route::patch('/blog-resimlileri-yayina-al', [BlogController::class, 'publishWithCover'])->name('blogs.publish-with-cover');
    Route::patch('/aktivite-resmi-tamamlananlari-yayina-al', [\App\Http\Controllers\ActivityController::class, 'publishReady'])->name('activities.publish-ready');
    Route::patch('/blog/{blog}/durum', [BlogController::class, 'toggle'])->name('blogs.toggle');
    Route::patch('/blog/{blog}/yonlendirmeyi-kaldir', [BlogController::class, 'unretire'])->name('blogs.unretire'); // arşiv yazıyı onayla yayına al
    Route::post('/blog/{blog}/kapak', [BlogController::class, 'cover'])->name('blogs.cover'); // listeden hızlı kapak (ChatGPT yapıştır)

    // Sıkça sorulan sorular
    Route::resource('sss', FaqController::class)
        ->except('show')
        ->names('faqs')
        ->parameters(['sss' => 'faq']);
    Route::patch('/sss-siralama', [FaqController::class, 'reorder'])->name('faqs.reorder');
    Route::get('/sss-yazilari', [\App\Http\Controllers\FaqTextController::class, 'edit'])->name('faqs.texts');
    Route::put('/sss-yazilari', [\App\Http\Controllers\FaqTextController::class, 'update'])->name('faqs.texts.update');
    Route::patch('/sss/{faq}/durum', [FaqController::class, 'toggle'])->name('faqs.toggle');

    // Kart sayfalarının sürükle-bırak sırası (Yönetim, Site ayarları)
    Route::patch('/kart-sirasi', [ManagementController::class, 'order'])->name('cards.order');

    // Anasayfa bölümlerinin yazıları (TripSpoiler nedir, Sosyal medya, Yorumlar)
    Route::get('/bolum-yazilari', [SectionTextController::class, 'index'])->name('section-texts.index');
    Route::get('/bolum-yazilari/{key}', [SectionTextController::class, 'edit'])->whereIn('key', array_keys(SectionTextController::SECTIONS))->name('section-texts.edit');
    Route::put('/bolum-yazilari/{key}', [SectionTextController::class, 'update'])->whereIn('key', array_keys(SectionTextController::SECTIONS))->name('section-texts.update');

    // Anasayfadaki blog bölümü
    Route::get('/blog-bolumu', [BlogSectionController::class, 'index'])->name('blog-section.index');
    Route::put('/blog-bolumu', [BlogSectionController::class, 'update'])->name('blog-section.update');

    // Anasayfadaki "Nasıl çalışır" bölümü
    Route::get('/nasil-calisir', [StepController::class, 'index'])->name('steps.index');
    Route::put('/nasil-calisir/yazilar', [StepController::class, 'updateSection'])->name('steps.section');
    Route::get('/nasil-calisir/adim/yeni', [StepController::class, 'create'])->name('steps.create');
    Route::post('/nasil-calisir/adim', [StepController::class, 'store'])->name('steps.store');
    Route::get('/nasil-calisir/adim/{step}/duzenle', [StepController::class, 'edit'])->name('steps.edit');
    Route::put('/nasil-calisir/adim/{step}', [StepController::class, 'update'])->name('steps.update');
    Route::delete('/nasil-calisir/adim/{step}', [StepController::class, 'destroy'])->name('steps.destroy');
    Route::patch('/nasil-calisir/adim/{step}/durum', [StepController::class, 'toggle'])->name('steps.toggle');
    Route::patch('/nasil-calisir/adim/{step}/sira', [StepController::class, 'move'])->name('steps.move');

    // Anasayfadaki özellik kartları
    Route::resource('ozellik-kartlari', FeatureController::class)
        ->except('show')
        ->names('features')
        ->parameters(['ozellik-kartlari' => 'feature']);
    Route::patch('/ozellik-kartlari/{feature}/durum', [FeatureController::class, 'toggle'])->name('features.toggle');
    Route::patch('/ozellik-kartlari/{feature}/sira', [FeatureController::class, 'move'])->name('features.move');

    // Sitenin üstündeki kayan duyuru şeridi
    Route::resource('duyurular', AnnouncementController::class)
        ->except('show')
        ->names('announcements')
        ->parameters(['duyurular' => 'announcement']);
    Route::patch('/duyurular/{announcement}/durum', [AnnouncementController::class, 'toggle'])->name('announcements.toggle');

    // Yer sayfaları (sitede /attractions/{slug}): biletler, ziyaret bilgileri, SSS
    Route::resource('yerler', \App\Http\Controllers\AttractionController::class)
        ->except('show')
        ->names('attractions')
        ->parameters(['yerler' => 'attraction']);
    Route::patch('/yerler/{attraction}/yayin', [\App\Http\Controllers\AttractionController::class, 'toggle'])->name('attractions.toggle');

    // Kampanyalar / indirim kodları (sitede /campaigns)
    Route::resource('kampanyalar', CampaignController::class)
        ->except('show')
        ->names('campaigns')
        ->parameters(['kampanyalar' => 'campaign']);
    Route::patch('/kampanyalar/{campaign}/durum', [CampaignController::class, 'toggle'])->name('campaigns.toggle');

    // Yorumlar
    Route::resource('yorumlar', ReviewController::class)
        ->except('show')
        ->names('reviews')
        ->parameters(['yorumlar' => 'review']);
    Route::patch('/yorumlar/{review}/onay', [ReviewController::class, 'toggle'])->name('reviews.toggle');

    // Yardım talepleri (sitedeki "Plan your trip" formu)
    Route::get('/yardim-talepleri', [\App\Http\Controllers\HelpRequestController::class, 'index'])->name('help-requests.index');
    Route::get('/yardim-talepleri/{helpRequest}', [\App\Http\Controllers\HelpRequestController::class, 'show'])->name('help-requests.show');
    Route::patch('/yardim-talepleri/{helpRequest}', [\App\Http\Controllers\HelpRequestController::class, 'update'])->name('help-requests.update');
    Route::delete('/yardim-talepleri/{helpRequest}', [\App\Http\Controllers\HelpRequestController::class, 'destroy'])->name('help-requests.destroy');

    // Ürün talepleri (ürün sayfasındaki form)
    Route::get('/magaza-talepleri', [\App\Http\Controllers\ShopRequestController::class, 'index'])->name('shop-requests.index');
    Route::get('/magaza-talepleri/{shopRequest}', [\App\Http\Controllers\ShopRequestController::class, 'show'])->name('shop-requests.show');
    Route::patch('/magaza-talepleri/{shopRequest}', [\App\Http\Controllers\ShopRequestController::class, 'update'])->name('shop-requests.update');
    Route::delete('/magaza-talepleri/{shopRequest}', [\App\Http\Controllers\ShopRequestController::class, 'destroy'])->name('shop-requests.destroy');

    // Blog aboneleri
    Route::get('/blog-aboneleri', [BlogSubscriberController::class, 'index'])->name('subscribers.index');
    Route::get('/blog-aboneleri/indir', [BlogSubscriberController::class, 'export'])->name('subscribers.export');
    Route::delete('/blog-aboneleri/{subscriber}', [BlogSubscriberController::class, 'destroy'])->name('subscribers.destroy');
});

// Sadece admin
Route::middleware(['auth', 'role:admin'])->prefix('yonetim')->group(function () {
    Route::get('/', [ManagementController::class, 'index'])->name('management.index');
    // Analitik ayarları: sayılmayan / istenmeyen IP'ler, eski kayıtları silme
    Route::get('/analitik-ayarlari', [\App\Http\Controllers\AnalyticsSettingsController::class, 'index'])->name('analytics-settings.index');
    Route::put('/analitik-ayarlari/istenmeyen-ip', [\App\Http\Controllers\AnalyticsSettingsController::class, 'saveBlocked'])->name('analytics-settings.blocked');
    Route::delete('/analitik-ayarlari/kayitlar', [\App\Http\Controllers\AnalyticsSettingsController::class, 'purge'])->name('analytics-settings.purge');
    Route::get('/roller', [ManagementController::class, 'roles'])->name('roles.index');
    // Resim üretim merkezi: ChatGPT / Gemini sırası, ne kadar üretti, hatalar, betik
    Route::get('/resim-uretim-merkezi', [\App\Http\Controllers\ImageCenterController::class, 'index'])->name('image-center.index');
    // Search Console: Google'daki görünürlük, fırsatlar (App\Services\SearchConsole)
    Route::get('/search-console', [\App\Http\Controllers\SearchConsoleController::class, 'index'])->name('search-console.index');
    Route::put('/search-console/anahtar', [\App\Http\Controllers\SearchConsoleController::class, 'saveCredentials'])->name('search-console.credentials');
    Route::put('/search-console/mulk', [\App\Http\Controllers\SearchConsoleController::class, 'saveSite'])->name('search-console.site');
    Route::post('/search-console/guncelle', [\App\Http\Controllers\SearchConsoleController::class, 'sync'])->middleware('throttle:6,1')->name('search-console.sync');
    Route::delete('/search-console/baglanti', [\App\Http\Controllers\SearchConsoleController::class, 'disconnect'])->name('search-console.disconnect');
    // IndexNow: yeni / değişen sayfalar Bing, Yandex… arama motorlarına bildirilir (App\Services\IndexNow)
    Route::get('/indexnow', [\App\Http\Controllers\IndexNowController::class, 'index'])->name('indexnow.index');
    Route::post('/indexnow/simdi', [\App\Http\Controllers\IndexNowController::class, 'sync'])->middleware('throttle:6,1')->name('indexnow.sync');
    Route::post('/indexnow/hepsi', [\App\Http\Controllers\IndexNowController::class, 'resend'])->middleware('throttle:3,10')->name('indexnow.resend');
    // Tatil Takvimi: sitedeki /holidays sayfalarının bilgisi, ayda bir kendiliğinden güncellenir (App\Services\Holidays)
    Route::get('/tatil-takvimi', [\App\Http\Controllers\HolidayController::class, 'index'])->name('holidays.index');
    Route::post('/tatil-takvimi/guncelle', [\App\Http\Controllers\HolidayController::class, 'sync'])->middleware('throttle:30,1')->name('holidays.sync');
    // Pinterest: bağlantı, pano, günlük sayı; yayındaki bloglar sırayla pin olarak gider (App\Services\Pinterest)
    Route::get('/pinterest', [\App\Http\Controllers\PinterestController::class, 'index'])->name('pinterest.index');
    Route::put('/pinterest/uygulama', [\App\Http\Controllers\PinterestController::class, 'saveApp'])->name('pinterest.app');
    Route::get('/pinterest/connect', [\App\Http\Controllers\PinterestController::class, 'connect'])->name('pinterest.connect');
    Route::get('/pinterest/callback', [\App\Http\Controllers\PinterestController::class, 'callback'])->name('pinterest.callback');
    Route::delete('/pinterest/baglanti', [\App\Http\Controllers\PinterestController::class, 'disconnect'])->name('pinterest.disconnect');
    Route::put('/pinterest/ayarlar', [\App\Http\Controllers\PinterestController::class, 'saveSettings'])->name('pinterest.settings');
    Route::post('/pinterest/devam', [\App\Http\Controllers\PinterestController::class, 'resume'])->name('pinterest.resume');
    Route::post('/pinterest/tekrar-dene', [\App\Http\Controllers\PinterestController::class, 'retryFailed'])->name('pinterest.retry');
    Route::post('/pinterest/blog/{blog}', [\App\Http\Controllers\PinterestController::class, 'send'])->middleware('throttle:20,1')->name('pinterest.send');
    Route::post('/pinterest/aktivite/{activity}', [\App\Http\Controllers\PinterestController::class, 'sendActivity'])->middleware('throttle:20,1')->name('pinterest.send-activity');
    Route::post('/pinterest/yer/{attraction}', [\App\Http\Controllers\PinterestController::class, 'sendAttraction'])->middleware('throttle:20,1')->name('pinterest.send-attraction');
    // Tumblr: bağlantı ve günlük sayı; yayındaki bloglar ve aktiviteler sırayla bağlantı gönderisi olarak gider (App\Services\Tumblr)
    Route::controller(\App\Http\Controllers\TumblrController::class)->prefix('tumblr')->name('tumblr.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::put('/uygulama', 'saveApp')->name('app');
        Route::get('/connect', 'connect')->name('connect');
        Route::get('/callback', 'callback')->name('callback');
        Route::delete('/baglanti', 'disconnect')->name('disconnect');
        Route::put('/ayarlar', 'saveSettings')->name('settings');
        Route::post('/tekrar-dene', 'retryFailed')->name('retry');
        Route::post('/blog/{blog}', 'send')->middleware('throttle:20,1,tumblr-send')->name('send');
        Route::delete('/gonderi/{post}', 'destroy')->name('destroy');
        Route::post('/aktivite/{activity}', 'sendActivity')->middleware('throttle:20,1,tumblr-send')->name('send-activity');
    });
    // Paylaşım kanalları: Bluesky, Mastodon, Telegram, Facebook sayfası, Threads, Blogger (App\Services\Channels)
    Route::controller(\App\Http\Controllers\ChannelController::class)->prefix('kanal/{channel}')->name('channels.')
        ->whereIn('channel', array_keys(\App\Services\Channels\Channels::ALL))->group(function () {
            Route::get('/', 'index')->name('index');
            Route::put('/baglanti', 'saveCredentials')->middleware('throttle:10,1,channel-credentials')->name('credentials');
            Route::get('/connect', 'connect')->name('connect');
            Route::get('/callback', 'callback')->name('callback');
            Route::delete('/baglanti', 'disconnect')->name('disconnect');
            Route::put('/ayarlar', 'saveSettings')->name('settings');
            Route::post('/tekrar-dene', 'retryFailed')->name('retry');
            Route::post('/blog/{blog}', 'sendBlog')->middleware('throttle:20,1,channel-send')->name('send-blog');
            Route::post('/aktivite/{activity}', 'sendActivity')->middleware('throttle:20,1,channel-send')->name('send-activity');
            Route::delete('/gonderi/{post}', 'destroy')->name('destroy');
        });
    // Instagram: sitedeki sosyal medya bölümünde hesabın son paylaşımları (App\Services\Instagram)
    // throttle'ların 3. değeri ayrı sayaç: yoksa kullanıcının tüm sınırlı istekleri (açık sekmelerin arka plan istekleri) aynı sayacı doldurur
    Route::controller(\App\Http\Controllers\InstagramController::class)->prefix('instagram')->name('instagram.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::put('/anahtar', 'saveToken')->middleware('throttle:10,1,instagram-token')->name('token');
        Route::delete('/baglanti', 'disconnect')->name('disconnect');
        Route::post('/yenile', 'sync')->middleware('throttle:10,1,instagram-sync')->name('sync');
        Route::put('/sitede', 'toggle')->name('toggle');
    });
    // TikTok: planlı TikTok paylaşımlarını panel kendisi gönderir (App\Services\TikTok)
    Route::controller(\App\Http\Controllers\TikTokController::class)->prefix('tiktok')->name('tiktok.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::put('/uygulama', 'saveApp')->name('app');
        Route::post('/dogrulama', 'saveVerifyFile')->middleware('throttle:10,1,tiktok-verify')->name('verify');
        Route::put('/buffer', 'saveBuffer')->middleware('throttle:10,1,tiktok-buffer')->name('buffer');
        Route::delete('/buffer', 'disconnectBuffer')->name('buffer.disconnect');
        Route::get('/connect', 'connect')->name('connect');
        Route::get('/callback', 'callback')->name('callback');
        Route::delete('/baglanti', 'disconnect')->name('disconnect');
    });
    // Social Media: ChatGPT bağlantısının (/mcp/social) planladığı Instagram / TikTok paylaşımları; saatinde panel gönderir
    Route::get('/sosyal-medya', [\App\Http\Controllers\SocialMediaController::class, 'index'])->name('social-media.index');
    Route::patch('/sosyal-medya/{post}', [\App\Http\Controllers\SocialMediaController::class, 'update'])->whereNumber('post')->name('social-media.update');
    Route::post('/sosyal-medya/{post}/simdi', [\App\Http\Controllers\SocialMediaController::class, 'publishNow'])->whereNumber('post')->middleware('throttle:10,1,social-publish')->name('social-media.publish');
    Route::get('/islem-kaydi', [\App\Http\Controllers\ActivityLogController::class, 'index'])->name('activity-logs.index');
    // Günlük rapor: dünün karnesi (görevler, sosyal medya paylaşımları, ekibin işleri)
    Route::get('/gunluk-rapor', [\App\Http\Controllers\DailyReportController::class, 'index'])->name('reports.daily');
    // Silinen resimler (çöp kutusu, 30 gün)
    // Banner resim geçmişi: önceki resmi geri kullan (hiçbir dosya silinmez)
    Route::post('/resim-gecmisi/kullan', [\App\Http\Controllers\ImageHistoryController::class, 'apply'])->name('image-history.apply');
    Route::get('/silinen-resimler', [\App\Http\Controllers\MediaTrashController::class, 'index'])->name('media-trash.index');
    Route::post('/silinen-resimler/geri-al', [\App\Http\Controllers\MediaTrashController::class, 'restore'])->name('media-trash.restore');
    // Arka plan işleri: cron durumu, süren çeviriler, sıradaki ve başarısız işler
    Route::get('/arka-plan-isleri', [\App\Http\Controllers\QueueController::class, 'index'])->name('queue.index');
    Route::post('/arka-plan-isleri/calistir', [\App\Http\Controllers\QueueController::class, 'run'])->middleware('throttle:10,1')->name('queue.run');
    Route::post('/arka-plan-isleri/basarisiz/tumu', [\App\Http\Controllers\QueueController::class, 'retryAll'])->name('queue.retry-all');
    Route::delete('/arka-plan-isleri/basarisiz/tumu', [\App\Http\Controllers\QueueController::class, 'flush'])->name('queue.flush');
    Route::post('/arka-plan-isleri/basarisiz/{uuid}', [\App\Http\Controllers\QueueController::class, 'retry'])->name('queue.retry');
    Route::delete('/arka-plan-isleri/basarisiz/{uuid}', [\App\Http\Controllers\QueueController::class, 'forget'])->name('queue.forget');
    Route::delete('/arka-plan-isleri/sira/{id}', [\App\Http\Controllers\QueueController::class, 'destroy'])->whereNumber('id')->name('queue.destroy');

    Route::resource('kullanicilar', UserController::class)
        ->except('show')
        ->names('users')
        ->parameters(['kullanicilar' => 'user']);

    Route::get('/ulkeler-ve-sehirler', [LocationController::class, 'index'])->name('locations.index');
    Route::patch('/ulkeler/{country}/durum', [CountryController::class, 'toggle'])->name('countries.toggle');
    Route::patch('/ulkeler/{country}/para-birimi', [CountryController::class, 'currency'])->name('countries.currency');

    Route::resource('sehirler', CityController::class)
        ->except(['index', 'show'])
        ->names('cities')
        ->parameters(['sehirler' => 'city']);
    Route::patch('/sehirler/{city}/durum', [CityController::class, 'toggle'])->name('cities.toggle');
    Route::patch('/sehirler/{city}/url', [CityController::class, 'updateSlug'])->name('cities.slug');

    Route::get('/site-ayarlari', [SiteSettingsController::class, 'index'])->name('site-settings.index');
    Route::patch('/site-ayarlari/bolum/{section}/durum', [SiteSettingsController::class, 'toggleSection'])->name('site-settings.section');
    Route::get('/site-ayarlari/hero', [SiteSettingsController::class, 'hero'])->name('site-settings.hero');
    Route::put('/site-ayarlari/hero', [SiteSettingsController::class, 'updateHero'])->name('site-settings.hero.update');

    // Site kılavuzu: sitenin sağındaki yuvarlak düğmeler
    Route::prefix('site-kilavuzu')->name('site-guide.')->controller(\App\Http\Controllers\SiteGuideController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::patch('/durum', 'toggleAll')->name('toggle-all');
        Route::patch('/sira', 'order')->name('order');
        Route::get('/yeni', 'create')->name('create');
        Route::post('/', 'store')->name('store');
        Route::get('/{key}/duzenle', 'edit')->name('edit');
        Route::put('/{key}', 'update')->name('update');
        Route::patch('/{key}/durum', 'toggle')->name('toggle');
        Route::delete('/{key}', 'destroy')->name('destroy');
    });

    Route::get('/sayfalar', [PageController::class, 'index'])->name('pages.index');
    Route::get('/sayfalar/{page}/duzenle', [PageController::class, 'edit'])->name('pages.edit');
    Route::get('/sayfalar/{page}/seo', [PageController::class, 'seo'])->name('pages.seo');
    Route::put('/sayfalar/{page}', [PageController::class, 'update'])->name('pages.update');
    Route::get('/sayfalar/{page}/bolumler', [PageController::class, 'sections'])->name('pages.sections');
    Route::patch('/sayfalar/{page}/bolumler', [PageController::class, 'updateSections'])->name('pages.sections.update');
    Route::get('/sayfalar/{page}/icerik', [\App\Http\Controllers\PageContentController::class, 'edit'])->name('pages.content');
    Route::get('/sayfalar/{page}/icerik/{section}', [\App\Http\Controllers\PageContentController::class, 'section'])->name('pages.content.section');
    Route::put('/sayfalar/{page}/icerik/{section}', [\App\Http\Controllers\PageContentController::class, 'update'])->name('pages.content.update');
    Route::post('/sayfalar/{page}/icerik/{section}/cevir', [\App\Http\Controllers\PageContentController::class, 'translate'])->middleware('throttle:10,1')->name('pages.content.translate');
    Route::get('/sayfalar/{page}/hero', [\App\Http\Controllers\PageHeroTextController::class, 'edit'])->name('pages.hero-text');
    Route::put('/sayfalar/{page}/hero', [\App\Http\Controllers\PageHeroTextController::class, 'update'])->name('pages.hero-text.update');
    Route::get('/sayfalar/{page}/banner', [\App\Http\Controllers\PageHeroController::class, 'edit'])->name('pages.hero');
    Route::put('/sayfalar/{page}/banner', [\App\Http\Controllers\PageHeroController::class, 'update'])->name('pages.hero.update');

    Route::resource('partnerler', PartnerController::class)
        ->except('show')
        ->names('partners')
        ->parameters(['partnerler' => 'partner']);
    Route::patch('/partnerler-siralama', [PartnerController::class, 'reorder'])->name('partners.reorder');
    Route::patch('/partnerler/{partner}/durum', [PartnerController::class, 'toggle'])->name('partners.toggle');
    Route::patch('/partnerler/{partner}/sitede', [PartnerController::class, 'toggleShowcase'])->name('partners.showcase');

    // Oteller: sitede aç/kapat (otel firmaları = Otel etiketli partnerler)
    Route::patch('/oteller/durum', [\App\Http\Controllers\HotelController::class, 'toggle'])->name('hotels.toggle');
    Route::redirect('/otel-firmalari', '/yonetim/partnerler'); // eski sayfa

    // Mağazalar: ürünlerin sahibi olan mağazalar (aktivitedeki partner gibi)
    Route::resource('magazalar', \App\Http\Controllers\ShopSellerController::class)
        ->except('show')->names('shop-sellers')->parameters(['magazalar' => 'seller']);
    Route::patch('/magazalar/{seller}/durum', [\App\Http\Controllers\ShopSellerController::class, 'toggle'])->name('shop-sellers.toggle');

    Route::get('/diller-ve-ceviri', [TranslationController::class, 'index'])->name('translations.index');
    Route::post('/diller-ve-ceviri/toplu', [TranslationController::class, 'translateAll'])->name('translations.all');
    Route::post('/diller-ve-ceviri/liste', [TranslationController::class, 'translateList'])->name('translations.list');
    Route::patch('/diller/{language}/durum', [TranslationController::class, 'toggleLanguage'])->name('languages.toggle');

    Route::get('/yonlendirmeler', [RedirectController::class, 'index'])->name('redirects.index');
    Route::post('/yonlendirmeler', [RedirectController::class, 'store'])->name('redirects.store');
    Route::delete('/yonlendirmeler/{redirect}', [RedirectController::class, 'destroy'])->name('redirects.destroy');
});
