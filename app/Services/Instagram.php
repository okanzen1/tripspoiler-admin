<?php

namespace App\Services;

use App\Models\Setting;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Intervention\Image\Drivers\Gd\Driver;
use Intervention\Image\ImageManager;

/**
 * Instagram API (Instagram ile giriş, ücretsiz): sitedeki "bizi Instagram'da takip et" kutusunun verisi.
 * Yönetim › Instagram'a Meta'dan alınan erişim anahtarı yapıştırılır (useToken).
 *
 * php artisan instagram:sync (saatte bir): profil (ad, resim, paylaşım / takipçi / takip sayısı) ve son paylaşımlar
 * (resim, yazı, beğeni, yorum) çekilir. Instagram'ın resim adresleri birkaç gün sonra geçersiz olduğu için resimler
 * media diskine kopyalanır; site her şeyi "instagram_feed" ayarından (JSON) okur. Akıştan çıkan resimler artık hiçbir
 * kayıtta geçmediği için gece media:prune ile kendiliğinden temizlenir.
 * Birleşik giriş anahtarı süresizdir; eski tür Instagram anahtarı 60 gün geçerlidir, 30 günden az kalınca yenilenir.
 */
class Instagram
{
    public const INSTAGRAM = 'https://graph.instagram.com';

    public const FACEBOOK = 'https://graph.facebook.com';

    public const VERSION = 'v23.0';

    /** Sitede gösterilen son paylaşım sayısı */
    public const LIMIT = 12;

    public static function connected(): bool
    {
        return filled(Setting::get('instagram_token'));
    }

    /** Sitede gösterilsin mi (bağlanınca açılır, panelden kapatılabilir) */
    public static function enabled(): bool
    {
        return Setting::get('instagram_feed_enabled') === '1';
    }

    /** Sitenin okuduğu veri: profil + paylaşımlar (yoksa null) */
    public static function feed(): ?array
    {
        $feed = json_decode((string) Setting::get('instagram_feed'), true);

        return is_array($feed) ? $feed : null;
    }

    /**
     * Meta'dan alınan erişim anahtarını kaydeder. İki tür anahtar olabilir:
     * - Instagram ile giriş (eski uygulamalar, "IGAA…"): graph.instagram.com/me, 60 gün, kendiliğinden yenilenir.
     * - Birleşik giriş (Ekim 2026'dan sonra açılan uygulamalar, sistem kullanıcısı): graph.facebook.com/{ig-id}, süresi dolmaz.
     * Hangisi olduğu denenerek bulunur; ilk veri hemen çekilir.
     */
    public function useToken(string $token): void
    {
        $token = trim($token);
        $ig = Http::acceptJson()->timeout(30)->get(self::INSTAGRAM . '/' . self::VERSION . '/me', ['fields' => 'user_id,username', 'access_token' => $token]);
        if ($ig->successful() && $ig->json('username')) {
            $host = 'instagram';
            $userId = (string) ($ig->json('user_id') ?? $ig->json('id'));
        } else {
            $host = 'facebook';
            $userId = $this->facebookAccountId($token)
                ?? throw new \RuntimeException(__('Bu anahtarla bir Instagram hesabı bulunamadı: :message', ['message' => self::errorMessage($ig)]));
        }

        Setting::put('instagram_token', Crypt::encryptString($token));
        Setting::put('instagram_host', $host);
        Setting::put('instagram_user_id', $userId);
        // birleşik giriş anahtarı süresizdir (0); Instagram anahtarı 60 gün, 30 gün kalınca yenilenir
        Setting::put('instagram_token_expires_at', $host === 'instagram' ? (string) now()->addDays(60)->timestamp : '0');
        Setting::put('instagram_feed_enabled', '1');
        $this->sync();
        \App\Support\SiteCache::touch();
    }

    /** Birleşik giriş anahtarının erişebildiği Instagram hesabı (yoksa Facebook sayfasına bağlı hesap) */
    private function facebookAccountId(string $token): ?string
    {
        $base = self::FACEBOOK . '/' . self::VERSION;
        $assigned = Http::acceptJson()->timeout(30)->get($base . '/me/assigned_instagram_accounts', ['fields' => 'id,username', 'access_token' => $token]);
        if ($id = $assigned->json('data.0.id')) {
            return (string) $id;
        }
        $pages = Http::acceptJson()->timeout(30)->get($base . '/me/accounts', ['fields' => 'instagram_business_account', 'access_token' => $token]);
        foreach ($pages->json('data') ?? [] as $page) {
            if ($id = $page['instagram_business_account']['id'] ?? null) {
                return (string) $id;
            }
        }

        return null;
    }

    public function disconnect(): void
    {
        foreach (['instagram_token', 'instagram_token_expires_at', 'instagram_error', 'instagram_host', 'instagram_user_id'] as $key) {
            Setting::put($key, null);
        }
        Setting::put('instagram_feed_enabled', '0');
        \App\Support\SiteCache::touch();
    }

