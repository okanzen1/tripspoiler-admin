<?php

namespace App\Services;

use App\Models\Blog;
use App\Models\Setting;
use App\Models\TumblrPost;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Tumblr API v2 (ücretsiz, OAuth2): yayındaki blogları Tumblr blogumuza bağlantı gönderisi olarak paylaşır
 * (Yönetim › Tumblr). Gönderi: bağlantı kartı (Tumblr resmi ve başlığı sayfamızdan kendisi alır) + kısa özet + etiketler.
 * Yazının tamamı gitmez (aynı yazı iki yerde olmasın).
 *
 * Otomatik sıra (php artisan tumblr:send, saat başı): yayında + kapaklı, daha önce gönderilmemiş bloglar, yeniden eskiye;
 * günde en fazla "tumblr_daily" (varsayılan 2: yeni hesap spam sayılmasın), 10:00–20:00 arasına yayılır.
 */
class Tumblr
{
    public const API = 'https://api.tumblr.com/v2';

    public const SCOPES = 'basic write offline_access';

    public const FIRST_HOUR = 10;

    public const LAST_HOUR = 20;

    public const MAX_TRIES = 3;

    public const RETRY_HOURS = 3;

    public static function clientId(): ?string
    {
        return Setting::get('tumblr_client_id') ?: null;
    }

    public static function clientSecret(): ?string
    {
        return self::decrypt(Setting::get('tumblr_client_secret'));
    }

    public static function hasApp(): bool
    {
        return self::clientId() && self::clientSecret();
    }

    public static function connected(): bool
    {
        return filled(Setting::get('tumblr_refresh_token')) && filled(Setting::get('tumblr_blog'));
    }

    public static function blogName(): ?string
    {
        return Setting::get('tumblr_blog') ?: null;
    }

    public static function enabled(): bool
    {
        return Setting::get('tumblr_enabled') === '1';
    }

    public static function daily(): int
    {
        return max(1, min(20, (int) (Setting::get('tumblr_daily') ?: 2)));
    }

    public static function redirectUri(): string
    {
        return route('tumblr.callback');
    }

    public function authorizeUrl(string $state): string
    {
        return 'https://www.tumblr.com/oauth2/authorize?'.http_build_query([
            'client_id' => self::clientId(),
            'response_type' => 'code',
            'scope' => self::SCOPES,
            'state' => $state,
            'redirect_uri' => self::redirectUri(),
        ]);
    }

    /** "Tumblr'a bağlan" dönüşü: kodu anahtarlara çevirir, hesabın ana blogunu seçer, otomatik gönderimi açar */
    public function connect(string $code): void
    {
        $this->storeTokens($this->tokenRequest([
            'grant_type' => 'authorization_code',
            'code' => $code,
            'redirect_uri' => self::redirectUri(),
        ]));
        $user = $this->request('get', '/user/info')['user'] ?? [];
        $blogs = collect($user['blogs'] ?? []);
        $primary = $blogs->firstWhere('primary', true) ?? $blogs->first();
        Setting::put('tumblr_account', $user['name'] ?? null);
        Setting::put('tumblr_blogs', json_encode($blogs->pluck('name')->values()->all()));
        Setting::put('tumblr_blog', $primary['name'] ?? null);
        if (! self::blogName()) {
            throw new \RuntimeException(__('Tumblr hesabında blog bulunamadı; önce Tumblr\'da bir blog aç.'));
        }
        Setting::put('tumblr_enabled', '1');
    }

    /** Hesaptaki bloglar (birden fazlaysa panelden seçilir) */
    public static function blogs(): array
    {
        return json_decode((string) Setting::get('tumblr_blogs'), true) ?: [];
    }

    public function disconnect(): void
    {
        foreach (['tumblr_access_token', 'tumblr_refresh_token', 'tumblr_token_expires_at', 'tumblr_account', 'tumblr_blog', 'tumblr_blogs'] as $key) {
            Setting::put($key, null);
        }
        Setting::put('tumblr_enabled', '0');
    }

