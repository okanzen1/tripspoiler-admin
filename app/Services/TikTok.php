<?php

namespace App\Services;

use App\Models\Setting;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * TikTok Content Posting API (ücretsiz): planlı sosyal medya paylaşımlarını TikTok'a fotoğraf gönderisi olarak atar
 * (Yönetim › TikTok, App\Services\Social\SocialPublisher).
 *
 * Kurulum: developers.tiktok.com'da uygulama (Login Kit + Content Posting API, "Direct Post" açık), panelden
 * client key / secret, "TikTok'a bağlan". TikTok resmi adresinden kendisi indirir; adresin alan adı (URL prefix)
 * TikTok'ta doğrulanmış olmalı: doğrulama dosyası panelden yüklenir, sitenin kökünde sunulur (TikTokController::verifyFile).
 *
 * İncelemeden (audit) geçmemiş uygulamaların gönderileri yalnızca hesap sahibine görünür (SELF_ONLY); onay gelince
 * herkese açık gönderilir. Hangi gizlilik seçeneğine izin verildiğini TikTok her gönderiden önce söyler (creator_info).
 * Erişim anahtarı 24 saat, yenileme anahtarı 365 gün geçerli; erişim anahtarı gerektikçe yenilenir.
 */
class TikTok
{
    public const API = 'https://open.tiktokapis.com/v2';

    public const SCOPES = 'user.info.basic,video.publish';

    public static function clientKey(): ?string
    {
        return Setting::get('tiktok_client_key') ?: null;
    }

    public static function clientSecret(): ?string
    {
        return self::decrypt(Setting::get('tiktok_client_secret'));
    }

    public static function hasApp(): bool
    {
        return self::clientKey() && self::clientSecret();
    }

    public static function connected(): bool
    {
        return filled(Setting::get('tiktok_refresh_token'));
    }

    public static function account(): ?string
    {
        return Setting::get('tiktok_account') ?: null;
    }

    public static function redirectUri(): string
    {
        return route('tiktok.callback');
    }

    /** Resimlerin sunulduğu adres: TikTok'ta doğrulanması gereken "URL prefix" */
    public static function mediaPrefix(): string
    {
        $url = rtrim(\Illuminate\Support\Facades\Storage::disk('media')->url(''), '/');

        return preg_replace('~^(https?://[^/]+).*$~', '$1', $url) . '/';
    }

    /**
     * Panelden yüklenen doğrulama dosyaları (Sandbox ve Production ayrı dosya verir; hepsi saklanır, son 10):
     * ['tiktokXXXX.txt' => 'tiktok-developers-site-verification=…', …]. Eski tek dosya ayarı da okunur.
     */
    public static function verifyFiles(): array
    {
        $files = json_decode((string) Setting::get('tiktok_verify_files'), true);
        $files = is_array($files) ? $files : [];
        $old = json_decode((string) Setting::get('tiktok_verify_file'), true);
        if (is_array($old) && !empty($old['name']) && !isset($files[$old['name']])) {
            $files = [$old['name'] => $old['content']] + $files;
        }

        return $files;
    }

    public static function addVerifyFile(string $name, string $content): void
    {
        $files = array_slice([$name => $content] + array_diff_key(self::verifyFiles(), [$name => true]), 0, 10, true);
        Setting::put('tiktok_verify_files', json_encode($files));
        Setting::put('tiktok_verify_file', null);
    }

    public function authorizeUrl(string $state): string
    {
        return 'https://www.tiktok.com/v2/auth/authorize/?' . http_build_query([
            'client_key' => self::clientKey(),
            'scope' => self::SCOPES,
            'response_type' => 'code',
            'redirect_uri' => self::redirectUri(),
            'state' => $state,
        ]);
    }