    /** Sitede göster / gizle */
    public static function setEnabled(bool $on): void
    {
        Setting::put('instagram_feed_enabled', $on ? '1' : '0');
        \App\Support\SiteCache::touch();
    }

    /**
     * Profili ve son paylaşımları çeker, resimleri kopyalar, "instagram_feed" ayarına yazar.
     * Hata olursa eski veri kalır (site boşalmaz), hata panelde görünür.
     */
    public function sync(): array
    {
        try {
            $this->refreshTokenIfNeeded();

            $profile = $this->get('', ['fields' => 'username,name,profile_picture_url,followers_count,follows_count,media_count']);
            $media = $this->get('/media', [
                'fields' => 'id,caption,media_type,media_url,thumbnail_url,permalink,timestamp,like_count,comments_count',
                'limit' => self::LIMIT,
            ])['data'] ?? [];

            $old = self::feed() ?? [];
            // eski (kare kırpılmış) kopyalar yeniden indirilir; yeni kopyalar kırpılmaz (sitede 4:5 gösterilir)
            $oldImages = ($old['images'] ?? null) === 'full' ? collect($old['items'] ?? [])->pluck('image', 'id') : collect();

            $items = [];
            foreach ($media as $post) {
                $source = ($post['media_type'] ?? '') === 'VIDEO' ? ($post['thumbnail_url'] ?? null) : ($post['media_url'] ?? null);
                // daha önce kopyalandıysa tekrar indirilmez
                $image = $oldImages[$post['id']] ?? ($source ? $this->copyImage($source, 640, crop: false) : null);
                if (!$image || empty($post['permalink'])) {
                    continue;
                }
                $items[] = [
                    'id' => (string) $post['id'],
                    'type' => match ($post['media_type'] ?? 'IMAGE') { 'VIDEO' => 'video', 'CAROUSEL_ALBUM' => 'carousel', default => 'image' },
                    'image' => $image,
                    'url' => $post['permalink'],
                    'caption' => Str::limit(trim((string) ($post['caption'] ?? '')), 300),
                    // hesap beğeni sayısını gizlediyse Instagram göndermez
                    'likes' => isset($post['like_count']) ? (int) $post['like_count'] : null,
                    'comments' => isset($post['comments_count']) ? (int) $post['comments_count'] : null,
                    'date' => $post['timestamp'] ?? null,
                ];
            }

            // profil resmi: adresi değişmediyse eskisi kalır
            $avatarSource = $profile['profile_picture_url'] ?? null;
            $avatar = $avatarSource && Str::before($avatarSource, '?') === ($old['avatar_source'] ?? null) && !empty($old['avatar'])
                ? $old['avatar']
                : ($avatarSource ? $this->copyImage($avatarSource, 160) : null);

            $feed = [
                'username' => $profile['username'] ?? null,
                'name' => $profile['name'] ?? null,
                'avatar' => $avatar,
                'avatar_source' => $avatarSource ? Str::before($avatarSource, '?') : null,
                'posts' => (int) ($profile['media_count'] ?? 0),
                'followers' => (int) ($profile['followers_count'] ?? 0),
                'following' => (int) ($profile['follows_count'] ?? 0),
                'items' => $items,
                'images' => 'full',
            ];
            // sitedeki hazır sayfalar yalnızca bir şey değiştiyse (yeni paylaşım, sayılar) yenilenir
            $json = json_encode($feed, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            if ($json !== Setting::get('instagram_feed')) {
                Setting::put('instagram_feed', $json);
                self::enabled() && \App\Support\SiteCache::touch();
            }
            Setting::put('instagram_synced_at', now()->toIso8601String());
            Setting::get('instagram_error') !== null && Setting::put('instagram_error', null);

            return $feed;
        } catch (\Throwable $e) {
            Setting::put('instagram_error', Str::limit($e->getMessage(), 500));
            throw $e;
        }
    }

    /** Anahtarın süresi 30 günden az kaldıysa 60 gün uzatılır (Instagram en az 24 saatlik anahtarı yeniler) */
    private function refreshTokenIfNeeded(): void
    {
        $expires = (int) Setting::get('instagram_token_expires_at');
        // birleşik giriş (Facebook) anahtarının süresi dolmaz
        if (self::host() !== 'instagram' || $expires > now()->addDays(30)->timestamp) {
            return;
        }
        $response = Http::acceptJson()->timeout(30)->get(self::INSTAGRAM . '/refresh_access_token', [
            'grant_type' => 'ig_refresh_token',
            'access_token' => $this->token(),
        ]);
        if ($response->successful() && $response->json('access_token')) {
            $this->storeToken($response->json());
        } elseif ($expires && $expires < now()->timestamp) {
            throw new \RuntimeException(__('Instagram bağlantısının süresi doldu; Yönetim › Instagram\'dan yeniden bağlan.'));
        }
    }

    /** Resmi indirip kare kırpar, WebP olarak media diskine kaydeder; yol döner */
    /** $crop: kare kırp (profil resmi); değilse oranı korunur, genişlik en fazla $size */
    private function copyImage(string $url, int $size, bool $crop = true): ?string
    {
        $response = Http::timeout(30)->get($url);
        if ($response->failed() || $response->body() === '') {
            return null;
        }
        try {
            $image = (new ImageManager(new Driver()))->read($response->body());
            $image = $crop ? $image->cover($size, $size) : $image->scaleDown(width: $size);
        } catch (\Throwable) {
            return null;
        }
        $path = 'instagram/' . now()->format('Y/m') . '/' . Str::lower(Str::random(20)) . '.webp';
        \Illuminate\Support\Facades\Storage::disk('media')->put($path, (string) $image->toWebp(80));

        return $path;
    }

    /**
     * Tek resimli gönderi paylaşır (Yönetim › Social Media'daki planlı paylaşımlar, App\Services\Social\SocialPublisher).
     * Instagram resmi adresinden kendisi indirir (herkese açık HTTPS JPG olmalı). Önce kap (container) açılır,
     * hazır olunca yayınlanır. Döner: ['id' => gönderi kimliği, 'url' => gönderinin adresi (alınamazsa null)].
     */
    public function publishPhoto(string $imageUrl, string $caption): array
    {
        $this->refreshTokenIfNeeded();
        $container = $this->post('/media', ['image_url' => $imageUrl, 'caption' => Str::limit($caption, 2150, '')]);
        $creationId = (string) ($container['id'] ?? throw new \RuntimeException(__('Instagram gönderiyi hazırlayamadı.')));

        // resim çoğunlukla hemen hazır olur; olmazsa birkaç saniye beklenir
        for ($i = 0; $i < 10; $i++) {
            $status = $this->request('get', '/' . $creationId, ['fields' => 'status_code,status'], absolute: true)['status_code'] ?? 'FINISHED';
            if ($status === 'FINISHED') {
                break;
            }
            if (in_array($status, ['ERROR', 'EXPIRED'], true)) {
                throw new \RuntimeException(__('Instagram resmi kabul etmedi (:status). Resim herkese açık bir JPG olmalı.', ['status' => $status]));
            }
            sleep(3);
        }

        $published = $this->post('/media_publish', ['creation_id' => $creationId]);
        $mediaId = (string) ($published['id'] ?? throw new \RuntimeException(__('Instagram gönderiyi yayınlamadı.')));
        try {
            $url = $this->request('get', '/' . $mediaId, ['fields' => 'permalink'], absolute: true)['permalink'] ?? null;
        } catch (\Throwable) {
            $url = null;
        }

        return ['id' => $mediaId, 'url' => $url];
    }

    /** "instagram" (graph.instagram.com/me) ya da "facebook" (graph.facebook.com/{ig-id}) */
    public static function host(): string
    {
        return Setting::get('instagram_host') ?: 'instagram';
    }

    /** Hesabın kendisi ('') ya da altındaki yol ('/media') */
    private function get(string $path, array $query = []): array
    {
        return $this->request('get', $path, $query);
    }

    private function post(string $path, array $data = []): array
    {
        return $this->request('post', $path, $data);
    }

    /** $absolute: yol hesabın altı değil, doğrudan bir nesne ('/{media-id}') */
    private function request(string $method, string $path, array $data = [], bool $absolute = false): array
    {
        $base = (self::host() === 'facebook' ? self::FACEBOOK : self::INSTAGRAM) . '/' . self::VERSION;
        $account = $absolute ? $base : (self::host() === 'facebook' ? $base . '/' . Setting::get('instagram_user_id') : $base . '/me');
        $http = Http::acceptJson()->timeout(60);
        $response = $method === 'post'
            ? $http->asForm()->post($account . $path, $data + ['access_token' => $this->token()])
            : $http->get($account . $path, $data + ['access_token' => $this->token()]);
        if ($response->failed()) {
            throw new \RuntimeException(__('Instagram hatası (:code): :message', ['code' => $response->status(), 'message' => self::errorMessage($response)]));
        }

        return $response->json() ?? [];
    }

    private function token(): string
    {
        $token = self::decrypt(Setting::get('instagram_token'));
        if (!$token) {
            throw new \RuntimeException(__('Instagram bağlı değil.'));
        }

        return $token;
    }

    private function storeToken(array $data): void
    {
        Setting::put('instagram_token', Crypt::encryptString($data['access_token']));
        Setting::put('instagram_token_expires_at', (string) (now()->timestamp + (int) ($data['expires_in'] ?? 5184000)));
    }

    private static function errorMessage(\Illuminate\Http\Client\Response $response): string
    {
        return (string) ($response->json('error.message') ?? $response->json('error_message') ?? Str::limit($response->body(), 200));
    }

    private static function decrypt(?string $value): ?string
    {
        try {
            return filled($value) ? Crypt::decryptString($value) : null;
        } catch (\Throwable) {
            return null;
        }
    }
}
