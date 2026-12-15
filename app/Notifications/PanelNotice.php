<?php

namespace App\Notifications;

use Illuminate\Notifications\Notification;

/**
 * Panel bildirimi (sağ üstteki zil ve Bildirimler sayfası). Her kullanıcıya ayrı satır yazılır: biri okuyunca
 * diğerinde okunmamış kalır. Türler ve simgeleri: App\Support\Notify::KINDS.
 * Başlık ve metin şifreli saklanır (misafirin adı, e-postası, yorumu olabilir); tür ve bağlantı açık (filtre için,
 * kişisel veri içermez). Okurken Notify::present çözer.
 */
class PanelNotice extends Notification
{
    public function __construct(
        public string $kind,
        public string $title,
        public ?string $body = null,
        public ?string $url = null,
    ) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /** @return array<string, string|null> */
    public function toArray(object $notifiable): array
    {
        return [
            'kind' => $this->kind,
            'secret' => \Illuminate\Support\Facades\Crypt::encryptString(json_encode(['title' => $this->title, 'body' => $this->body], JSON_UNESCAPED_UNICODE)),
            'url' => $this->url,
        ];
    }
}
