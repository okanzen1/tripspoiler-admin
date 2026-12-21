<?php

namespace App\Services\Channels;

use App\Models\ChannelPost;
use Illuminate\Support\Facades\Http;

/**
 * livedoor Blog (Japonya'nın büyük ücretsiz blog sitesi; AtomPub API, ücretsiz). Giriş: livedoor ID + blog adı +
 * API anahtarı (ブログ設定 › その他 › API Key › "AtomPub用パスワード"; süresi dolmaz). Gönderiler JAPONCA (sitedeki
 * Japonca çeviri ve /ja/ sayfası); Japoncası olmayan kayıt gönderilmez. Kurallar aşırı reklamı yasakladığı için gönderi
 * DOLU: resim (livedoor'a yüklenir), özet, yazının ilk paragrafları, maddeler, en sonda "続きを読む" bağlantısı.
 */
class Livedoor extends Channel
{
    public const API = 'https://livedoor.blogcms.jp/atompub/';

    public function key(): string
    {
        return 'livedoor';
    }

    public function name(): string
    {
        return 'livedoor Blog';
    }

    public function color(): string
    {
        return '#2DB400';
    }

    public function icon(): string
    {
        return '<path d="M5 4v16h14" /><path d="M9 4v12h10" />';
    }

    public function locale(): string
    {
        return 'ja';
    }

    /** Yalnızca Japonca çevirisi olan kayıtlar gider */
    public function strictLocale(): bool
    {
        return true;
    }

    public function steps(): array
    {
        return [
            __('livedoor.com\'da livedoor ID al ve ücretsiz blog aç (ör. blog.livedoor.jp/tripspoiler).'),
            __('Blog yönetimi › ブログ設定 › その他 › API Key › "発行する" ile AtomPub şifresini (10 karakter) al.'),
            __('livedoor ID, blog adı (adresteki kısım) ve API anahtarını aşağıya yaz, Kaydet.'),
            __('Gönderiler Japonca gider (sitedeki Japonca çeviri ve sayfa).'),
        ];
    }

    public function fields(): array
    {
        return [
            'livedoor_id' => [__('livedoor ID'), false],
            'blog_name' => [__('Blog adı'), false, __('blog.livedoor.jp/BURASI/ adresindeki kısım.'), 'tripspoiler'],
            'api_key' => [__('API anahtarı (AtomPub用パスワード)'), true],
        ];
    }

    private function blog(): string
    {
        $name = trim((string) $this->setting('blog_name'), " /\t");
        if (! preg_match('/^[a-z0-9_-]+$/i', $name)) {
            throw new \RuntimeException(__('Blog adı geçersiz (ör. tripspoiler).'));
        }

        return $name;
    }

    private function http()
    {
        return Http::withBasicAuth((string) $this->setting('livedoor_id'), (string) $this->secret('api_key'))->timeout(60);
    }

    /** Atom cevabından alan okur (ad alanlarını yok sayar) */
    private static function xml(string $body): \SimpleXMLElement
    {
        $xml = @simplexml_load_string($body);
        if (! $xml) {
            throw new \RuntimeException(__('livedoor cevabı okunamadı.'));
        }

        return $xml;
    }

    protected function verify(): void
    {
        $response = $this->http()->get(self::API.$this->blog().'/article');
        if ($response->failed()) {
            self::fail($response, $this->name());
        }
        $this->put('account', 'blog.livedoor.jp/'.$this->blog());
        $this->put('account_url', 'https://blog.livedoor.jp/'.$this->blog().'/');
    }

    protected function publish(Payload $payload): array
    {
        $e = fn (string $s) => htmlspecialchars($s, ENT_QUOTES | ENT_HTML5);

        // Resim livedoor'a yüklenir (dış resim yerine kendi sunucusundan gösterir)
        $image = null;
        if ($payload->image) {
            try {
                $up = $this->http()->withBody($this->jpeg($payload->image, 1600, 8_000_000), 'image/jpeg')
                    ->post(self::API.$this->blog().'/image');
                if ($up->successful()) {
                    $entry = self::xml($up->body());
                    $image = (string) ($entry->content['src'] ?? '');
                    if ($image === '') {
                        foreach ($entry->link as $link) {
                            if ((string) $link['rel'] === 'alternate' || str_starts_with((string) $link['type'], 'image/')) {
                                $image = (string) $link['href'];
                                break;
                            }
                        }
                    }
                }
            } catch (\Throwable) {
                // resimsiz de gider
            }
            $image = self::safeUrl($image ?: null) ?? $payload->image;
        }

        $html = '';
        if ($image) {
            $html .= '<p><img src="'.$e($image).'" alt="'.$e($payload->title).'" style="max-width:100%;height:auto" /></p>';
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
        $html .= '<p><a href="'.$e($payload->url).'" target="_blank" rel="noopener">▶ '.$e($payload->cta).'（TripSpoiler）</a></p>';
        $tags = $payload->hashtags(5);
        if ($tags) {
            $html .= '<p>'.$e(implode(' ', array_map(fn ($t) => '#'.$t, $tags))).'</p>';
        }

        $category = $payload->kind === 'activity' ? '観光・ツアー' : '旅行ガイド';
        $entry = '<?xml version="1.0" encoding="utf-8"?>'
            .'<entry xmlns="http://www.w3.org/2005/Atom">'
            .'<title>'.$e($payload->title).'</title>'
            .'<category term="'.$e($category).'" />'
            .'<content type="text/html" xml:lang="ja">'.$e($html).'</content>'
            .'</entry>';

        $response = $this->http()->withBody($entry, 'application/atom+xml;type=entry')->post(self::API.$this->blog().'/article');
        if ($response->failed()) {
            self::fail($response, $this->name());
        }
        $xml = self::xml($response->body());
        $id = '';
        $url = null;
        foreach ($xml->link as $link) {
            $rel = (string) $link['rel'];
            if ($rel === 'edit' && preg_match('#/article/(\d+)#', (string) $link['href'], $m)) {
                $id = $m[1];
            }
            if ($rel === 'alternate') {
                $url = (string) $link['href'];
            }
        }
        if ($id === '' && preg_match('#(\d+)\s*$#', (string) $xml->id, $m)) {
            $id = $m[1];
        }
        if ($id === '') {
            throw new \RuntimeException(__('livedoor yazısı oluşmadı.'));
        }

        return [$id, self::safeUrl($url) ?? 'https://blog.livedoor.jp/'.$this->blog().'/archives/'.$id.'.html'];
    }

    protected function remove(ChannelPost $post): void
    {
        $response = $this->http()->delete(self::API.$this->blog().'/article/'.$post->remote_id);
        if ($response->failed() && $response->status() !== 404) {
            self::fail($response, $this->name());
        }
    }
}
