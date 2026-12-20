<?php

namespace App\Services\Channels;

use App\Models\ChannelPost;
use Illuminate\Support\Facades\Http;

/**
 * Telegram kanalı (Bot API, ücretsiz). Giriş: @BotFather'dan alınan bot anahtarı + kanal adı (bot kanalda yönetici).
 * Gönderi: resim + başlık, açıklama, maddeler, hashtag'ler ve "Read on TripSpoiler" düğmesi.
 */
class Telegram extends Channel
{
    public function key(): string
    {
        return 'telegram';
    }

    public function name(): string
    {
        return 'Telegram';
    }

    public function color(): string
    {
        return '#229ed9';
    }

    public function icon(): string
    {
        return '<path d="m21 4-18 7 6 2 2 6 3-4 5 4 2-15Z" /><path d="m9 13 9-6-6 8" />';
    }

    public function steps(): array
    {
        return [
            __('Telegram\'da herkese açık bir kanal aç (ör. t.me/tripspoiler); kanal resmine logoyu koy.'),
            __('@BotFather ile konuş › /newbot › ad: TripSpoiler, kullanıcı adı: tripspoiler_bot gibi. Verdiği bot anahtarını kopyala.'),
            __('Kanalın ayarları › Yöneticiler › botu ekle ("Mesaj gönder" ve "Mesajları sil" izinleri açık).'),
            __('Bot anahtarını ve kanal adını (@ ile) aşağıya yaz, Kaydet.'),
        ];
    }

    public function fields(): array
    {
        return [
            'channel' => [__('Kanal adı'), false, __('Herkese açık kanalın adı, @ ile.'), '@tripspoiler'],
            'bot_token' => [__('Bot anahtarı'), true, __('@BotFather\'ın verdiği "123456:ABC…" biçimindeki anahtar.')],
        ];
    }

    private function call(string $method, array $data = [], ?string $photo = null)
    {
        $http = Http::acceptJson()->timeout(60);
        if ($photo !== null) {
            // dosya yüklemede diğer alanlar düz metin olmalı
            $http = $http->attach('photo', $photo, 'photo.jpg', ['Content-Type' => 'image/jpeg']);
            $data = array_map(fn ($v) => is_array($v) ? json_encode($v) : $v, $data);
        }
        $response = $http->post('https://api.telegram.org/bot'.$this->secret('bot_token').'/'.$method, $data);
        if ($response->failed() || ! $response->json('ok')) {
            self::fail($response, 'Telegram');
        }

        return $response->json('result');
    }

    private function chat(): string
    {
        $c = trim((string) $this->setting('channel'));

        return str_starts_with($c, '@') || preg_match('/^-?\d+$/', $c) ? $c : '@'.$c;
    }

    protected function verify(): void
    {
        $this->call('getMe');
        $chat = $this->call('getChat', ['chat_id' => $this->chat()]);
        $this->put('account', $chat['title'] ?? $this->chat());
        $this->put('account_url', isset($chat['username']) ? 'https://t.me/'.$chat['username'] : null);
    }

    protected function publish(Payload $payload): array
    {
        // Telegram HTML yalnızca &lt; &gt; &amp; &quot; ve sayısal karakterleri tanır (&apos; olduğu gibi görünür)
        $e = fn (string $s) => htmlspecialchars($s, ENT_QUOTES | ENT_HTML401);
        $tags = implode(' ', array_map(fn ($t) => '#'.$t, $payload->hashtags(5)));
        $build = function (int $summaryLimit) use ($payload, $e, $tags) {
            $text = '<b>'.$e(self::fit($payload->title, 200)).'</b>';
            if ($payload->summary !== '' && $summaryLimit > 0) {
                $text .= "\n\n".$e(self::fit($payload->summary, $summaryLimit));
            }
            foreach ($payload->bullets as $b) {
                $text .= "\n• ".$e(self::fit($b, 120));
            }

            return $text."\n\n".'<a href="'.$e($payload->url).'">'.$e($payload->cta).' on TripSpoiler →</a>'."\n\n".$e($tags);
        };
        // resim altı yazısı en fazla 1024 karakter (etiketler hariç görünen metin)
        $caption = $build(400);
        for ($limit = 300; mb_strlen(strip_tags($caption)) > 1000 && $limit >= 0; $limit -= 100) {
            $caption = $build($limit);
        }
        $button = ['inline_keyboard' => [[['text' => $payload->cta.' on TripSpoiler', 'url' => $payload->url]]]];

        try {
            if (! $payload->image) {
                throw new \RuntimeException('no image');
            }
            // sitedeki resimler WebP; Telegram'a JPEG olarak yüklenir
            $message = $this->call('sendPhoto', [
                'chat_id' => $this->chat(), 'caption' => $caption,
                'parse_mode' => 'HTML', 'reply_markup' => $button,
            ], $this->jpeg($payload->image, 1600, 5_000_000));
        } catch (\Throwable) {
            $message = $this->call('sendMessage', [
                'chat_id' => $this->chat(), 'text' => $caption, 'parse_mode' => 'HTML', 'reply_markup' => $button,
            ]);
        }
        $username = $message['chat']['username'] ?? null;

        return [(string) $message['message_id'], $username ? 'https://t.me/'.$username.'/'.$message['message_id'] : null];
    }

    protected function remove(ChannelPost $post): void
    {
        $this->call('deleteMessage', ['chat_id' => $this->chat(), 'message_id' => (int) $post->remote_id]);
    }
}
