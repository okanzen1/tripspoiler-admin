<?php

namespace App\Services\Channels;

use App\Models\ChannelPost;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Plurk (Tayvan'ın büyük sosyal ağı; API ücretsiz, OAuth 1.0a). Giriş: plurk.com/PlurkApp/register'da uygulama aç;
 * uygulama sayfasındaki App Key/Secret ve kendi hesabın için üretilen Access Token/Secret panele yazılır (süresi dolmaz).
 * Gönderiler ÇİNCE (sitedeki Çince çeviri + /zh/ sayfası); Çincesi olmayan kayıt gönderilmez. Resim Plurk'e yüklenir,
 * adresi metnin başına konur (Plurk bunu küçük resim olarak gösterir). Bir plurk en fazla 360 karakter.
 */
class Plurk extends Channel
{
    public const API = 'https://www.plurk.com/APP/';

    public function key(): string
    {
        return 'plurk';
    }

    public function name(): string
    {
        return 'Plurk';
    }

    public function color(): string
    {
        return '#FF574D';
    }

    public function icon(): string
    {
        return '<circle cx="12" cy="12" r="9" /><circle cx="9" cy="10.5" r="1" /><circle cx="15" cy="10.5" r="1" /><path d="M9 14.5c1.7 1.3 4.3 1.3 6 0" />';
    }

    public function locale(): string
    {
        return 'zh';
    }

    /** Yalnızca Çince çevirisi olan kayıtlar gider */
    public function strictLocale(): bool
    {
        return true;
    }

    public function steps(): array
    {
        return [
            __('plurk.com\'da hesap aç (ör. tripspoiler); profil resmi ve açıklamayı ekle.'),
            __('plurk.com/PlurkApp/register › uygulama aç: ad TripSpoiler, tür "第三方網站" (Third-party web site), adres https://tripspoiler.com. Kaydet.'),
            __('Uygulama sayfasında App Key ve App Secret çıkar; "Test Console"/"產生 Token" ile kendi hesabın için Access Token ve Token Secret üret. Dördünü aşağıya yaz, Kaydet.'),
            __('Gönderiler Çince gider (sitedeki Çince çeviri ve sayfa).'),
        ];
    }

    public function fields(): array
    {
        return [
            'app_key' => [__('App Key'), false],
            'app_secret' => [__('App Secret'), true],
            'token' => [__('Access Token'), false],
            'token_secret' => [__('Token Secret'), true],
        ];
    }

    /** OAuth 1.0a (HMAC-SHA1) imzalı istek; çok parçalı yüklemede form alanları imzaya girmez */
    private function call(string $endpoint, array $form = [], ?array $file = null): array
    {
        $url = self::API.$endpoint;
        $oauth = [
            'oauth_consumer_key' => (string) $this->setting('app_key'),
            'oauth_nonce' => Str::random(32),
            'oauth_signature_method' => 'HMAC-SHA1',
            'oauth_timestamp' => (string) time(),
            'oauth_token' => (string) $this->setting('token'),
            'oauth_version' => '1.0',
        ];
        $params = $oauth + ($file ? [] : $form);
        ksort($params);
        $enc = fn ($v) => rawurlencode((string) $v);
        $base = 'POST&'.$enc($url).'&'.$enc(implode('&', array_map(fn ($k, $v) => $enc($k).'='.$enc($v), array_keys($params), $params)));
        $key = $enc($this->secret('app_secret')).'&'.$enc($this->secret('token_secret'));
        $oauth['oauth_signature'] = base64_encode(hash_hmac('sha1', $base, $key, true));
        $header = 'OAuth '.implode(', ', array_map(fn ($k, $v) => $k.'="'.$enc($v).'"', array_keys($oauth), $oauth));

        $http = Http::withHeaders(['Authorization' => $header])->acceptJson()->timeout(60);
        $response = $file
            ? $http->attach($file[0], $file[1], $file[2], ['Content-Type' => 'image/jpeg'])->post($url, $form)
            : $http->asForm()->post($url, $form);
        if ($response->failed()) {
            self::fail($response, $this->name());
        }

        return $response->json() ?? [];
    }

    protected function verify(): void
    {
        $me = $this->call('Users/me');
        if (empty($me['nick_name'])) {
            throw new \RuntimeException(__('Plurk hesabı okunamadı.'));
        }
        $this->put('account', '@'.$me['nick_name']);
        $this->put('account_url', 'https://www.plurk.com/'.$me['nick_name']);
    }

    protected function publish(Payload $payload): array
    {
        $image = null;
        if ($payload->image) {
            try {
                $up = $this->call('Timeline/uploadPicture', [], ['image', $this->jpeg($payload->image, 1600, 8_000_000), 'tripspoiler.jpg']);
                $image = $up['full'] ?? null;
            } catch (\Throwable) {
                // resimsiz de gider
            }
        }

        // 360 karakter: resim adresi + başlık + özet + bağlantı + etiketler; sığmazsa önce özet kısalır
        $tags = implode(' ', array_map(fn ($t) => '#'.$t, $payload->hashtags(3)));
        $head = ($image ? $image."\n" : '').$payload->title."\n\n";
        $tail = $payload->cta.': '.$payload->url.($tags ? "\n".$tags : '');
        $room = 360 - mb_strlen($head.$tail) - 2;
        $summary = $payload->summary !== '' && $room > 30 ? self::fit($payload->summary, $room)."\n\n" : '';
        $content = $head.$summary.$tail;
        if (mb_strlen($content) > 360) {
            $content = $head.$payload->cta.': '.$payload->url; // çok uzun başlıkta etiketsiz
        }

        $plurk = $this->call('Timeline/plurkAdd', [
            'content' => $content,
            'qualifier' => 'shares',
            'lang' => 'cn',
        ]);
        $id = (string) ($plurk['plurk_id'] ?? '');
        if ($id === '') {
            throw new \RuntimeException(__('Plurk gönderisi oluşmadı.'));
        }

        return [$id, 'https://www.plurk.com/p/'.base_convert($id, 10, 36)];
    }

    protected function remove(ChannelPost $post): void
    {
        try {
            $this->call('Timeline/plurkDelete', ['plurk_id' => $post->remote_id]);
        } catch (\RuntimeException $e) {
            if (! str_contains($e->getMessage(), 'not found')) {
                throw $e;
            }
        }
    }
}
