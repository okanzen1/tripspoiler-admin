<?php

namespace App\Services\Channels;

/**
 * Pixelfed (fotoğraf odaklı açık ağ; Mastodon API'si, ücretsiz). Hesap pixelfed.de'de (pixelfed.social bilgisayardan
 * kayıt almıyor; sunucular birbirine bağlı, herkes görür). Giriş: Ayarlar › Uygulamalar › Kişisel erişim anahtarı.
 * Gönderi: resim (zorunlu) + başlık, kısa açıklama, bağlantı ve etiketler.
 */
class Pixelfed extends Mastodon
{
    public function key(): string
    {
        return 'pixelfed';
    }

    public function name(): string
    {
        return 'Pixelfed';
    }

    public function color(): string
    {
        return '#6366F1';
    }

    public function icon(): string
    {
        return '<circle cx="12" cy="12" r="9" /><path d="M10 16.5v-9h3a3 3 0 0 1 0 6h-3" />';
    }

    public function steps(): array
    {
        return [
            __('pixelfed.de\'de hesap aç (pixelfed.social bilgisayardan kayıt almıyor; sunucular birbirine bağlı).'),
            __('Ayarlar › Uygulamalar (Applications) › "Personal Access Tokens" › yeni anahtar: ad TripSpoiler, izinler read + write. Çıkan anahtarı kopyala.'),
            __('Sunucu adresini ve anahtarı aşağıya yaz, "Kaydet ve bağlan".'),
        ];
    }

    public function fields(): array
    {
        return [
            'instance' => [__('Sunucu adresi'), false, __('Hesabı açtığın sunucu.'), 'https://pixelfed.de'],
            'access_token' => [__('Kişisel erişim anahtarı'), true],
        ];
    }

    protected function mediaPath(): string
    {
        return '/api/v1/media';
    }

    protected function requiresMedia(): bool
    {
        return true;
    }
}
