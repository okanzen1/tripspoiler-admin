<?php

use App\Mcp\Servers\TripSpoilerServer;
use Illuminate\Support\Facades\Route;
use Laravel\Mcp\Facades\Mcp;

// Claude uygulaması (web, masaüstü, telefon): Ayarlar › Bağlayıcılar › "Özel bağlayıcı ekle" →
// https://admin.tripspoiler.com/mcp . İlk bağlanışta panel girişi ve izin ekranı açılır (OAuth, Passport).
// Yalnızca admin bağlanabilir; Claude'un yaptığı her şey İşlem kaydı'nda o kullanıcının adıyla görünür.
Mcp::oauthRoutes();
Mcp::web('/mcp', TripSpoilerServer::class)->middleware(['auth:api', 'role:admin', 'throttle:120,1']);

// SOSYAL MEDYA bağlantısı (ChatGPT › Ayarlar › Uygulamalar ve Bağlayıcılar › geliştirici modu → bu adres, OAuth):
// yazıları okur, 1080x1350 paylaşım görseli hazırlar / dış görsel yükler, Metricool paylaşımlarını kaydeder.
// Yalnızca admin; kullanıcı başına dakikada 60 istek (görsel araçları ayrıca dakikada 10). Günlük: storage/logs/social-*.log
Mcp::web('/mcp/social', \App\Mcp\Servers\SocialServer::class)->middleware(['auth:api', 'role:admin', 'throttle:60,1']);

// HERKESE AÇIK site bağlantısı: yapay zekâ asistanları sitede yayında olanı arar (sadece okur, giriş yok).
// Tanıtım kartı ön yüzde: https://tripspoiler.com/.well-known/mcp/server-card.json
Mcp::web('/mcp/site', \App\Mcp\Site\SiteServer::class)->middleware(['throttle:60,1']);

// OpenAI uygulama dizini (ChatGPT) alan adı doğrulaması: jeton panel ayarında (openai_apps_challenge); yoksa 404
Route::get('/.well-known/openai-apps-challenge', function () {
    $token = \App\Models\Setting::get('openai_apps_challenge');
    abort_if(blank($token), 404);

    return response(trim($token), 200, ['Content-Type' => 'text/plain; charset=UTF-8', 'Cache-Control' => 'no-store']);
});

// Bu bilgisayarda deneme (yerel veritabanı): "php artisan mcp:start tripspoiler"
Mcp::local('tripspoiler', TripSpoilerServer::class);
