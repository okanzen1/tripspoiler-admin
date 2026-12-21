<?php

namespace App\Services\Channels;

use App\Models\ChannelPost;
use Illuminate\Support\Facades\Http;

/**
 * Blogger (Google'ın ücretsiz blogu, ör. tripspoiler.blogspot.com). Giriş: Google Cloud'da Blogger API v3 açık,
 * "Web uygulaması" OAuth istemcisi (kimlik + gizli anahtar) ve "Blogger'a bağlan". Google uygulaması "Test"
 * durumundaysa bağlantı 7 günde kopar → kurulumda "Üretime al" adımı var. Erişim anahtarı 1 saatlik; yenileme
 * anahtarıyla (extra, şifreli) kendiliğinden yenilenir. Gönderi: resim, kısa açıklama, öne çıkanlar,
 * "devamını oku" linki ve etiketler (hesaptaki adı/adresi tripspoiler olan blog; numarası user_id'de).
 */
class Blogger extends Channel
{
    public const API = 'https://www.googleapis.com/blogger/v3';

    public const SCOPE = 'https://www.googleapis.com/auth/blogger';

    public function key(): string
    {
        return 'blogger';
    }

    public function name(): string
    {
        return 'Blogger';
    }

    public function color(): string
    {
        return '#F57D00';
    }

    public function icon(): string
    {
        return '<rect x="4" y="4" width="16" height="16" rx="5" /><path d="M9 10h3M9 14h6" />';
    }

    public function usesOAuth(): bool
    {
        return true;
    }

    public function connectLabel(): string
    {
        return __('Blogger\'a bağlan');
    }

    public function steps(): array
    {
        return [
            __('blogger.com\'a Google hesabınla gir ve "TripSpoiler" adlı bir blog aç (adres ör. tripspoiler.blogspot.com).'),
            __('console.cloud.google.com › Search Console için açtığın proje › API\'ler ve Hizmetler › Kitaplık › "Blogger API v3" › Etkinleştir.'),
            __('Google Auth Platform (OAuth izin ekranı): kullanıcı türü Harici, uygulama adı TripSpoiler. "Kitle" bölümünde "Uygulamayı yayınla" (Üretime al) — yoksa bağlantı 7 günde kopar.'),
            __('İstemciler › İstemci oluştur › Web uygulaması; "Yetkili yönlendirme URI\'leri"ne aşağıdaki adresi yaz. Çıkan istemci kimliği ve gizli anahtarı aşağıya yaz, Kaydet; sonra "Blogger\'a bağlan" (Google "doğrulanmamış uygulama" derse Gelişmiş › Devam et).'),
        ];
    }

    public function fields(): array
    {
        return [
            'client_id' => [__('OAuth istemci kimliği'), false, null, '1234-abc.apps.googleusercontent.com'],
            'client_secret' => [__('OAuth istemci gizli anahtarı'), true],
        ];
    }

    public function connected(): bool
    {
        return filled($this->setting('account')) && filled($this->setting('user_id')) && filled($this->secret('extra'));
    }

    public function redirectUri(): string
    {
        return route('channels.callback', 'blogger');
    }

    public function authorizeUrl(string $state): string
    {
        return 'https://accounts.google.com/o/oauth2/v2/auth?'.http_build_query([
            'client_id' => $this->setting('client_id'),
            'redirect_uri' => $this->redirectUri(),
            'response_type' => 'code',
            'scope' => self::SCOPE,
            'access_type' => 'offline',
            'prompt' => 'consent',
            'state' => $state,
        ]);
    }

    public function handleCallback(string $code): void
    {
        $response = Http::asForm()->acceptJson()->timeout(20)->post('https://oauth2.googleapis.com/token', [
            'client_id' => $this->setting('client_id'),
            'client_secret' => $this->secret('client_secret'),
            'redirect_uri' => $this->redirectUri(),
            'grant_type' => 'authorization_code',
            'code' => $code,
        ]);
        if ($response->failed()) {
            self::fail($response, 'Blogger');
        }
        if (blank($response->json('refresh_token'))) {
            throw new \RuntimeException(__('Google yenileme anahtarı vermedi; myaccount.google.com › Güvenlik › Üçüncü taraf erişimi\'nden TripSpoiler\'ı kaldırıp tekrar bağlan.'));
        }
        $this->putSecret('extra', $response->json('refresh_token'));
        $this->storeToken($response->json());
        $this->verify();
        $this->put('enabled', '1');
    }

