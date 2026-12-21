<?php

namespace App\Services\Channels;

use App\Models\ChannelPost;
use Illuminate\Support\Facades\Http;

/**
 * WordPress.com (ücretsiz blog; REST API v1.1, OAuth2). Giriş: developer.wordpress.com/apps'te uygulama (client id +
 * secret) › "WordPress.com'a bağlan" › blogu seç, onayla; anahtarın süresi dolmaz.
 * Kurallar "yalnızca trafik çekmek için" blogları yasakladığı için gönderi DOLU: öne çıkan görsel (WordPress'e yüklenir), özet, ilk paragraflar,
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
        $site = self::API.'/rest/v1.1/sites/'.$this->setting('user_id');

        // Resim WordPress'e yüklenir ve "öne çıkan görsel" olur: tema yazının başında düzgün gösterir, Reader kartında da çıkar
        $mediaId = null;
        if ($payload->image) {
            try {
                $media = $this->http()->asForm()->post($site.'/media/new', ['media_urls' => [$payload->image]]);
                $mediaId = $media->successful() ? ($media->json('media.0.ID') ?: null) : null;
                if ($mediaId) {
                    $this->http()->asForm()->post($site.'/media/'.$mediaId, ['alt' => $payload->title, 'title' => $payload->title]);
                }
            } catch (\Throwable) {
                // resimsiz de gider
            }
        }

        // Gutenberg blokları: tema bunları kendi genişliğinde, ortalı gösterir
        $e = fn (string $s) => htmlspecialchars($s, ENT_QUOTES | ENT_HTML5);
        $p = fn (string $html) => "<!-- wp:paragraph -->\n<p>".$html."</p>\n<!-- /wp:paragraph -->\n\n";
        $html = '';
        if ($payload->summary !== '') {
            $html .= $p('<strong>'.$e($payload->summary).'</strong>');
        }
        foreach ($payload->intro as $para) {
            $html .= $p($e($para));
        }
        if ($payload->bullets) {
            $html .= "<!-- wp:list -->\n<ul class=\"wp-block-list\">"
                .implode('', array_map(fn ($b) => "<!-- wp:list-item -->\n<li>".$e($b)."</li>\n<!-- /wp:list-item -->", $payload->bullets))
                ."</ul>\n<!-- /wp:list -->\n\n";
        }
        $html .= "<!-- wp:buttons -->\n<div class=\"wp-block-buttons\"><!-- wp:button -->\n<div class=\"wp-block-button\"><a class=\"wp-block-button__link wp-element-button\" href=\"".$e($payload->url).'">'
            .$e($payload->cta)." on TripSpoiler →</a></div>\n<!-- /wp:button --></div>\n<!-- /wp:buttons -->";

        // Kategori: tür + şehir (etiketlerin ilki şehir adıdır)
        $city = $payload->tags[0] ?? '';
        $categories = array_filter([
            $payload->kind === 'activity' ? 'Things to Do' : 'Travel Guides',
            strcasecmp($city, 'travel') ? $city : null,
        ]);

        $response = $this->http()->asForm()->post($site.'/posts/new', array_filter([
            'title' => $payload->title,
            'content' => $html,
            'excerpt' => $payload->summary,
            'tags' => implode(',', array_slice($payload->tags, 0, 10)),
            'categories' => implode(',', $categories),
            'featured_image' => $mediaId ? (string) $mediaId : null,
            'status' => 'publish',
            'format' => 'standard',
        ]));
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