    /** Blogu Tumblr'a gönderir; sonucu (başarılı ya da hatalı) kaydeder. Bir blog yalnızca bir kez gider. */
    public function send(Blog $blog, bool $manual = false): TumblrPost
    {
        $post = new TumblrPost(['blog_id' => $blog->id, 'manual' => $manual]);
        try {
            if ($blog->tumblrPosts()->whereNotNull('post_id')->exists()) {
                throw new \RuntimeException(__('Bu blog zaten Tumblr\'a gönderildi.'));
            }
            $title = trim((string) $blog->getTranslation('title', 'en', false));
            $summary = trim(strip_tags((string) ($blog->getTranslation('excerpt', 'en', false) ?: $blog->getTranslation('meta_description', 'en', false))));
            $url = $blog->siteUrl();

            $content = [
                // bağlantı kartı: resim ve site adı sayfanın paylaşım bilgilerinden (og:image) gelir
                ['type' => 'link', 'url' => $url, 'title' => Str::limit($title, 137), 'description' => Str::limit($summary, 137)],
            ];
            if ($summary !== '') {
                $content[] = ['type' => 'text', 'text' => Str::limit($summary, 1000)];
            }
            $more = 'Read the full guide on TripSpoiler →';
            $content[] = ['type' => 'text', 'text' => $more, 'formatting' => [
                ['start' => 0, 'end' => mb_strlen($more), 'type' => 'link', 'url' => $url],
            ]];

            $response = $this->request('post', '/blog/'.self::blogName().'.tumblr.com/posts', [
                'content' => $content,
                'state' => 'published',
                'tags' => implode(',', self::tags($blog)),
            ]);
            $post->post_id = (string) ($response['id'] ?? $response['id_string'] ?? '');
            if ($post->post_id === '') {
                throw new \RuntimeException(__('Tumblr gönderi numarası dönmedi.'));
            }
        } catch (\Throwable $e) {
            $post->post_id = null;
            $post->error = Str::limit($e->getMessage(), 490);
        }
        $post->save();

        return $post;
    }

    /** Etiketler: şehir, ülke, blogun kendi etiketleri ve genel seyahat etiketleri (en fazla 15) */
    public static function tags(Blog $blog): array
    {
        $tags = collect();
        $cities = $blog->cities()->with('country')->get();
        if ($cities->isEmpty() && $blog->city) {
            $cities = collect([$blog->city->loadMissing('country')]);
        }
        foreach ($cities->take(3) as $city) {
            $tags->push($city->name, $city->name.' travel');
            if ($city->country) {
                $tags->push($city->country->getTranslation('name', 'en', false) ?: $city->country->name);
            }
        }
        $own = $blog->getTranslation('tags', 'en', false);
        $own = is_array($own) ? $own : explode(',', (string) $own);
        $tags = $tags->concat($own)->concat(['travel', 'travel tips', 'travel guide', 'wanderlust', 'travel inspiration']);

        return $tags->map(fn ($t) => trim(str_replace([',', '#'], '', (string) $t)))
            ->filter(fn ($t) => $t !== '' && mb_strlen($t) <= 60)
            ->unique(fn ($t) => mb_strtolower($t))->take(15)->values()->all();
    }

    /** Otomatik sıra: yayında, kapaklı (resimsiz blog sitede görünmez), hiç gönderilmemiş; yeniden eskiye */
    public static function queue()
    {
        return Blog::where('active', true)->where(fn ($q) => $q->whereNull('published_at')->orWhere('published_at', '<=', now()))
            ->whereNotNull('cover_path')
            ->whereDoesntHave('tumblrPosts', fn ($q) => $q->whereNotNull('post_id'))
            ->whereDoesntHave('tumblrPosts', fn ($q) => $q->whereNull('post_id')->where('created_at', '>', now()->subHours(self::RETRY_HOURS)))
            ->has('tumblrPosts', '<', self::MAX_TRIES)
            ->orderByDesc('published_at')->orderByDesc('id');
    }

