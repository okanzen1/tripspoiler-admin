<?php

namespace App\Services\Channels;

use Illuminate\Support\Facades\Http;

/**
 * Pixelfed (fotoğraf odaklı açık ağ; Mastodon API'si, ücretsiz). Hesap pixelfed.de'de (pixelfed.social bilgisayardan
 * kayıt almıyor; sunucular birbirine bağlı, herkes görür). pixelfed.de kişisel anahtarı kapattığı için giriş
 * OAuth ile: panel sunucuya kendini uygulama olarak kaydeder, "Pixelfed'e bağlan" › İzin ver. Anahtar süresi
 * yaklaşınca kendiliğinden yenilenir. Gönderi: resim (zorunlu) + başlık, kısa açıklama, bağlantı ve etiketler.
 */
class Pixelfed extends Mastodon
{
    public const SCOPES = 'read write';

    public function key(): string
    {
        return 'pixelfed';
    }

    public function name(): string
    {
        return 'Pixelfed';
    }

    public function color(): string
    {
        return '#6366F1';
    }

    public function icon(): string
    {
        return '<circle cx="12" cy="12" r="9" /><path d="M10 16.5v-9h3a3 3 0 0 1 0 6h-3" />';
    }

    public function usesOAuth(): bool
    {
        return true;
    }

    public function connectLabel(): string
    {
        return __('Pixelfed\'e bağlan');
    }

    public function steps(): array
    {
        return [
            __('pixelfed.de\'de hesap aç (pixelfed.social bilgisayardan kayıt almıyor; sunucular birbirine bağlı).'),
            __('Sunucu adresini aşağıya yaz, Kaydet; sonra "Pixelfed\'e bağlan" › açılan sayfada izin ver (Authorize).'),
        ];
    }

    public function fields(): array
    {
        return [
            'instance' => [__('Sunucu adresi'), false, __('Hesabı açtığın sunucu.'), 'https://pixelfed.de'],
        ];
    }

    public function connected(): bool
    {
        return filled($this->setting('account')) && filled($this->secret('access_token'));
    }

    public function redirectUri(): string
    {
        return route('channels.callback', 'pixelfed');
    }

    /** Sunucuya uygulama kaydı (bir kez; sunucu değişirse yeniden) */
    private function client(): array
    {
        if ($this->setting('client_host') !== $this->base() || blank($this->setting('client_id')) || blank($this->secret('client_secret'))) {
            $response = Http::acceptJson()->timeout(20)->asForm()->post($this->base().'/api/v1/apps', [
                'client_name' => 'TripSpoiler',
                'redirect_uris' => $this->redirectUri(),
                'scopes' => self::SCOPES,
                'website' => 'https://tripspoiler.com',
            ]);
            if ($response->failed() || ! $response->json('client_id')) {
                self::fail($response, $this->name());
            }
            $this->put('client_id', (string) $response->json('client_id'));
            $this->putSecret('client_secret', (string) $response->json('client_secret'));
            $this->put('client_host', $this->base());
        }

        return [$this->setting('client_id'), $this->secret('client_secret')];
    }

    public function authorizeUrl(string $state): string
    {
        [$id] = $this->client();

        return $this->base().'/oauth/authorize?'.http_build_query([
            'client_id' => $id,
            'redirect_uri' => $this->redirectUri(),
            'response_type' => 'code',
            'scope' => self::SCOPES,
            'state' => $state,
        ]);
    }

    public function handleCallback(string $code): void
    {
        [$id, $secret] = $this->client();
        $this->storeToken($this->tokenRequest([
            'grant_type' => 'authorization_code',
            'code' => $code,
            'redirect_uri' => $this->redirectUri(),
            'client_id' => $id,
            'client_secret' => $secret,
            'scope' => self::SCOPES,
        ]));
        $this->verify();
        $this->put('enabled', '1');
    }

    /** Anahtarın bitmesine 30 gün kala yenile (tek işlem) */
    public function maintain(): void
    {
        $expires = (int) $this->setting('token_expires_at');
        if (! $this->connected() || ! $expires || $expires > now()->addDays(30)->timestamp || blank($this->secret('refresh_token'))) {
            return;
        }
        \Illuminate\Support\Facades\Cache::lock('pixelfed-token-refresh', 30)->get(function () {
            [$id, $secret] = $this->client();
            try {
                $this->storeToken($this->tokenRequest([
                    'grant_type' => 'refresh_token',
                    'refresh_token' => $this->secret('refresh_token'),
                    'client_id' => $id,
                    'client_secret' => $secret,
                    'scope' => self::SCOPES,
                ]));
            } catch (\Throwable) {
                // yenilenemezse eski anahtar süresi dolana kadar çalışır; dolunca gönderim hata verir ve uyarı gelir
            }
        });
    }

    private function tokenRequest(array $form): array
    {
        $response = Http::acceptJson()->timeout(20)->asForm()->post($this->base().'/oauth/token', $form);
        if ($response->failed() || ! $response->json('access_token')) {
            self::fail($response, $this->name());
        }

        return $response->json();
    }

    private function storeToken(array $data): void
    {
        $this->putSecret('access_token', $data['access_token']);
        if (! empty($data['refresh_token'])) {
            $this->putSecret('refresh_token', $data['refresh_token']);
        }
        $this->put('token_expires_at', isset($data['expires_in']) ? (string) (now()->timestamp + (int) $data['expires_in']) : null);
    }

    public function disconnect(): void
    {
        parent::disconnect();
        foreach (['access_token', 'refresh_token'] as $name) {
            $this->putSecret($name, null);
        }
    }

    protected function mediaPath(): string
    {
        return '/api/v1/media';
    }

    protected function requiresMedia(): bool
    {
        return true;
    }
}
