<?php

namespace App\Services\Channels;

use App\Models\ChannelPost;
use Illuminate\Support\Facades\Http;

/**
 * WordPress.com (ücretsiz blog; REST API v1.1, OAuth2). Giriş: developer.wordpress.com/apps'te uygulama (client id +
 * secret) › "WordPress.com'a bağlan" › blogu seç, onayla; anahtarın süresi dolmaz.
 * Kurallar "yalnızca trafik çekmek için" blogları yasakladığı için gönderi DOLU: resim, özet, yazının ilk paragrafları,
 * maddeler ve en sonda "devamını oku" bağlantısı.
 */
class WordPressCom extends Channel
{
    public const API = 'https://public-api.wordpress.com';

    public function key(): string
    {
        return 'wordpress';
    }

    public function name(): string
    {
        return 'WordPress.com';
    }

    public function color(): string
    {
        return '#3858E9';
    }

    public function icon(): string
    {
        return '<circle cx="12" cy="12" r="9" /><path d="M5 9h4M14 9h4M6.5 9l3.5 9 2-6 2 6 3.5-9" />';
    }

    public function usesOAuth(): bool
    {
        return true;
    }

    public function connectLabel(): string
    {
        return __('WordPress.com\'a bağlan');
    }

    public function steps(): array
    {
        return [
            __('wordpress.com\'da ücretsiz hesap ve site aç (ör. tripspoilertravel.wordpress.com).'),
            __('developer.wordpress.com/apps › "Create New Application": ad TripSpoiler, Website https://tripspoiler.com, Redirect URL aşağıdaki adres, Type: Web. Kaydet; "Client ID" ve "Client Secret"ı aşağıya yaz.'),
            __('Kaydet, sonra "WordPress.com\'a bağlan" › siteni seç › Approve.'),
        ];
    }

    public function fields(): array
    {
        return [
            'client_id' => [__('Client ID'), false],
            'client_secret' => [__('Client Secret'), true],
        ];
    }

    public function connected(): bool
    {
        return filled($this->setting('account')) && filled($this->secret('token'));
    }

    public function redirectUri(): string
    {
        return route('channels.callback', 'wordpress');
    }

    public function authorizeUrl(string $state): string
    {
        return self::API.'/oauth2/authorize?'.http_build_query([
            'client_id' => $this->setting('client_id'),
            'redirect_uri' => $this->redirectUri(),
            'response_type' => 'code',
            'state' => $state,
        ]);
    }

    public function handleCallback(string $code): void
    {
        $response = Http::asForm()->acceptJson()->timeout(20)->post(self::API.'/oauth2/token', [
            'client_id' => $this->setting('client_id'),
            'client_secret' => $this->secret('client_secret'),
            'redirect_uri' => $this->redirectUri(),
            'code' => $code,
            'grant_type' => 'authorization_code',
        ]);
        if ($response->failed() || ! $response->json('access_token')) {
            self::fail($response, $this->name());
        }
        $this->putSecret('token', (string) $response->json('access_token'));
        $this->put('user_id', (string) $response->json('blog_id'));
        $this->verify();
        $this->put('enabled', '1');
    }

    private function http()
    {
        return Http::withToken((string) $this->secret('token'))->acceptJson()->timeout(40);
    }

    protected function verify(): void
    {
        $response = $this->http()->get(self::API.'/rest/v1.1/sites/'.$this->setting('user_id'));
        if ($response->failed()) {
            self::fail($response, $this->name());
        }
        $this->put('account', parse_url((string) $response->json('URL'), PHP_URL_HOST) ?: (string) $response->json('name'));
        $this->put('account_url', (string) $response->json('URL'));
    }

    protected function publish(Payload $payload): array
    {
        $e = fn (string $s) => htmlspecialchars($s, ENT_QUOTES | ENT_HTML5);
        $html = '';
        if ($payload->image) {
            $html .= '<figure><img src="'.$e($payload->image).'" alt="'.$e($payload->title).'" /></figure>';
        }
        if ($payload->summary !== '') {
            $html .= '<p><strong>'.$e($payload->summary).'</strong></p>';
        }
        foreach ($payload->intro as $p) {
            $html .= '<p>'.$e($p).'</p>';
        }
        if ($payload->bullets) {
            $html .= '<ul>'.implode('', array_map(fn ($b) => '<li>'.$e($b).'</li>', $payload->bullets)).'</ul>';
        }
        $html .= '<p><a href="'.$e($payload->url).'">'.$e($payload->cta).' on TripSpoiler →</a></p>';

        $response = $this->http()->asForm()->post(self::API.'/rest/v1.1/sites/'.$this->setting('user_id').'/posts/new', [
            'title' => $payload->title,
            'content' => $html,
            'tags' => implode(',', array_slice($payload->tags, 0, 10)),
            'status' => 'publish',
            'format' => 'standard',
        ]);
        if ($response->failed()) {
            self::fail($response, $this->name());
        }

        return [(string) $response->json('ID'), $response->json('URL')];
    }

    protected function remove(ChannelPost $post): void
    {
        $response = $this->http()->post(self::API.'/rest/v1.1/sites/'.$this->setting('user_id').'/posts/'.$post->remote_id.'/delete');
        if ($response->failed() && $response->status() !== 404) {
            self::fail($response, $this->name());
        }
    }

    public function disconnect(): void
    {
        parent::disconnect();
        $this->putSecret('token', null);
    }
}