    /** "TikTok'a bağlan" dönüşü: kod anahtarlara çevrilir, hesap adı alınır */
    public function connect(string $code): void
    {
        $this->storeTokens($this->tokenRequest([
            'grant_type' => 'authorization_code',
            'code' => $code,
            'redirect_uri' => self::redirectUri(),
        ]));
        try {
            $user = $this->request('get', '/user/info/', ['fields' => 'open_id,display_name,avatar_url']);
            Setting::put('tiktok_account', $user['user']['display_name'] ?? null);
        } catch (\Throwable) {
            // hesap adı yalnızca panelde görünür; alınamazsa bağlantı yine geçerli
        }
        Setting::put('tiktok_error', null);
    }

    public function disconnect(): void
    {
        foreach (['tiktok_access_token', 'tiktok_refresh_token', 'tiktok_token_expires_at', 'tiktok_open_id', 'tiktok_account', 'tiktok_scope', 'tiktok_error', 'tiktok_paused_until'] as $key) {
            Setting::put($key, null);
        }
    }

    /** Hesabın şu an izin verilen gizlilik seçenekleri ve gönderi sınırı (TikTok her gönderiden önce sorulmasını ister) */
    public function creatorInfo(): array
    {
        return $this->request('post', '/post/publish/creator_info/query/', []);
    }

    /**
     * Tek fotoğraflı gönderi başlatır (TikTok resmi adresinden indirir). Döner: publish_id ve kullanılan gizlilik.
     * Gönderi TikTok'ta işlenince yayına girer; sonucu status() söyler.
     */
    public function publishPhoto(string $imageUrl, string $title, string $caption): array
    {
        $info = $this->creatorInfo();
        $options = $info['privacy_level_options'] ?? [];
        $privacy = in_array('PUBLIC_TO_EVERYONE', $options, true) ? 'PUBLIC_TO_EVERYONE' : ($options[0] ?? 'SELF_ONLY');

        try {
            $result = $this->init($imageUrl, $title, $caption, $privacy, $info);
        } catch (\RuntimeException $e) {
            // TikTok incelemesinden geçmemiş uygulama herkese açık hesaba hiç gönderi atamaz (gizli bile):
            // onay gelene kadar TikTok gönderileri bekler, günde bir yeniden denenir
            if (!str_contains($e->getMessage(), 'unaudited_client')) {
                throw $e;
            }
            // gizli hesapta onaysız uygulama yalnızca "sadece ben" (SELF_ONLY) gönderi atabilir
            try {
                if ($privacy === 'SELF_ONLY') {
                    throw $e;
                }
                $result = $this->init($imageUrl, $title, $caption, 'SELF_ONLY', $info);
            } catch (\RuntimeException $again) {
                if (!str_contains($again->getMessage(), 'unaudited_client')) {
                    throw $again;
                }
                Setting::put('tiktok_paused_until', (string) now()->addHours(self::PAUSE_HOURS)->timestamp);

                throw new TikTokNotApproved($again->getMessage());
            }
        }
        Setting::get('tiktok_paused_until') !== null && Setting::put('tiktok_paused_until', null);

        return $result;
    }

    /** TikTok onay bekleniyor: gönderiler sırada bekler (bu saatten sonra yeniden denenir) */
    public const PAUSE_HOURS = 24;

    public static function paused(): bool
    {
        return (int) Setting::get('tiktok_paused_until') > now()->timestamp;
    }

    private function init(string $imageUrl, string $title, string $caption, string $privacy, array $info): array
    {
        $result = $this->request('post', '/post/publish/content/init/', [
            'post_info' => [
                'title' => Str::limit(trim($title), 85, ''),
                'description' => Str::limit(trim($caption), 3900, ''),
                'privacy_level' => $privacy,
                'disable_comment' => (bool) ($info['comment_disabled'] ?? false),
                'auto_add_music' => true,
            ],
            'source_info' => [
                'source' => 'PULL_FROM_URL',
                'photo_cover_index' => 0,
                'photo_images' => [$imageUrl],
            ],
            'post_mode' => 'DIRECT_POST',
            'media_type' => 'PHOTO',
        ]);

        return [
            'publish_id' => (string) ($result['publish_id'] ?? throw new \RuntimeException(__('TikTok gönderiyi başlatamadı.'))),
            'privacy' => $privacy,
        ];
    }

