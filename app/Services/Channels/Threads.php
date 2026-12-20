<?php

namespace App\Services\Channels;

use App\Models\ChannelPost;
use Illuminate\Support\Facades\Http;

/**
 * Threads (Meta, ücretsiz; günde 250 gönderi). Giriş: Meta uygulamasının Threads kullanım durumu (Threads uygulama
 * kimliği + gizli anahtarı) ve "Threads'e bağlan" (OAuth). Anahtar 60 gün geçerli; bitmesine 10 gün kala kendiliğinden
 * yenilenir. Gönderi: resim + başlık, kısa açıklama, bağlantı ve bir konu etiketi (500 karakter).
 */
class Threads extends Channel
{
    public const API = 'https://graph.threads.net/v1.0';

    public function key(): string
    {
        return 'threads';
    }

    public function name(): string
    {
        return 'Threads';
    }

    public function color(): string
    {
        return '#101010';
    }

    public function icon(): string
    {
        return '<path d="M16.5 11.2c-.2-2.6-1.8-4-4.3-4-1.6 0-3 .7-3.7 2l1.4.9c.5-.8 1.3-1.2 2.3-1.2 1.3 0 2.2.7 2.4 2-3.2-.5-6 .4-6 3 0 1.6 1.4 2.8 3.3 2.8 2.4 0 3.9-1.5 4.2-4 1 .6 1.5 1.4 1.5 2.5 0 2.4-2.4 3.8-5.4 3.8-4 0-6.2-2.8-6.2-7s2.2-7 6.2-7c3.3 0 5.4 1.7 6 4.6" />';
    }

    public function usesOAuth(): bool
    {
        return true;
    }

    public function steps(): array
    {
        return [
            __('Threads uygulamasında @tripspoilerofficial Instagram hesabıyla Threads profili aç.'),
            __('developers.facebook.com › TripSpoiler Website Feed › Kullanım durumları › "Threads API\'ye eriş" ekle; izinler: threads_basic, threads_content_publish, threads_delete.'),
            __('Threads API › Ayarlar: "Yönlendirme geri çağırma URL\'leri", "Kaldırma" ve "Silme" kutularına aşağıdaki adresi yaz; kendi hesabını Threads test kullanıcısı olarak ekle ve Threads\'te daveti kabul et (Ayarlar › Hesap › Web siteleri izinleri).'),
            __('Aynı sayfadaki "Threads uygulama kimliği" ve "Threads uygulama gizli anahtarı"nı aşağıya yaz, Kaydet; sonra "Threads\'e bağlan".'),
        ];
    }

    public function fields(): array
    {
        return [
            'app_id' => [__('Threads uygulama kimliği'), false],
            'app_secret' => [__('Threads uygulama gizli anahtarı'), true],
        ];
    }

    public function connected(): bool
    {
        return filled($this->setting('account')) && filled($this->setting('token'));
    }

    public function redirectUri(): string
    {
        return route('channels.callback', 'threads');
    }

    public function authorizeUrl(string $state): string
    {
        return 'https://threads.net/oauth/authorize?'.http_build_query([
            'client_id' => $this->setting('app_id'),
            'redirect_uri' => $this->redirectUri(),
            'scope' => 'threads_basic,threads_content_publish,threads_delete',
            'response_type' => 'code',
            'state' => $state,
        ]);
    }

    public function handleCallback(string $code): void
    {
        $short = Http::asForm()->acceptJson()->timeout(20)->post('https://graph.threads.net/oauth/access_token', [
            'client_id' => $this->setting('app_id'),
            'client_secret' => $this->secret('app_secret'),
            'grant_type' => 'authorization_code',
            'redirect_uri' => $this->redirectUri(),
            'code' => $code,
        ]);
        if ($short->failed()) {
            self::fail($short, 'Threads');
        }
        $long = Http::acceptJson()->timeout(20)->get('https://graph.threads.net/access_token', [
            'grant_type' => 'th_exchange_token',
            'client_secret' => $this->secret('app_secret'),
            'access_token' => $short->json('access_token'),
        ]);
        if ($long->failed()) {
            self::fail($long, 'Threads');
        }
        $this->storeToken($long->json());
        $me = $this->get('/me', ['fields' => 'id,username']);
        $this->put('user_id', (string) $me['id']);
        $this->put('account', '@'.$me['username']);
        $this->put('account_url', 'https://www.threads.net/@'.$me['username']);
        $this->put('enabled', '1');
    }