    public static function sentToday(): int
    {
        return TumblrPost::where('manual', false)->where('created_at', '>=', now()->startOfDay())->count();
    }

    /** Saat başı: günlük hakkı kalan saatlere bölerek gönderir. @return int denenen blog sayısı */
    public function sendScheduled(): int
    {
        if (! self::enabled() || ! self::connected()) {
            return 0;
        }
        $hour = (int) now()->format('G');
        if ($hour < self::FIRST_HOUR || $hour > self::LAST_HOUR) {
            return 0;
        }
        $left = self::daily() - self::sentToday();
        if ($left <= 0) {
            return 0;
        }
        // günde 2 ise rastgele saatlerde: her saat, kalan hak / kalan saat olasılığıyla gönderir
        $hoursLeft = self::LAST_HOUR - $hour + 1;
        $now = intdiv($left, $hoursLeft) + (random_int(1, $hoursLeft) <= $left % $hoursLeft ? 1 : 0);
        $sent = 0;
        foreach (self::queue()->limit($now)->get() as $blog) {
            $this->send($blog);
            $sent++;
        }

        return $sent;
    }

    private function request(string $method, string $path, array $data = []): array
    {
        $response = Http::withToken($this->token())->acceptJson()->timeout(30)->{$method}(self::API.$path, $data);
        if ($response->failed()) {
            $errors = collect($response->json('errors') ?? [])->pluck('detail')->filter()->implode(' ');
            throw new \RuntimeException(__('Tumblr hatası (:code): :message', [
                'code' => $response->status(),
                'message' => $errors ?: ($response->json('meta.msg') ?? Str::limit($response->body(), 200)),
            ]), $response->status());
        }

        return $response->json('response') ?? [];
    }

    /** Geçerli erişim anahtarı; süresi 5 dakikadan az kaldıysa yenilenir (Tumblr anahtarı ~40 dakika geçerli) */
    private function token(): string
    {
        if (! filled(Setting::get('tumblr_refresh_token'))) {
            throw new \RuntimeException(__('Tumblr bağlı değil.'));
        }
        if ((int) Setting::get('tumblr_token_expires_at') < now()->addMinutes(5)->timestamp) {
            $this->storeTokens($this->tokenRequest([
                'grant_type' => 'refresh_token',
                'refresh_token' => self::decrypt(Setting::get('tumblr_refresh_token')),
            ]));
        }

        return (string) self::decrypt(Setting::get('tumblr_access_token'));
    }

    private function tokenRequest(array $form): array
    {
        $response = Http::asForm()->acceptJson()->timeout(30)->post(self::API.'/oauth2/token', $form + [
            'client_id' => self::clientId(),
            'client_secret' => self::clientSecret(),
        ]);
        if ($response->failed() || ! $response->json('access_token')) {
            throw new \RuntimeException(__('Tumblr bağlantısı yapılamadı (:code): :message', [
                'code' => $response->status(),
                'message' => $response->json('error_description') ?? $response->json('error') ?? Str::limit($response->body(), 200),
            ]));
        }

        return $response->json();
    }

    private function storeTokens(array $tokens): void
    {
        Setting::put('tumblr_access_token', Crypt::encryptString($tokens['access_token']));
        // yenilemede yeni refresh_token gelir; eskisi geçersiz olur, hemen saklanmalı
        if (! empty($tokens['refresh_token'])) {
            Setting::put('tumblr_refresh_token', Crypt::encryptString($tokens['refresh_token']));
        }
        Setting::put('tumblr_token_expires_at', (string) (now()->timestamp + (int) ($tokens['expires_in'] ?? 2400)));
    }

    private static function decrypt(?string $value): ?string
    {
        try {
            return filled($value) ? Crypt::decryptString($value) : null;
        } catch (\Throwable) {
            return null;
        }
    }
}