    /**
     * Gönderinin durumu: 'done' (yayında; url varsa adresi), 'processing' ya da 'failed' (sebebiyle).
     *
     * Herkese açık gönderide TikTok gönderi kimliğini verir (adresi hesap adını gerektirdiği için kimlik saklanır).
     *
     * @return array{state: string, post_id: ?string, error: ?string}
     */
    public function status(string $publishId): array
    {
        $data = $this->request('post', '/post/publish/status/fetch/', ['publish_id' => $publishId]);
        $status = (string) ($data['status'] ?? '');

        if ($status === 'PUBLISH_COMPLETE') {
            // TikTok alan adını "publicaly" diye yazıyor
            $postId = $data['publicaly_available_post_id'][0] ?? $data['publicly_available_post_id'][0] ?? null;

            return ['state' => 'done', 'post_id' => $postId ? (string) $postId : null, 'error' => null];
        }
        if ($status === 'FAILED') {
            return ['state' => 'failed', 'post_id' => null, 'error' => (string) ($data['fail_reason'] ?? 'failed')];
        }

        return ['state' => 'processing', 'post_id' => null, 'error' => null];
    }

    private function request(string $method, string $path, array $data): array
    {
        $http = Http::acceptJson()->timeout(60)->withToken($this->accessToken());
        $response = $method === 'post'
            ? $http->asJson()->post(self::API . $path, $data ?: new \stdClass())
            : $http->get(self::API . $path, $data);

        $code = (string) $response->json('error.code', '');
        if ($response->failed() || ($code !== '' && $code !== 'ok')) {
            $message = (string) ($response->json('error.message') ?: Str::limit($response->body(), 200));
            throw new \RuntimeException(__('TikTok hatası (:code): :message', ['code' => $code ?: $response->status(), 'message' => $message]));
        }

        return $response->json('data') ?? [];
    }

    /** Geçerli erişim anahtarı; süresi dolmak üzereyse yenilenir */
    private function accessToken(): string
    {
        if (!self::connected()) {
            throw new \RuntimeException(__('TikTok bağlı değil.'));
        }
        if ((int) Setting::get('tiktok_token_expires_at') < now()->addMinutes(10)->timestamp) {
            $this->storeTokens($this->tokenRequest([
                'grant_type' => 'refresh_token',
                'refresh_token' => self::decrypt(Setting::get('tiktok_refresh_token')),
            ]));
        }

        return self::decrypt(Setting::get('tiktok_access_token'))
            ?? throw new \RuntimeException(__('TikTok bağlantısı bozuk; Yönetim › TikTok\'tan yeniden bağlan.'));
    }

    private function tokenRequest(array $data): array
    {
        $response = Http::asForm()->acceptJson()->timeout(30)->post(self::API . '/oauth/token/', $data + [
            'client_key' => self::clientKey(),
            'client_secret' => self::clientSecret(),
        ]);
        if ($response->failed() || !$response->json('access_token')) {
            $message = $response->json('error_description') ?: $response->json('error') ?: Str::limit($response->body(), 200);
            throw new \RuntimeException(__('TikTok bağlantısı yapılamadı: :message', ['message' => $message]));
        }

        return $response->json();
    }

    private function storeTokens(array $data): void
    {
        Setting::put('tiktok_access_token', Crypt::encryptString($data['access_token']));
        Setting::put('tiktok_token_expires_at', (string) (now()->timestamp + (int) ($data['expires_in'] ?? 86400)));
        if (!empty($data['refresh_token'])) {
            Setting::put('tiktok_refresh_token', Crypt::encryptString($data['refresh_token']));
        }
        if (!empty($data['open_id'])) {
            Setting::put('tiktok_open_id', $data['open_id']);
        }
        if (!empty($data['scope'])) {
            Setting::put('tiktok_scope', $data['scope']);
        }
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

/** TikTok uygulaması henüz onaylanmadı (unaudited_client): gönderi kaybolmaz, sırada bekler */
class TikTokNotApproved extends \RuntimeException {}