    protected function verify(): void
    {
        $me = $this->get('/me', ['fields' => 'id,username']);
        $this->put('account', '@'.$me['username']);
    }

    /** Anahtarın bitmesine 10 gün kala yenile (en az 24 saatlik anahtar yenilenebilir) */
    public function maintain(): void
    {
        if (! $this->connected() || (int) $this->setting('token_expires_at') > now()->addDays(10)->timestamp) {
            return;
        }
        // tek işlem yenilesin
        \Illuminate\Support\Facades\Cache::lock('threads-token-refresh', 30)->get(function () {
            if ((int) $this->setting('token_expires_at') > now()->addDays(10)->timestamp) {
                return;
            }
            $response = Http::acceptJson()->timeout(20)->get('https://graph.threads.net/refresh_access_token', [
                'grant_type' => 'th_refresh_token',
                'access_token' => $this->secret('token'),
            ]);
            if ($response->successful() && $response->json('access_token')) {
                $this->storeToken($response->json());
            }
        });
    }

    private function storeToken(array $data): void
    {
        $this->putSecret('token', $data['access_token']);
        $this->put('token_expires_at', (string) (now()->timestamp + (int) ($data['expires_in'] ?? 5_184_000)));
    }

    private function get(string $path, array $query = []): array
    {
        $response = Http::acceptJson()->timeout(20)->get(self::API.$path, $query + ['access_token' => $this->secret('token')]);
        if ($response->failed()) {
            self::fail($response, 'Threads');
        }

        return $response->json() ?? [];
    }

    private function post(string $path, array $data): array
    {
        $response = Http::asForm()->acceptJson()->timeout(30)->post(self::API.$path, $data + ['access_token' => $this->secret('token')]);
        if ($response->failed()) {
            self::fail($response, 'Threads');
        }

        return $response->json() ?? [];
    }

    protected function publish(Payload $payload): array
    {
        $this->maintain();
        $user = $this->setting('user_id');
        $tag = $payload->hashtags(1)[0] ?? null;
        $tail = "\n\n".$payload->cta.': '.$payload->url.($tag ? "\n\n#".$tag : '');
        $title = self::fit($payload->title, 200);
        $room = 500 - mb_strlen($title) - mb_strlen($tail) - 2;
        $text = $title.($payload->summary !== '' && $room > 40 ? "\n\n".self::fit($payload->summary, $room) : '').$tail;

        // Threads resmi adresinden kendisi indirir; WebP kabul etmez, JPEG kopya verilir
        $container = $payload->image
            ? $this->post('/'.$user.'/threads', ['media_type' => 'IMAGE', 'image_url' => $this->publicJpeg($payload->image), 'text' => $text])
            : $this->post('/'.$user.'/threads', ['media_type' => 'TEXT', 'text' => $text]);
        $creation = (string) ($container['id'] ?? throw new \RuntimeException(__('Threads gönderiyi hazırlayamadı.')));

        for ($i = 0; $i < 10; $i++) {
            $status = $this->get('/'.$creation, ['fields' => 'status,error_message']);
            if (($status['status'] ?? 'FINISHED') === 'FINISHED') {
                break;
            }
            if (in_array($status['status'] ?? '', ['ERROR', 'EXPIRED'], true)) {
                throw new \RuntimeException(__('Threads gönderiyi kabul etmedi: :error', ['error' => $status['error_message'] ?? $status['status']]));
            }
            sleep(3);
        }

        $published = $this->post('/'.$user.'/threads_publish', ['creation_id' => $creation]);
        $id = (string) ($published['id'] ?? '');
        try {
            $url = $this->get('/'.$id, ['fields' => 'permalink'])['permalink'] ?? null;
        } catch (\Throwable) {
            $url = null;
        }

        return [$id, $url];
    }

    protected function remove(ChannelPost $post): void
    {
        $response = Http::acceptJson()->timeout(20)->delete(self::API.'/'.$post->remote_id.'?'.http_build_query(['access_token' => $this->secret('token')]));
        if ($response->failed() && $response->status() !== 404) {
            self::fail($response, 'Threads');
        }
    }
}
