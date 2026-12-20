<?php

namespace App\Services\Channels;

use App\Models\ChannelPost;
use Illuminate\Support\Facades\Http;

/**
 * Bluesky (AT Protocol, ücretsiz). Giriş: kullanıcı adı + uygulama şifresi (Ayarlar › Gizlilik ve güvenlik ›
 * Uygulama şifreleri). Gönderi: başlık + hashtag'ler (300 karakter), altında resimli bağlantı kartı (siteye gider).
 */
class Bluesky extends Channel
{
    public const API = 'https://bsky.social/xrpc';

    public function key(): string
    {
        return 'bluesky';
    }

    public function name(): string
    {
        return 'Bluesky';
    }

    public function color(): string
    {
        return '#1185fe';
    }

    public function icon(): string
    {
        return '<path d="M12 11c-1.5-3-5.5-7.5-8-7.5-1 0-1.5.8-1.5 2.5 0 1.2.6 5.7 1.5 6.5 1.5 1.3 4 1.2 5.5.5-3 .8-5 2.5-2 5.5 2.5 2.5 4 0 4.5-2 .5 2 2 4.5 4.5 2 3-3 1-4.7-2-5.5 1.5.7 4 .8 5.5-.5.9-.8 1.5-5.3 1.5-6.5 0-1.7-.5-2.5-1.5-2.5-2.5 0-6.5 4.5-8 7.5Z" />';
    }

    public function steps(): array
    {
        return [
            __('bsky.app adresinde hesap aç (ör. tripspoiler.bsky.social); profil resmi ve açıklamayı ekle.'),
            __('Ayarlar › Gizlilik ve güvenlik › Uygulama şifreleri › "Uygulama şifresi ekle" (ad: TripSpoiler).'),
            __('Kullanıcı adını ve çıkan uygulama şifresini aşağıya yaz, Kaydet.'),
        ];
    }

    public function fields(): array
    {
        return [
            'handle' => [__('Kullanıcı adı'), false, null, 'tripspoiler.bsky.social'],
            'app_password' => [__('Uygulama şifresi'), true, __('Asıl şifren değil; "xxxx-xxxx-xxxx-xxxx" biçimindeki uygulama şifresi.')],
        ];
    }

    protected function verify(): void
    {
        $session = $this->session();
        $this->put('account', '@'.$session['handle']);
        $this->put('account_url', 'https://bsky.app/profile/'.$session['handle']);
    }

    /** @return array{accessJwt: string, did: string, handle: string} */
    private function session(): array
    {
        $response = Http::acceptJson()->timeout(20)->post(self::API.'/com.atproto.server.createSession', [
            'identifier' => ltrim((string) $this->setting('handle'), '@'),
            'password' => $this->secret('app_password'),
        ]);
        if ($response->failed()) {
            self::fail($response, 'Bluesky');
        }

        return $response->json();
    }

    protected function publish(Payload $payload): array
    {
        $session = $this->session();
        $http = Http::withToken($session['accessJwt'])->acceptJson()->timeout(30);

        $external = [
            'uri' => $payload->url,
            'title' => self::fit($payload->title, 290),
            'description' => self::fit($payload->summary, 290),
        ];
        if ($payload->image) {
            try {
                $bytes = $this->jpeg($payload->image, 1200, 950_000);
                $blob = $http->withBody($bytes, 'image/jpeg')->post(self::API.'/com.atproto.repo.uploadBlob');
                if ($blob->successful()) {
                    $external['thumb'] = $blob->json('blob');
                }
            } catch (\Throwable) {
                // resimsiz kart da olur
            }
        }

        // metin: başlık + hashtag'ler (300 karakter sınırı); hashtag'ler tıklanır olsun diye "facet" olarak işaretlenir
        $tags = $payload->hashtags(5);
        $text = self::fit($payload->title, 200);
        $facets = [];
        foreach ($tags as $i => $tag) {
            $add = ($i === 0 ? "\n\n" : ' ').'#'.$tag;
            if (mb_strlen($text.$add) > 295) {
                break;
            }
            $start = strlen($text) + strlen($add) - strlen('#'.$tag);
            $text .= $add;
            $facets[] = [
                'index' => ['byteStart' => $start, 'byteEnd' => $start + strlen('#'.$tag)],
                'features' => [['$type' => 'app.bsky.richtext.facet#tag', 'tag' => $tag]],
            ];
        }

        $response = Http::withToken($session['accessJwt'])->acceptJson()->timeout(30)->post(self::API.'/com.atproto.repo.createRecord', [
            'repo' => $session['did'],
            'collection' => 'app.bsky.feed.post',
            'record' => [
                '$type' => 'app.bsky.feed.post',
                'text' => $text,
                'facets' => $facets,
                'langs' => ['en'],
                'createdAt' => now()->utc()->format('Y-m-d\TH:i:s.v\Z'),
                'embed' => ['$type' => 'app.bsky.embed.external', 'external' => $external],
            ],
        ]);
        if ($response->failed()) {
            self::fail($response, 'Bluesky');
        }
        $uri = (string) $response->json('uri');
        $rkey = substr($uri, strrpos($uri, '/') + 1);

        return [$uri, 'https://bsky.app/profile/'.$session['handle'].'/post/'.$rkey];
    }

    protected function remove(ChannelPost $post): void
    {
        $session = $this->session();
        $response = Http::withToken($session['accessJwt'])->acceptJson()->timeout(20)->post(self::API.'/com.atproto.repo.deleteRecord', [
            'repo' => $session['did'],
            'collection' => 'app.bsky.feed.post',
            'rkey' => substr($post->remote_id, strrpos($post->remote_id, '/') + 1),
        ]);
        if ($response->failed()) {
            self::fail($response, 'Bluesky');
        }
    }
}
