<?php

namespace App\Services\Channels;

use App\Models\ChannelPost;
use Illuminate\Support\Facades\Http;

/**
 * Facebook sayfası (Graph API, ücretsiz). Giriş: Meta uygulamasının kimliği + gizli anahtarı + Graph API Explorer'dan
 * alınan kullanıcı anahtarı (pages_manage_posts, pages_read_engagement, pages_show_list). Kaydedince anahtar uzun
 * süreliye çevrilir ve sayfanın süresi dolmayan anahtarı alınır; kullanıcı anahtarı saklanmaz.
 * Gönderi: metin + bağlantı (Facebook resimli bağlantı kartını sayfadan kendisi oluşturur).
 */
class FacebookPage extends Channel
{
    public const API = 'https://graph.facebook.com/v21.0';

    public function key(): string
    {
        return 'facebook';
    }

    public function name(): string
    {
        return 'Facebook sayfası';
    }

    public function color(): string
    {
        return '#0866ff';
    }

    public function icon(): string
    {
        return '<path d="M14 8h2.5V4.5H14c-2.5 0-4 1.8-4 4.2V11H7.5v3.5H10V21h3.5v-6.5H16l.5-3.5h-3V9c0-.6.4-1 1-1Z" />';
    }

    public function steps(): array
    {
        return [
            __('Facebook\'ta TripSpoiler sayfası yoksa aç (facebook.com/pages/create); logo ve kapak resmini koy.'),
            __('developers.facebook.com › Uygulamalarım › TripSpoiler Website Feed › Ayarlar › Temel: "Uygulama Kimliği" ve "Uygulama Gizli Anahtarı"nı kopyala.'),
            __('developers.facebook.com/tools/explorer: uygulamayı seç, izinler: pages_manage_posts, pages_read_engagement, pages_show_list › "Generate Access Token" › sayfayı seçip izin ver; çıkan anahtarı kopyala.'),
            __('Üçünü aşağıya yaz, Kaydet. Panel anahtarı süresi dolmayan sayfa anahtarına çevirir.'),
        ];
    }

    public function fields(): array
    {
        return [
            'app_id' => [__('Uygulama kimliği (App ID)'), false],
            'app_secret' => [__('Uygulama gizli anahtarı (App Secret)'), true],
            'user_token' => [__('Graph API Explorer anahtarı'), true, __('Kaydedince sayfa anahtarına çevrilir; bu anahtar saklanmaz.')],
        ];
    }

    public function hasCredentials(): bool
    {
        return filled($this->setting('app_id')) && filled($this->secret('app_secret'));
    }

    protected function verify(): void
    {
        $userToken = $this->secret('user_token');
        if (blank($userToken)) {
            throw new \RuntimeException(__('Graph API Explorer anahtarını yaz.'));
        }
        // kısa süreli kullanıcı anahtarı → uzun süreli (60 gün); ondan alınan sayfa anahtarının süresi dolmaz
        $long = Http::acceptJson()->timeout(20)->get(self::API.'/oauth/access_token', [
            'grant_type' => 'fb_exchange_token',
            'client_id' => $this->setting('app_id'),
            'client_secret' => $this->secret('app_secret'),
            'fb_exchange_token' => $userToken,
        ]);
        if ($long->failed()) {
            self::fail($long, 'Facebook');
        }
        $pages = Http::acceptJson()->timeout(20)->get(self::API.'/me/accounts', [
            'access_token' => $long->json('access_token'),
            'fields' => 'id,name,access_token,link',
        ]);
        if ($pages->failed()) {
            self::fail($pages, 'Facebook');
        }
        $list = collect($pages->json('data') ?? []);
        $page = $list->first(fn ($p) => str_contains(mb_strtolower($p['name'] ?? ''), 'tripspoiler')) ?? $list->first();
        if (! $page) {
            throw new \RuntimeException(__('Bu hesapta yönettiğin Facebook sayfası bulunamadı (ya da anahtara sayfa izni verilmedi).'));
        }
        $this->putSecret('token', $page['access_token']);
        $this->put('user_id', (string) $page['id']);
        $this->put('account', $page['name']);
        $this->put('account_url', $page['link'] ?? 'https://www.facebook.com/'.$page['id']);
        $this->putSecret('user_token', null);
    }

    protected function publish(Payload $payload): array
    {
        $tags = implode(' ', array_map(fn ($t) => '#'.$t, $payload->hashtags(4)));
        $text = $payload->title;
        if ($payload->summary !== '') {
            $text .= "\n\n".self::fit($payload->summary, 600);
        }
        foreach ($payload->bullets as $b) {
            $text .= "\n✔️ ".$b;
        }
        $text .= "\n\n".$payload->cta.' 👉 '.$payload->url."\n\n".$tags;

        $response = Http::acceptJson()->timeout(30)->asForm()->post(self::API.'/'.$this->setting('user_id').'/feed', [
            'message' => $text,
            'link' => $payload->url,
            'access_token' => $this->secret('token'),
        ]);
        if ($response->failed()) {
            self::fail($response, 'Facebook');
        }
        $id = (string) $response->json('id');

        return [$id, 'https://www.facebook.com/'.$id];
    }

    protected function remove(ChannelPost $post): void
    {
        $response = Http::acceptJson()->timeout(20)->delete(self::API.'/'.$post->remote_id.'?'.http_build_query(['access_token' => $this->secret('token')]));
        if ($response->failed() && $response->status() !== 404) {
            self::fail($response, 'Facebook');
        }
    }
}
