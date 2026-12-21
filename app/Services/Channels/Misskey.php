<?php

namespace App\Services\Channels;

use App\Models\ChannelPost;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Misskey (Japonya'nın büyük açık ağı; misskey.io). Giriş MiAuth ile: "Misskey'e bağlan" › izin ver; anahtarın süresi
 * dolmaz. Gönderiler JAPONCA (sitedeki Japonca çeviri ve /ja/ sayfası); Japoncası olmayan kayıt gönderilmez. Hesap bot olarak
 * işaretlenir ve gönderiler "home" görünürlüğüyle gider (profilde ve takipçilerde görünür, yerel/genel akışı doldurmaz).
 */
class Misskey extends Channel
{
    public const PERMISSIONS = 'read:account,write:account,write:notes,write:drive';

    public function key(): string
    {
        return 'misskey';
    }

    public function name(): string
    {
        return 'Misskey';
    }

    public function color(): string
    {
        return '#86B300';
    }

    public function icon(): string
    {
        return '<path d="M4 18V7.5a2 2 0 0 1 3.6-1.2L12 12l4.4-5.7A2 2 0 0 1 20 7.5V18" /><circle cx="19" cy="18" r="1.5" />';
    }

    public function locale(): string
    {
        return 'ja';
    }

    /** Yalnızca Japonca çevirisi olan bloglar (İngilizce gönderi Japon hesabında iyi durmaz) */
    public function queue()
    {
        return parent::queue()->whereNotNull('title->ja')->where('title->ja', '!=', '');
    }

    /** Yalnızca Japonca çevirisi olan aktiviteler */
    public function activityQueue()
    {
        return parent::activityQueue()->whereNotNull('name->ja')->where('name->ja', '!=', '');
    }

    /** Elle gönderimde de Japoncası olmayan gitmez */
    public function send(\App\Models\Blog|\App\Models\Activity $item, bool $manual = false): \App\Models\ChannelPost
    {
        $field = $item instanceof \App\Models\Blog ? 'title' : 'name';
        if (blank($item->getTranslation($field, 'ja', false))) {
            $post = new \App\Models\ChannelPost(['channel' => $this->key(), 'manual' => $manual]);
            $post->error = __('Bu kaydın Japonca çevirisi yok; Misskey\'e yalnızca Japonca gönderilir.');

            return $post;
        }

        return parent::send($item, $manual);
    }

    public function usesOAuth(): bool
    {
        return true;
    }

    public function connectLabel(): string
    {
        return __('Misskey\'e bağlan');
    }

    public function steps(): array
    {
        return [
            __('misskey.io\'da hesap aç (mail doğrulaması ve robot kontrolü var).'),
            __('Sunucu adresini aşağıya yaz, Kaydet; sonra "Misskey\'e bağlan" › açılan sayfada izin ver (許可).'),
            __('Gönderiler Japonca gider (sitedeki Japonca çeviri ve sayfa). Hesap bot olarak işaretlenir.'),
        ];
    }

    public function fields(): array
    {
        return [
            'instance' => [__('Sunucu adresi'), false, __('Hesabı açtığın sunucu.'), 'https://misskey.io'],
        ];
    }

    public function connected(): bool
    {
        return filled($this->setting('account')) && filled($this->secret('token'));
    }

    private function base(): string
    {
        $raw = (string) $this->setting('instance');
        $host = parse_url(str_contains($raw, '://') ? $raw : 'https://'.$raw, PHP_URL_HOST);
        if (! $host || ! preg_match('/^[a-z0-9.-]+\.[a-z]{2,}$/i', $host)) {
            throw new \RuntimeException(__('Sunucu adresi geçersiz (ör. https://misskey.io).'));
        }

        return 'https://'.strtolower($host);
    }

    public function redirectUri(): string
    {
        return route('channels.callback', 'misskey');
    }

    public function authorizeUrl(string $state): string
    {
        $session = (string) Str::uuid();
        $this->put('session', $session);

        return $this->base().'/miauth/'.$session.'?'.http_build_query([
            'name' => 'TripSpoiler',
            'icon' => rtrim(config('site.url'), '/').'/logo-master-1024x1024.png',
            'callback' => $this->redirectUri().'?'.http_build_query(['state' => $state]),
            'permission' => self::PERMISSIONS,
        ]);
    }

    public function handleCallback(string $code): void
    {
        if (! hash_equals((string) $this->setting('session'), $code)) {
            throw new \RuntimeException(__('Misskey oturumu eşleşmedi, tekrar bağlan.'));
        }
        $response = Http::acceptJson()->timeout(20)->post($this->base().'/api/miauth/'.$code.'/check');
        if ($response->failed() || ! $response->json('ok') || ! $response->json('token')) {
            self::fail($response, $this->name());
        }
        $this->putSecret('token', (string) $response->json('token'));
        $this->put('session', null);
        $this->verify();
        // otomatik hesap olduğunu belirt (sunucu kuralları)
        try {
            $this->api('i/update', ['isBot' => true]);
        } catch (\Throwable) {
        }
        $this->put('enabled', '1');
    }

    private function api(string $endpoint, array $data = []): array
    {
        $response = Http::acceptJson()->timeout(30)->post($this->base().'/api/'.$endpoint, $data + ['i' => $this->secret('token')]);
        if ($response->failed()) {
            self::fail($response, $this->name());
        }

        return $response->json() ?? [];
    }

    protected function verify(): void
    {
        $me = $this->api('i');
        $host = parse_url($this->base(), PHP_URL_HOST);
        $this->put('account', '@'.$me['username'].'@'.$host);
        $this->put('account_url', $this->base().'/@'.$me['username']);
    }

    protected function publish(Payload $payload): array
    {
        $fileIds = [];
        if ($payload->image) {
            try {
                $response = Http::acceptJson()->timeout(60)
                    ->attach('file', $this->jpeg($payload->image, 1600, 8_000_000), 'tripspoiler.jpg', ['Content-Type' => 'image/jpeg'])
                    ->post($this->base().'/api/drive/files/create', ['i' => $this->secret('token'), 'name' => Str::limit(Str::slug($payload->title) ?: 'tripspoiler', 60, '').'.jpg']);
                if ($response->successful() && $response->json('id')) {
                    $fileIds[] = (string) $response->json('id');
                }
            } catch (\Throwable) {
                // resimsiz de gider
            }
        }

        $text = $payload->title;
        if ($payload->summary !== '') {
            $text .= "\n\n".self::fit($payload->summary, 600);
        }
        foreach ($payload->bullets as $b) {
            $text .= "\n・".$b;
        }
        $text .= "\n\n".$payload->cta.': '.$payload->url;
        $tags = $payload->hashtags(6);
        if ($tags) {
            // Misskey etiketinden sonra boşluk olmalı; Japonca etiketler de çalışır
            $text .= "\n\n".implode(' ', array_map(fn ($t) => '#'.$t, $tags));
        }

        $note = $this->api('notes/create', array_filter([
            'text' => Str::limit($text, 2900),
            'fileIds' => $fileIds ?: null,
            'visibility' => 'home',
        ]));
        $id = (string) ($note['createdNote']['id'] ?? '');

        return [$id, $id ? $this->base().'/notes/'.$id : null];
    }

    protected function remove(ChannelPost $post): void
    {
        try {
            $this->api('notes/delete', ['noteId' => $post->remote_id]);
        } catch (\RuntimeException $e) {
            if (! str_contains($e->getMessage(), 'NO_SUCH_NOTE')) {
                throw $e;
            }
        }
    }

    public function disconnect(): void
    {
        parent::disconnect();
        $this->putSecret('token', null);
    }
}
