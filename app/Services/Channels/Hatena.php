<?php

namespace App\Services\Channels;

use App\Models\ChannelPost;
use Illuminate\Support\Facades\Http;

/**
 * Hatena Blog (Japonya'nın büyük blog sitesi; ücretsiz AtomPub API). Giriş: Hatena ID + blog adresi + API anahtarı
 * (Blog › 設定 › 詳細設定 › AtomPub). Gönderiler JAPONCA: başlık, kısa özet, yazının ilk paragrafları, resim ve
 * "続きを読む" bağlantısı (sitenin /ja/ sayfası). Japoncası olmayan kayıt gitmez.
 */
class Hatena extends Channel
{
    public function key(): string
    {
        return 'hatena';
    }

    public function name(): string
    {
        return 'Hatena Blog';
    }

    public function color(): string
    {
        return '#00A4DE';
    }

    public function icon(): string
    {
        return '<rect x="3" y="3" width="18" height="18" rx="4" /><path d="M8 7v10M8 12h4a2.5 2.5 0 0 0 0-5H8M16 15.5v.5" />';
    }

    public function locale(): string
    {
        return 'ja';
    }

    public function strictLocale(): bool
    {
        return true;
    }

    public function steps(): array
    {
        return [
            __('hatena.ne.jp\'de Hatena ID aç, sonra blog.hatena.ne.jp\'de blog oluştur (ör. tripspoiler.hatenablog.com).'),
            __('Blog › 設定 (Ayarlar) › 詳細設定 (Gelişmiş) › en altta "AtomPub" bölümündeki API キー\'yi kopyala.'),
            __('Hatena ID, blog adresi ve API anahtarını aşağıya yaz, "Kaydet ve bağlan".'),
        ];
    }

    public function fields(): array
    {
        return [
            'hatena_id' => [__('Hatena ID'), false, null, 'tripspoiler'],
            'blog' => [__('Blog adresi'), false, __('Alan adı, https olmadan.'), 'tripspoiler.hatenablog.com'],
            'api_key' => [__('API anahtarı'), true],
        ];
    }

    private function endpoint(): string
    {
        $id = trim((string) $this->setting('hatena_id'));
        $blog = preg_replace('#^https?://#', '', rtrim(trim((string) $this->setting('blog')), '/'));
        if (! preg_match('/^[A-Za-z0-9_-]+$/', $id) || ! preg_match('/^[a-z0-9.-]+\.[a-z]{2,}$/i', $blog)) {
            throw new \RuntimeException(__('Hatena ID ya da blog adresi geçersiz.'));
        }

        return 'https://blog.hatena.ne.jp/'.$id.'/'.$blog.'/atom';
    }

    private function http()
    {
        return Http::withBasicAuth((string) $this->setting('hatena_id'), (string) $this->secret('api_key'))->timeout(30);
    }

    protected function verify(): void
    {
        $response = $this->http()->get($this->endpoint());
        if ($response->failed()) {
            self::fail($response, $this->name());
        }
        $blog = preg_replace('#^https?://#', '', rtrim((string) $this->setting('blog'), '/'));
        $this->put('account', $blog);
        $this->put('account_url', 'https://'.$blog);
    }

    protected function publish(Payload $payload): array
    {
        $e = fn (string $s) => htmlspecialchars($s, ENT_QUOTES | ENT_HTML5);
        $html = '';
        if ($payload->image) {
            $html .= '<p><img src="'.$e($payload->image).'" alt="'.$e($payload->title).'"></p>';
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
        $html .= '<p><a href="'.$e($payload->url).'">'.$e($payload->cta).' →</a></p>';

        $categories = implode('', array_map(fn ($t) => '<category term="'.$e($t).'" />', array_slice($payload->tags, 0, 8)));
        $xml = '<?xml version="1.0" encoding="utf-8"?>'
            .'<entry xmlns="http://www.w3.org/2005/Atom" xmlns:app="http://www.w3.org/2007/app">'
            .'<title>'.$e($payload->title).'</title>'
            .'<content type="text/html">'.$e($html).'</content>'
            .$categories
            .'<app:control><app:draft>no</app:draft></app:control>'
            .'</entry>';

        $response = $this->http()->withBody($xml, 'application/xml')->post($this->endpoint().'/entry');
        if ($response->failed()) {
            self::fail($response, $this->name());
        }
        $doc = @simplexml_load_string($response->body());
        $edit = $alternate = null;
        foreach ($doc?->link ?? [] as $link) {
            if ((string) $link['rel'] === 'edit') {
                $edit = (string) $link['href'];
            }
            if ((string) $link['rel'] === 'alternate') {
                $alternate = (string) $link['href'];
            }
        }
        if (! $edit) {
            throw new \RuntimeException(__('Hatena gönderi adresi dönmedi.'));
        }

        return [$edit, $alternate];
    }

    protected function remove(ChannelPost $post): void
    {
        // remote_id = Hatena'nın verdiği düzenleme adresi; yalnızca bu blogun adresi silinir
        if (! str_starts_with($post->remote_id, $this->endpoint().'/entry/')) {
            throw new \RuntimeException(__('Bu gönderi bu Hatena bloguna ait değil.'));
        }
        $response = $this->http()->delete($post->remote_id);
        if ($response->failed() && $response->status() !== 404) {
            self::fail($response, $this->name());
        }
    }
}
