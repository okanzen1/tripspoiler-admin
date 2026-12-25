<?php

namespace App\Services;

use App\Models\Setting;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Buffer (ücretsiz plan) üzerinden TikTok paylaşımı. TikTok, yalnızca kendi hesabına paylaşan uygulamalara herkese açık
 * paylaşım izni vermiyor (Content Sharing Guidelines › Intended Use); Buffer'ın bu izni var. Panel planlı gönderiyi saati
 * gelince Buffer'a "hemen paylaş" diye verir, sonucu sorar (App\Services\Social\SocialPublisher).
 *
 * Kurulum: publish.buffer.com › Settings › API'den anahtar, Yönetim › TikTok'a yapıştırılır; TikTok kanalı kendisi bulunur.
 * Belgeler: developers.buffer.com (GraphQL; hatalar çoğunlukla HTTP 200 ile gelir).
 */
class Buffer
{
    public const API = 'https://api.buffer.com';

    private const TITLE_LIMIT = 90;

    private const TEXT_LIMIT = 4000;

    public static function connected(): bool
    {
        return filled(Setting::get('buffer_api_key')) && filled(Setting::get('buffer_tiktok_channel_id'));
    }

    public static function account(): ?string
    {
        return Setting::get('buffer_tiktok_account') ?: null;
    }

    /** Anahtarı dener, hesaptaki TikTok kanalını bulur; ikisi de tamamsa kaydeder */
    public function connect(string $key): void
    {
        $organizations = $this->query('query { account { organizations { id } } }', [], $key)['account']['organizations'] ?? [];
        foreach ($organizations as $organization) {
            $channels = $this->query('query ($input: ChannelsInput!) { channels(input: $input) { id name service isDisconnected isLocked } }',
                ['input' => ['organizationId' => $organization['id']]], $key)['channels'] ?? [];
            foreach ($channels as $channel) {
                if ($channel['service'] === 'tiktok' && !$channel['isDisconnected'] && !$channel['isLocked']) {
                    Setting::put('buffer_api_key', Crypt::encryptString($key));
                    Setting::put('buffer_tiktok_channel_id', $channel['id']);
                    Setting::put('buffer_tiktok_account', $channel['name'] ?? null);

                    return;
                }
            }
        }

        throw new \RuntimeException(__('Buffer hesabında bağlı bir TikTok hesabı yok. Önce Buffer\'da TikTok\'u bağla.'));
    }

    public function disconnect(): void
    {
        foreach (['buffer_api_key', 'buffer_tiktok_channel_id', 'buffer_tiktok_account'] as $key) {
            Setting::put($key, null);
        }
    }

    /**
     * Tek fotoğraflı TikTok gönderisini hemen paylaşır. Döner: Buffer gönderi kimliği; sonucu status() söyler.
     * Etiketler: kapak resimleri yapay zekâ ile üretiliyor ve gönderi kendi sitemizi tanıtıyor; TikTok ikisinin de belirtilmesini ister.
     */
    public function publishPhoto(string $imageUrl, string $title, string $caption): string
    {
        $mutation = 'mutation ($input: CreatePostInput!) { createPost(input: $input) { ... on PostActionSuccess { post { id } } ... on MutationError { message } } }';
        try {
            $result = $this->query($mutation, ['input' => [
                'channelId' => Setting::get('buffer_tiktok_channel_id'),
                'schedulingType' => 'automatic',
                'mode' => 'shareNow',
                'text' => Str::limit(trim($caption), self::TEXT_LIMIT, ''),
                'assets' => [['image' => ['url' => $imageUrl]]],
                'metadata' => ['tiktok' => [
                    'title' => Str::limit(trim($title), self::TITLE_LIMIT, ''),
                    'isAiGenerated' => true,
                    'isBrandOrganic' => true,
                ]],
            ]])['createPost'] ?? [];
        } catch (ConnectionException) {
            // Cevap gelmedi: gönderi oluşmuş olabilir. Yeniden denemek aynı gönderiyi iki kez paylaşabilir (DomainException = tekrar yok)
            throw new \DomainException(__('Buffer cevap vermedi; gönderi çıkmış olabilir. TikTok hesabına bak, çıkmadıysa yeniden planla.'));
        }

        return (string) ($result['post']['id'] ?? throw new \RuntimeException(__('Buffer hatası: :message', ['message' => $result['message'] ?? '-'])));
    }

    /** @return array{state: string, url: ?string, error: ?string} state: done | processing | failed */
    public function status(string $postId): array
    {
        $post = $this->query('query ($input: PostInput!) { post(input: $input) { status externalLink error { message } } }', ['input' => ['id' => $postId]])['post'] ?? [];
        $link = $post['externalLink'] ?? null;

        return [
            'state' => match ($post['status'] ?? null) {
                'sent' => 'done',
                'error' => 'failed',
                default => 'processing',
            },
            'url' => is_string($link) && Str::startsWith($link, 'https://') ? $link : null,
            'error' => $post['error']['message'] ?? null,
        ];
    }

    private function query(string $query, array $variables = [], ?string $key = null): array
    {
        $response = Http::acceptJson()->asJson()->timeout(45)->withToken($key ?? self::key())
            ->post(self::API, ['query' => $query] + ($variables ? ['variables' => $variables] : []));
        $error = $response->json('errors.0.message');
        if ($response->status() === 401 || $response->json('errors.0.extensions.code') === 'UNAUTHORIZED') {
            throw new \RuntimeException(__('Buffer anahtarı geçersiz; Yönetim › TikTok\'a yenisini yapıştır.'));
        }
        if ($response->failed() || $error) {
            throw new \RuntimeException(__('Buffer hatası: :message', ['message' => Str::limit((string) ($error ?: 'HTTP ' . $response->status()), 300)]));
        }

        return $response->json('data') ?? [];
    }

    private static function key(): string
    {
        try {
            return Crypt::decryptString((string) Setting::get('buffer_api_key'));
        } catch (\Throwable) {
            throw new \RuntimeException(__('Buffer anahtarı geçersiz; Yönetim › TikTok\'a yenisini yapıştır.'));
        }
    }
}
