<?php

namespace App\Services\Channels;

use App\Models\Activity;
use App\Models\Blog;
use App\Models\ChannelPost;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * Reddit (resmi OAuth API'si, "web app" türü uygulama). Giriş: reddit.com/prefs/apps'te açılan uygulamanın kimliği +
 * gizli anahtarı, hesabın kullanıcı adı ve "Reddit'e bağlan" — Reddit şifresi hiç saklanmaz; yenileme anahtarı
 * (extra) şifreli, erişim anahtarı 1 saatlik ve kendiliğinden yenilenir.
 *
 * Reddit spam kuralları sıkı olduğu için:
 * - YALNIZCA kendi yerimize gönderilir: hesabın kendi profili (u/hesap) ya da moderatörü olduğumuz kendi subreddit'imiz
 *   (her gönderiden önce moderatörlük yeniden doğrulanır). Başka subreddit'e otomatik gönderim yok.
 * - Yalnızca kapaklı, yayındaki bloglar (aktivite gitmez), İngilizce sayfanın linki, emojisiz sade başlık; her blog bir kez.
 * - Günde en fazla 3 (varsayılan 1), iki gönderi arası en az 10 dakika, saat başı en fazla bir gönderi.
 * - 429 / RATELIMIT / 403 gelince gönderim durur (Retry-After'a göre ya da artan bekleme, en fazla 24 saat);
 *   sebebi panelde, "Ayarlar › Kaydet" beklemeyi kaldırır.
 */
class Reddit extends Channel
{
    public const API = 'https://oauth.reddit.com';

    public const WWW = 'https://www.reddit.com';

    public const SCOPES = 'identity submit edit read';

    public const MAX_DAILY = 3;

    public const MIN_GAP_MINUTES = 10;

    public function key(): string
    {
        return 'reddit';
    }

    public function name(): string
    {
        return 'Reddit';
    }

    public function color(): string
    {
        return '#FF4500';
    }

    public function icon(): string
    {
        return '<ellipse cx="12" cy="14" rx="8" ry="5.5" /><circle cx="9" cy="13.5" r=".8" /><circle cx="15" cy="13.5" r=".8" /><path d="M9.5 16.5c1.5 1 3.5 1 5 0M12 8.5l1-4.5 3.5 1" /><circle cx="17.5" cy="5" r="1.2" />';
    }

    public function usesOAuth(): bool
    {
        return true;
    }

    public function connectLabel(): string
    {
        return __('Reddit\'e bağlan');
    }

    public function steps(): array
    {
        return [
            __('Reddit\'te TripSpoiler için kullanacağın hesapla giriş yap (kişisel hesabını değil, marka hesabını kullan). İstersen r/TripSpoiler adlı kendi subreddit\'ini aç; açmazsan gönderiler hesabın profiline gider.'),
            __('reddit.com/prefs/apps sayfasında en alttaki "create another app…" (ya da "are you a developer? create an app…") düğmesine bas.'),
            __('name: TripSpoiler · türü: "web app" seç · description: "Posts TripSpoiler blog articles to our own profile/subreddit" · about url: https://tripspoiler.com · redirect uri kutusuna aşağıdaki "Yönlendirme adresi"ni aynen yapıştır · "create app".'),
            __('Reddit 2025 sonundan beri yeni uygulamalar için onay istiyor: sayfa seni bir politika/başvuru formuna yönlendirirse formu doldur (kullanım: kendi profilimize/subreddit\'imize günde en fazla 3 blog linki, veri toplama yok) ve onay gelmesini bekle.'),
            __('Uygulama açılınca adının hemen altındaki kısa kod "uygulama kimliği", "secret" yazan satır "gizli anahtar"dır. İkisini, hesabın kullanıcı adını ve (varsa) subreddit adını aşağıya yaz, Kaydet; sonra "Reddit\'e bağlan" ve Reddit\'te "Allow".'),
            __('Reddit şifren panelde hiç saklanmaz; yalnızca Reddit\'in verdiği izin anahtarı şifreli saklanır. "Bağlantıyı kaldır" bu izni Reddit\'te de iptal eder.'),
        ];
    }

    public function fields(): array
    {
        return [
            'client_id' => [__('Uygulama kimliği (client id)'), false, __('Uygulama adının altındaki kısa kod.'), 'a1B2c3D4e5F6g7'],
            'client_secret' => [__('Gizli anahtar (secret)'), true],
            'username' => [__('Reddit kullanıcı adı'), false, __('u/ olmadan. Bağlanırken bu hesapla giriş yapmalısın.'), 'TripSpoiler'],
            'subreddit' => [__('Kendi subreddit\'in (isteğe bağlı)'), false, __('Boş bırakırsan hesabın kendi profiline gider. Yazarsan moderatörü olduğun kendi subreddit\'in olmalı; başka subreddit\'e gönderilmez.'), 'TripSpoiler', true],
        ];
    }

    public function options(): array
    {
        return [
            'post_type' => [__('Gönderi türü'), [
                'link' => __('Link gönderisi (önerilen): başlık + blog linki'),
                'self' => __('Yazı gönderisi: başlık + kısa özet + blog linki'),
            ], 'link', __('Reddit\'te link gönderisi daha doğal durur.')]];
    }

    public function maxDaily(): int
    {
        return self::MAX_DAILY;
    }

    public function maxDailyActivities(): int
    {
        return 0;
    }

    public function daily(): int
    {
        $v = $this->setting('daily');

        return max(0, min(self::MAX_DAILY, $v === null ? 1 : (int) $v));
    }

    public function dailyActivities(): int
    {
        return 0;
    }

    /** Reddit'e aktivite gitmez */
    public function activityQueue()
    {
        return Activity::query()->whereRaw('1 = 0');
    }

    public function connected(): bool
    {
        return filled($this->setting('account')) && filled($this->setting('user_id')) && filled($this->secret('extra'));
    }

    public function redirectUri(): string
    {
        return route('channels.callback', 'reddit');
    }

    public function userAgent(): string
    {
        $user = preg_replace('/[^A-Za-z0-9_-]/', '', (string) $this->setting('username')) ?: 'tripspoiler';

        return 'web:tripspoiler-panel:v1.0 (by /u/'.$user.')';
    }

    public function authorizeUrl(string $state): string
    {
        return self::WWW.'/api/v1/authorize?'.http_build_query([
            'client_id' => $this->setting('client_id'),
            'response_type' => 'code',
            'state' => $state,
            'redirect_uri' => $this->redirectUri(),
            'duration' => 'permanent',
            'scope' => self::SCOPES,
        ]);
    }

    /** Kullanıcı adı / subreddit "u/…", "r/…" ya da tam adres olarak yazılsa da sade ada çevrilir */
    public function saveCredentials(array $input): void
    {
        foreach (['username' => 'u', 'subreddit' => 'r'] as $name => $prefix) {
            if (isset($input[$name])) {
                $v = trim((string) $input[$name]);
                $v = preg_replace('#^(https?://)?(www\.|old\.)?reddit\.com/#i', '', $v);
                $v = preg_replace('#^/?('.$prefix.'|user)/#i', '', $v);
                $input[$name] = trim($v, '/ ');
            }
        }
        if (filled($input['username'] ?? null) && ! preg_match('/^[A-Za-z0-9_-]{3,20}$/', $input['username'])) {
            throw new \RuntimeException(__('Reddit kullanıcı adı geçersiz.'));
        }
        if (filled($input['subreddit'] ?? null) && ! preg_match('/^[A-Za-z0-9_]{3,21}$/', $input['subreddit'])) {
            throw new \RuntimeException(__('Subreddit adı geçersiz (ör. TripSpoiler).'));
        }
        parent::saveCredentials($input);
        // bağlıyken hedef değiştiyse hemen doğrula (kendi profili ya da moderatörü olunan subreddit)
        if (filled($this->secret('extra'))) {
            try {
                $this->verify();
            } catch (\Throwable $e) {
                $this->put('user_id', null);
                throw $e;
            }
        }
    }

    public function handleCallback(string $code): void
    {
        $response = $this->tokenRequest([
            'grant_type' => 'authorization_code',
            'code' => $code,
            'redirect_uri' => $this->redirectUri(),
        ]);
        if (blank($response['refresh_token'] ?? null)) {
            throw new \RuntimeException(__('Reddit kalıcı izin vermedi; tekrar "Reddit\'e bağlan".'));
        }
        $this->putSecret('extra', $response['refresh_token']);
        $this->storeToken($response);
        try {
            $this->verify();
        } catch (\Throwable $e) {
            $this->put('user_id', null);
            throw $e;
        }
        $this->put('enabled', '1');
        $this->resume();
    }

    /**
     * Bağlanılan hesap ayarlardaki kullanıcı adıyla aynı olmalı; hedef ya hesabın kendi profili (u_hesap) ya da
     * hesabın moderatörü olduğu subreddit. Sonuç user_id'de (gönderinin "sr" değeri).
     */
    protected function verify(): void
    {
        $me = $this->api('get', '/api/v1/me');
        $name = (string) ($me['name'] ?? '');
        if ($name === '') {
            throw new \RuntimeException(__('Reddit hesabı okunamadı.'));
        }
        if (strcasecmp($name, (string) $this->setting('username')) !== 0) {
            throw new \RuntimeException(__('Reddit\'te u/:actual hesabıyla izin verdin ama ayarlarda u/:expected yazıyor. Reddit\'te doğru hesapla giriş yapıp tekrar bağlan.', ['actual' => $name, 'expected' => $this->setting('username')]));
        }
        $this->put('extra_name', $name);
        $sub = $this->setting('subreddit');
        if (blank($sub)) {
            $this->put('user_id', 'u_'.$name);
            $this->put('account', 'u/'.$name);
            $this->put('account_url', self::WWW.'/user/'.$name.'/');

            return;
        }
        $display = $this->assertModerator($sub);
        $this->put('user_id', $display);
        $this->put('account', 'r/'.$display.' (u/'.$name.')');
        $this->put('account_url', self::WWW.'/r/'.$display.'/');
    }

    /** Hesap bu subreddit'in moderatörü değilse hata (yalnızca kendi subreddit'imize gönderilir) */
    private function assertModerator(string $sub): string
    {
        $about = $this->api('get', '/r/'.rawurlencode($sub).'/about')['data'] ?? [];
        if (! ($about['user_is_moderator'] ?? false)) {
            throw new \RuntimeException(__('u/:user, r/:sub subreddit\'inin moderatörü değil. Reddit\'e yalnızca kendi profilimize ya da kendi subreddit\'imize gönderilir.', ['user' => $this->setting('username'), 'sub' => $sub]));
        }

        return (string) ($about['display_name'] ?? $sub);
    }

    /** Erişim anahtarı 1 saatlik: bitmesine 5 dakika kala yenile */
    public function maintain(): void
    {
        if (blank($this->secret('extra')) || (int) $this->setting('token_expires_at') > now()->addMinutes(5)->timestamp) {
            return;
        }
        Cache::lock('reddit-token-refresh', 30)->block(20, function () {
            if ((int) $this->setting('token_expires_at') > now()->addMinutes(5)->timestamp) {
                return;
            }
            $this->storeToken($this->tokenRequest([
                'grant_type' => 'refresh_token',
                'refresh_token' => $this->secret('extra'),
            ]));
        });
    }

    private function tokenRequest(array $data): array
    {
        $response = Http::asForm()->acceptJson()->timeout(20)
            ->withBasicAuth((string) $this->setting('client_id'), (string) $this->secret('client_secret'))
            ->withUserAgent($this->userAgent())
            ->post(self::WWW.'/api/v1/access_token', $data);
        if ($response->status() === 429) {
            $this->pause($this->retryAfter($response), __('Reddit çok sık istek dedi (429).'));
        }
        if ($response->failed() || filled($response->json('error')) || blank($response->json('access_token'))) {
            if ($response->successful()) {
                throw new \RuntimeException(__('Reddit izin hatası: :error', ['error' => (string) $response->json('error')]));
            }
            self::fail($response, 'Reddit');
        }

        return $response->json();
    }

    private function storeToken(array $data): void
    {
        $this->putSecret('token', $data['access_token'] ?? null);
        $this->put('token_expires_at', (string) (now()->timestamp + (int) ($data['expires_in'] ?? 3600)));
        if (filled($data['refresh_token'] ?? null)) {
            $this->putSecret('extra', $data['refresh_token']);
        }
    }

    /** oauth.reddit.com isteği: süresi dolan anahtar bir kez yenilenip tekrar denenir; 429'da gönderim bekler */
    private function api(string $method, string $path, array $data = []): array
    {
        $this->maintain();
        $call = fn () => Http::withToken((string) $this->secret('token'))->withUserAgent($this->userAgent())
            ->acceptJson()->timeout(30)
            ->when($method !== 'get', fn ($r) => $r->asForm())
            ->{$method}(self::API.$path, $method === 'get' ? ($data ?: null) : $data);
        $response = $call();
        if ($response->status() === 401) {
            $this->put('token_expires_at', '0');
            $this->maintain();
            $response = $call();
        }
        $this->watchRateLimit($response);
        if ($response->status() === 429) {
            $this->pause($this->retryAfter($response), __('Reddit çok sık istek dedi (429).'));
        }
        if ($response->failed()) {
            self::fail($response, 'Reddit');
        }

        return $response->json() ?? [];
    }

    /** Reddit her yanıtta kalan istek hakkını söyler; bitmek üzereyse süre dolana kadar bekle */
    private function watchRateLimit(Response $response): void
    {
        $remaining = $response->header('x-ratelimit-remaining');
        if ($remaining !== '' && is_numeric($remaining) && (float) $remaining < 2) {
            $this->pause(max(60, (int) ceil((float) $response->header('x-ratelimit-reset'))), __('Reddit istek hakkı bitti.'), escalate: false);
        }
    }

    private function retryAfter(Response $response): ?int
    {
        $v = $response->header('Retry-After') ?: $response->header('x-ratelimit-reset');

        return is_numeric($v) && (int) $v > 0 ? (int) $v : null;
    }

    // ---------- bekleme (backoff) ----------

    /**
     * Gönderimi durdurur: Reddit süre söylediyse o kadar, söylemediyse her tekrarlamada ikiye katlanan bekleme
     * (15 dk, 30 dk, 1 sa … en fazla 24 saat). Başarılı gönderide sayaç sıfırlanır.
     */
    public function pause(?int $seconds, string $reason, bool $escalate = true): void
    {
        $level = (int) $this->setting('backoff_level');
        if ($seconds === null) {
            $seconds = 900 * (2 ** min($level, 7));
        }
        if ($escalate) {
            $this->put('backoff_level', (string) ($level + 1));
        }
        $seconds = max(60, min(86_400, $seconds));
        $until = now()->addSeconds($seconds);
        if ((int) $this->setting('paused_until') < $until->timestamp) {
            $this->put('paused_until', (string) $until->timestamp);
        }
        $this->put('pause_reason', \Illuminate\Support\Str::limit($reason, 300));
    }

    public function pausedUntil(): ?\Illuminate\Support\Carbon
    {
        $ts = (int) $this->setting('paused_until');

        return $ts > now()->timestamp ? \Illuminate\Support\Carbon::createFromTimestamp($ts) : null;
    }

    public function resume(): void
    {
        $this->put('paused_until', null);
        $this->put('pause_reason', null);
    }

    public function notice(): ?string
    {
        if (! $until = $this->pausedUntil()) {
            return null;
        }

        return __('Reddit gönderimi :time\'e kadar beklemede: :reason Sorunu çözdüysen "Otomatik gönderim" kutusunda Kaydet\'e bas, bekleme kalkar.', [
            'time' => $until->timezone(config('app.timezone'))->format('d.m H:i'),
            'reason' => $this->setting('pause_reason'),
        ]);
    }

    // ---------- sınırlar ----------

    /** Bugün kullanılan hak: otomatik denemeler (başarısızlar dahil) + elle yapılan başarılı gönderiler */
    public function usedToday(): int
    {
        return ChannelPost::where('channel', $this->key())->where('created_at', '>=', now()->startOfDay())
            ->where(fn ($q) => $q->where('manual', false)->orWhereNotNull('remote_id'))
            ->count();
    }

    /** Şu an gönderilemiyorsa sebebi (bekleme, 10 dakika kuralı, günlük sınır) */
    public function blockedReason(): ?string
    {
        if ($until = $this->pausedUntil()) {
            return __('Reddit :time\'e kadar beklemede: :reason', ['time' => $until->timezone(config('app.timezone'))->format('H:i'), 'reason' => $this->setting('pause_reason')]);
        }
        $last = ChannelPost::where('channel', $this->key())->latest('created_at')->value('created_at');
        if ($last && \Illuminate\Support\Carbon::parse($last)->gt(now()->subMinutes(self::MIN_GAP_MINUTES))) {
            return __('Reddit\'e :minutes dakikada en fazla bir gönderi gider; biraz sonra tekrar dene.', ['minutes' => self::MIN_GAP_MINUTES]);
        }
        if ($this->usedToday() >= $this->daily()) {
            return __('Bugünkü Reddit sınırı doldu (günde :count).', ['count' => $this->daily()]);
        }

        return null;
    }

    public function send(Blog|Activity $item, bool $manual = false): ChannelPost
    {
        $error = match (true) {
            $item instanceof Activity => __('Reddit\'e yalnızca blog yazıları gider.'),
            blank($item->cover_path) => __('Kapak resmi olmayan blog Reddit\'e gitmez.'),
            ! $item->active || ($item->published_at && $item->published_at->isFuture()) => __('Yayında olmayan blog Reddit\'e gitmez.'),
            default => $this->blockedReason(),
        };
        if ($error !== null) {
            // kaydedilmez: deneme hakkı harcanmaz
            return new ChannelPost(['channel' => $this->key(), 'blog_id' => $item instanceof Blog ? $item->id : null, 'activity_id' => $item instanceof Activity ? $item->id : null, 'manual' => $manual, 'error' => $error]);
        }

        return parent::send($item, $manual);
    }

    /** Saat başı en fazla bir blog; günlük hak kalan saatlere rastgele yayılır */
    public function sendScheduled(): int
    {
        if (! $this->enabled() || ! $this->connected()) {
            return 0;
        }
        $hour = (int) now()->format('G');
        if ($hour < self::FIRST_HOUR || $hour > self::LAST_HOUR || $this->blockedReason() !== null) {
            return 0;
        }
        $left = $this->daily() - $this->usedToday();
        if ($left <= 0 || random_int(1, self::LAST_HOUR - $hour + 1) > $left) {
            return 0;
        }
        $blog = $this->queue()->first();
        if (! $blog) {
            return 0;
        }
        $this->send($blog);

        return 1;
    }

    // ---------- gönderim ----------

    /** Sade başlık: emoji ve süs işaretleri yok, art arda ünlem/soru işareti tek, en fazla 300 karakter */
    public static function cleanTitle(string $title): string
    {
        $title = preg_replace('/[\p{So}\p{Cs}\p{Co}\x{FE0F}\x{200D}\x{20E3}]/u', '', $title);
        $title = preg_replace(['/!{2,}/', '/\?{2,}/', '/\s+/u', '/\s+([!?.,:;])/u'], ['!', '?', ' ', '$1'], $title);

        return self::fit(trim($title, " \t-|·"), 300);
    }

    /** Gönderinin gideceği yer: yalnızca hesabın kendi profili ya da moderatörü olunan subreddit */
    private function target(): string
    {
        $sr = (string) $this->setting('user_id');
        $name = (string) $this->setting('extra_name');
        if ($sr === '' || $name === '') {
            throw new \RuntimeException(__('Reddit hedefi yok; tekrar bağlan.'));
        }
        if (blank($this->setting('subreddit'))) {
            if (strcasecmp($sr, 'u_'.$name) !== 0) {
                throw new \RuntimeException(__('Reddit hedefi hesabın kendi profili değil; tekrar bağlan.'));
            }

            return 'u_'.$name;
        }
        if (strcasecmp($sr, (string) $this->setting('subreddit')) !== 0) {
            throw new \RuntimeException(__('Reddit hedefi ayarlardaki subreddit değil; tekrar bağlan.'));
        }

        return $this->assertModerator($sr);
    }

    protected function publish(Payload $payload): array
    {
        if ($payload->kind !== 'blog' || ! $payload->image) {
            throw new \RuntimeException(__('Reddit\'e yalnızca kapaklı bloglar gider.'));
        }
        $sr = $this->target();
        $data = [
            'api_type' => 'json',
            'sr' => $sr,
            'title' => self::cleanTitle($payload->title),
            'resubmit' => 'false',
            'sendreplies' => 'true',
            'nsfw' => 'false',
            'spoiler' => 'false',
        ];
        if ($this->option('post_type') === 'self') {
            $data['kind'] = 'self';
            $data['text'] = trim(($payload->summary !== '' ? self::fit($payload->summary, 500)."\n\n" : '').'['.$payload->cta.' on TripSpoiler]('.$payload->url.')');
        } else {
            $data['kind'] = 'link';
            $data['url'] = $payload->url;
        }

        try {
            $json = $this->api('post', '/api/submit', $data)['json'] ?? [];
        } catch (\RuntimeException $e) {
            if ($e->getCode() === 403) {
                $this->pause(86_400, __('Reddit gönderiyi reddetti (403): hesap kısıtlanmış ya da bu yere gönderme izni yok. Reddit\'te hesabı kontrol et.'));
            }
            throw $e;
        }
        $errors = $json['errors'] ?? [];
        if ($errors) {
            [$code, $message] = [(string) ($errors[0][0] ?? ''), (string) ($errors[0][1] ?? '')];
            if ($code === 'RATELIMIT') {
                $seconds = preg_match('/(\d+)\s*(minute|second)/i', $message, $m) ? (int) $m[1] * (strtolower($m[2]) === 'minute' ? 60 : 1) + 60 : null;
                $this->pause($seconds, __('Reddit "çok sık gönderiyorsun" dedi.'));
            }
            throw new \RuntimeException(__('Reddit hatası: :code :message', ['code' => $code, 'message' => $message]));
        }
        $id = (string) ($json['data']['name'] ?? '');
        if ($id === '' && filled($json['data']['id'] ?? null)) {
            $id = 't3_'.$json['data']['id'];
        }
        $url = (string) ($json['data']['url'] ?? '');
        if (! str_starts_with($url, self::WWW.'/')) {
            $url = $id !== '' ? self::WWW.'/comments/'.substr($id, 3).'/' : null;
        }
        $this->put('backoff_level', '0');

        return [$id, $url];
    }

    protected function remove(ChannelPost $post): void
    {
        $this->api('post', '/api/del', ['id' => $post->remote_id]);
    }

    /** Bağlantı kaldırılınca Reddit'teki izin de iptal edilir */
    public function disconnect(): void
    {
        if (filled($refresh = $this->secret('extra'))) {
            try {
                Http::asForm()->timeout(15)
                    ->withBasicAuth((string) $this->setting('client_id'), (string) $this->secret('client_secret'))
                    ->withUserAgent($this->userAgent())
                    ->post(self::WWW.'/api/v1/revoke_token', ['token' => $refresh, 'token_type_hint' => 'refresh_token']);
            } catch (\Throwable) {
                // iptal edilemese de panelden silinir
            }
        }
        parent::disconnect();
        foreach (['extra_name', 'paused_until', 'pause_reason', 'backoff_level'] as $name) {
            $this->put($name, null);
        }
    }
}