    /**
     * Hesapta adı ya da adresi "tripspoiler" olan blogu seçer (hesapta başka bloglar da olabilir: onlara asla gönderilmez).
     */
    protected function verify(): void
    {
        $blogs = collect($this->get('/users/self/blogs')['items'] ?? []);
        $blog = $blogs->first(fn ($b) => str_contains(mb_strtolower(($b['name'] ?? '').' '.($b['url'] ?? '')), 'tripspoiler'));
        if (! $blog) {
            throw new \RuntimeException($blogs->isEmpty()
                ? __('Bu Google hesabında blog yok; önce blogger.com\'da "TripSpoiler" adlı blog aç.')
                : __('Bu hesapta TripSpoiler blogu yok (bulunanlar: :names). blogger.com\'da "TripSpoiler" adlı blog aç, sonra tekrar bağlan.', ['names' => $blogs->pluck('name')->implode(', ')]));
        }
        $this->put('user_id', (string) $blog['id']);
        $this->put('account', $blog['name'] ?? 'Blogger');
        $this->put('account_url', $blog['url'] ?? null);
    }

    /** Erişim anahtarı 1 saatlik: bitmesine 5 dakika kala yenile */
    public function maintain(): void
    {
        if (! $this->connected() || (int) $this->setting('token_expires_at') > now()->addMinutes(5)->timestamp) {
            return;
        }
        \Illuminate\Support\Facades\Cache::lock('blogger-token-refresh', 30)->block(20, function () {
            if ((int) $this->setting('token_expires_at') > now()->addMinutes(5)->timestamp) {
                return;
            }
            $response = Http::asForm()->acceptJson()->timeout(20)->post('https://oauth2.googleapis.com/token', [
                'client_id' => $this->setting('client_id'),
                'client_secret' => $this->secret('client_secret'),
                'refresh_token' => $this->secret('extra'),
                'grant_type' => 'refresh_token',
            ]);
            if ($response->failed()) {
                self::fail($response, 'Blogger');
            }
            $this->storeToken($response->json());
        });
    }

    private function storeToken(array $data): void
    {
        $this->putSecret('token', $data['access_token'] ?? null);
        $this->put('token_expires_at', (string) (now()->timestamp + (int) ($data['expires_in'] ?? 3600)));
    }

    private function get(string $path): array
    {
        $response = Http::withToken((string) $this->secret('token'))->acceptJson()->timeout(20)->get(self::API.$path);
        if ($response->failed()) {
            self::fail($response, 'Blogger');
        }

        return $response->json() ?? [];
    }

    protected function publish(Payload $payload): array
    {
        $this->maintain();
        $e = fn (string $s) => e($s);
        $html = '';
        if ($payload->image) {
            $html .= '<p><a href="'.$e($payload->url).'"><img src="'.$e($payload->image).'" alt="'.$e($payload->title).'" style="max-width:100%;height:auto;border-radius:12px" /></a></p>';
        }
        if ($payload->summary !== '') {
            $html .= '<p>'.$e($payload->summary).'</p>';
        }
        if ($payload->bullets) {
            $html .= '<ul>'.implode('', array_map(fn ($b) => '<li>'.$e($b).'</li>', $payload->bullets)).'</ul>';
        }
        $html .= '<p><strong><a href="'.$e($payload->url).'">'.$e($payload->cta).' on TripSpoiler →</a></strong></p>';

        $response = Http::withToken((string) $this->secret('token'))->acceptJson()->timeout(30)
            ->post(self::API.'/blogs/'.$this->setting('user_id').'/posts/', [
                'title' => self::fit($payload->title, 250),
                'content' => $html,
                'labels' => collect($payload->tags)->map(fn ($t) => self::fit(trim($t), 60))->filter()->unique()->take(8)->values()->all(),
            ]);
        if ($response->failed()) {
            self::fail($response, 'Blogger');
        }

        return [(string) $response->json('id'), $response->json('url')];
    }

    protected function remove(ChannelPost $post): void
    {
        $this->maintain();
        $response = Http::withToken((string) $this->secret('token'))->acceptJson()->timeout(20)
            ->delete(self::API.'/blogs/'.$this->setting('user_id').'/posts/'.$post->remote_id);
        if ($response->failed() && $response->status() !== 404) {
            self::fail($response, 'Blogger');
        }
    }
}
