<?php

namespace App\Services\Channels;

use App\Models\ChannelPost;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Mastodon (ücretsiz, açık API). Giriş: sunucu adresi + erişim anahtarı (Tercihler › Geliştirme › Yeni uygulama).
 * Gönderi: resim + başlık, kısa açıklama, bağlantı, hashtag'ler (500 karakter).
 */
class Mastodon extends Channel
{
    public function key(): string
    {
        return 'mastodon';
    }

    public function name(): string
    {
        return 'Mastodon';
    }

    public function color(): string
    {
        return '#6364ff';
    }

    public function icon(): string
    {
        return '<path d="M20.5 8.5c0-4-2.6-5.2-2.6-5.2C16.5 2.7 14.2 2.5 12 2.5s-4.5.2-5.9.8c0 0-2.6 1.2-2.6 5.2 0 3.5-.2 7.7 2.4 9.2 1.7 1 4.5 1.5 7 1.2 1.6-.2 2.6-.6 2.6-.6l-.1-1.6s-1.9.6-4.1.5c-2.1-.1-2.4-1.7-2.4-1.7 2 .5 4.1.5 6 .2 2.6-.3 5-1.9 5.3-3.4.4-2.3.3-5.6.3-5.6Z" /><path d="M8 12V8.6c0-1.5 2.5-1.6 2.5 0V11M16 12V8.6c0-1.5-2.5-1.6-2.5 0V11" />';
    }

    public function steps(): array
    {
        return [
            __('mastodon.social adresinde hesap aç; profil resmi ve açıklamayı ekle. Tercihler › Profil\'de "Bu bir bot hesabıdır"ı işaretle (kurallar gereği).'),
            __('Tercihler › Geliştirme › "Yeni uygulama": ad TripSpoiler; izinler: write:statuses, write:media, read:accounts. Kaydet.'),
            __('Uygulamayı aç, "Erişim anahtarın" (access token) kodunu ve sunucu adresini aşağıya yaz, Kaydet.'),
        ];
    }

    public function fields(): array
    {
        return [
            'instance' => [__('Sunucu adresi'), false, __('Hesabı açtığın sunucu.'), 'https://mastodon.social'],
            'access_token' => [__('Erişim anahtarı'), true],
        ];
    }

    /** Sunucu adresi: yalnızca https ve alan adı (anahtar başka bir yere ya da şifresiz bağlantıyla gitmesin) */
    protected function base(): string
    {
        $host = parse_url(str_contains((string) $this->setting('instance'), '://') ? (string) $this->setting('instance') : 'https://'.$this->setting('instance'), PHP_URL_HOST);
        if (! $host || ! preg_match('/^[a-z0-9.-]+\.[a-z]{2,}$/i', $host)) {
            throw new \RuntimeException(__('Sunucu adresi geçersiz (ör. https://mastodon.social).'));
        }

        return 'https://'.strtolower($host);
    }

    protected function http()
    {
        return Http::withToken((string) $this->secret('access_token'))->acceptJson()->timeout(30);
    }

    protected function verify(): void
    {
        $response = $this->http()->get($this->base().'/api/v1/accounts/verify_credentials');
        if ($response->failed()) {
            self::fail($response, $this->name());
        }
        $this->put('account', '@'.$response->json('acct').'@'.parse_url($this->base(), PHP_URL_HOST));
        $this->put('account_url', $response->json('url'));
    }

    /** Resim yükleme adresi (Pixelfed v1 kullanır) */
    protected function mediaPath(): string
    {
        return '/api/v2/media';
    }

    /** Resimsiz gönderi olmaz mı (Pixelfed yalnızca fotoğraf kabul eder) */
    protected function requiresMedia(): bool
    {
        return false;
    }

    protected function publish(Payload $payload): array
    {
        $mediaIds = [];
        $mediaError = null;
        if ($payload->image) {
            try {
                $bytes = $this->jpeg($payload->image, 1600, 8_000_000);
                $media = $this->http()->attach('file', $bytes, 'image.jpg', ['Content-Type' => 'image/jpeg'])
                    ->post($this->base().$this->mediaPath(), ['description' => Str::limit($payload->title, 1400)]);
                if ($media->failed()) {
                    $mediaError = $this->name().' resim yükleme hatası ('.$media->status().'): '.Str::limit($media->body(), 150);
                }
                if ($media->successful()) {
                    $mediaIds[] = (string) $media->json('id');
                    // büyük resimler arka planda işlenir (202); hazır olunca eklenir
                    for ($i = 0; $i < 5 && $media->status() === 202 && ! $media->json('url'); $i++) {
                        sleep(2);
                        $media = $this->http()->get($this->base().'/api/v1/media/'.$mediaIds[0]);
                    }
                }
            } catch (\Throwable $e) {
                $mediaIds = [];
                $mediaError = $e->getMessage();
            }
        }
        if (! $mediaIds && $this->requiresMedia()) {
            throw new \RuntimeException($mediaError ?? __(':name yalnızca resimli gönderi kabul eder; kaydın resmi yok.', ['name' => $this->name()]));
        }

        $tags = implode(' ', array_map(fn ($t) => '#'.$t, $payload->hashtags(6)));
        // bağlantı Mastodon'da her zaman 23 karakter sayılır
        $fixed = 2 + 23 + 2 + mb_strlen($tags) + 4;
        $title = self::fit($payload->title, 200);
        $room = 500 - $fixed - mb_strlen($title) - 2;
        $text = $title.($payload->summary !== '' && $room > 40 ? "\n\n".self::fit($payload->summary, $room) : '')
            ."\n\n".$payload->cta.': '.$payload->url
            ."\n\n".$tags;

        $response = $this->http()->withHeaders(['Idempotency-Key' => Str::uuid()->toString()])
            ->post($this->base().'/api/v1/statuses', array_filter([
                'status' => $text,
                'media_ids' => $mediaIds ?: null,
                'language' => 'en',
                'visibility' => 'public',
            ]));
        if ($response->failed()) {
            self::fail($response, $this->name());
        }

        return [(string) $response->json('id'), $response->json('url')];
    }

    protected function remove(ChannelPost $post): void
    {
        $response = $this->http()->delete($this->base().'/api/v1/statuses/'.$post->remote_id);
        if ($response->failed() && $response->status() !== 404) {
            self::fail($response, $this->name());
        }
    }
}
