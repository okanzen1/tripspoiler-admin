<?php

namespace App\Services\Channels;

use App\Models\ChannelPost;

/**
 * Nostr (açık, merkezsiz ağ; ücretsiz, hesap/onay yok). Panel kendi anahtarını üretir ve şifreli saklar; profil
 * (ad, açıklama, logo, site) ve gönderiler birkaç büyük röleye (sunucu) gider. İmza/röle araçları: NostrKit.
 * Gönderi: başlık, kısa açıklama, resim adresi (istemciler resmi gösterir), bağlantı ve etiketler.
 */
class Nostr extends Channel
{
    public const RELAYS = ['wss://relay.damus.io', 'wss://nos.lol', 'wss://relay.primal.net', 'wss://nostr.mom', 'wss://relay.nostr.band'];

    public function key(): string
    {
        return 'nostr';
    }

    public function name(): string
    {
        return 'Nostr';
    }

    public function color(): string
    {
        return '#8E30EB';
    }

    public function icon(): string
    {
        return '<path d="M6 20V4l12 16V4" />';
    }

    public function steps(): array
    {
        return [
            __('Nostr\'da hesap açmaya gerek yok: "Kaydet ve bağlan"a basınca panel kendi anahtarını üretir (şifreli saklanır) ve TripSpoiler profilini (logo, açıklama, site) yayınlar.'),
            __('Profil Primal, Damus, Snort gibi tüm Nostr uygulamalarında görünür; "Hesabı aç" bağlantısı Primal\'da açar.'),
        ];
    }

    public function fields(): array
    {
        return [];
    }

    public function hasCredentials(): bool
    {
        return true;
    }

    public function connected(): bool
    {
        return filled($this->setting('account')) && filled($this->secret('secret_key'));
    }

    public function npub(): ?string
    {
        $pub = $this->setting('user_id');

        return $pub ? NostrKit::bech32('npub', $pub) : null;
    }

    protected function verify(): void
    {
        if (! NostrKit::available()) {
            throw new \RuntimeException(__('Sunucuda PHP gmp eklentisi yok; Nostr imzası için gerekli.'));
        }
        // anahtar bir kez üretilir; yeniden bağlanınca aynı hesap kullanılır (takipçiler kaybolmasın)
        if (blank($this->secret('secret_key'))) {
            $this->putSecret('secret_key', NostrKit::newSecret());
        }
        $secret = $this->secret('secret_key');
        $this->put('user_id', NostrKit::publicKey($secret));

        // profil (kind 0)
        $profile = json_encode([
            'name' => 'TripSpoiler',
            'display_name' => 'TripSpoiler',
            'about' => 'Travel guides, tips and the best things to do in 100+ cities. 🌍 https://tripspoiler.com',
            'picture' => rtrim(config('site.url'), '/').'/logo-master-1024x1024.png',
            'website' => rtrim(config('site.url'), '/'),
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $this->broadcast(NostrKit::event($secret, 0, $profile));

        $npub = $this->npub();
        $this->put('account', substr($npub, 0, 14).'…');
        $this->put('account_url', 'https://primal.net/p/'.$npub);
    }

    /** Olayı tüm rölelere gönderir; en az biri kabul etmezse hata */
    private function broadcast(array $event): void
    {
        $ok = 0;
        $errors = [];
        foreach (self::RELAYS as $relay) {
            try {
                NostrKit::publish($relay, $event, 8) && $ok++;
            } catch (\Throwable $e) {
                $errors[] = $e->getMessage();
            }
        }
        if ($ok === 0) {
            throw new \RuntimeException(__('Nostr: hiçbir röle kabul etmedi (:errors)', ['errors' => implode('; ', $errors)]));
        }
    }

    protected function publish(Payload $payload): array
    {
        $tags = $payload->hashtags(6);
        $content = $payload->title;
        if ($payload->summary !== '') {
            $content .= "\n\n".self::fit($payload->summary, 500);
        }
        foreach ($payload->bullets as $b) {
            $content .= "\n• ".$b;
        }
        if ($payload->image) {
            $content .= "\n\n".$payload->image;
        }
        $content .= "\n\n".$payload->cta.': '.$payload->url;
        if ($tags) {
            $content .= "\n\n".implode(' ', array_map(fn ($t) => '#'.$t, $tags));
        }
        $eventTags = array_map(fn ($t) => ['t', mb_strtolower($t)], $tags);
        $eventTags[] = ['r', $payload->url];

        $event = NostrKit::event($this->secret('secret_key'), 1, $content, $eventTags);
        $this->broadcast($event);

        return [$event['id'], 'https://primal.net/e/'.NostrKit::bech32('note', $event['id'])];
    }

    /** NIP-09: silme isteği (rölelerin çoğu uyar) */
    protected function remove(ChannelPost $post): void
    {
        $this->broadcast(NostrKit::event($this->secret('secret_key'), 5, 'deleted', [['e', $post->remote_id]]));
    }

    /** Bağlantıyı kaldırınca anahtar silinmez (aynı Nostr hesabı geri gelsin); yalnızca gönderim durur */
    public function disconnect(): void
    {
        $this->put('account', null);
        $this->put('enabled', '0');
    }
}
