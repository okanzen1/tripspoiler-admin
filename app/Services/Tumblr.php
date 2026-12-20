<?php

namespace App\Services;

use App\Models\Activity;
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
 * ve sitede görünen aktiviteler (popülerler önce); günde "tumblr_daily" blog + "tumblr_daily_activities" aktivite
 * (varsayılan 2 + 2: yeni hesap spam sayılmasın), 10:00–20:00 arasına yayılır. Etiketler: ilk 5'i şehir/ülke (Tumblr
 * aramada ilk 5'i kullanır), sonra konu (başlıktaki kelimelerden), blogun kendi etiketleri ve genel seyahat etiketleri.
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
        return $this->post(new TumblrPost(['blog_id' => $blog->id, 'manual' => $manual]), function () use ($blog) {
            if ($blog->tumblrPosts()->whereNotNull('post_id')->exists()) {
                throw new \RuntimeException(__('Bu blog zaten Tumblr\'a gönderildi.'));
            }
            $summary = self::plain($blog->getTranslation('excerpt', 'en', false) ?: $blog->getTranslation('meta_description', 'en', false));

            return [(string) $blog->getTranslation('title', 'en', false), $summary, [], $blog->siteUrl(), 'Read the full guide on TripSpoiler →', self::blogTags($blog), $blog->coverUrl()];
        });
    }

    /** Aktiviteyi (tur, bilet, şehir kartı) gönderir: ad, kısa açıklama, öne çıkanlar, sitedeki sayfası. Bir kez gider. */
    public function sendActivity(Activity $activity, bool $manual = false): TumblrPost
    {
        return $this->post(new TumblrPost(['activity_id' => $activity->id, 'manual' => $manual]), function () use ($activity) {
            if ($activity->tumblrPosts()->whereNotNull('post_id')->exists()) {
                throw new \RuntimeException(__('Bu aktivite zaten Tumblr\'a gönderildi.'));
            }
            $summary = self::plain($activity->getTranslation('meta_description', 'en', false))
                ?: Str::limit(self::plain($activity->getTranslation('description', 'en', false)), 400);
            $highlights = collect(preg_split('/\r\n|\r|\n/', (string) $activity->getTranslation('highlights', 'en', false)))
                ->map(fn ($l) => self::plain($l))->filter()->take(4)->values()->all();

            return [(string) $activity->getTranslation('name', 'en', false), $summary, $highlights, $activity->siteUrl(), 'See details on TripSpoiler →', self::activityTags($activity), $activity->cover?->url()];
        });
    }

    /**
     * Ortak gönderim: $prepare [başlık, özet, maddeler, bağlantı, link yazısı, etiketler, resim] verir.
     * Resim ayrı blok olarak en üste gider (kartın resmi yapılırsa Tumblr başlığı resmin üstüne yazıyor), altında
     * resimsiz bağlantı kartı. Tumblr resmi kabul etmezse resimsiz denenir.
     */
    private function post(TumblrPost $post, \Closure $prepare): TumblrPost
    {
        // aynı kayıt aynı anda iki kez gönderilmesin (çift tıklama ya da elle + otomatik aynı anda)
        $lock = \Illuminate\Support\Facades\Cache::lock('tumblr-send:'.($post->blog_id ? 'b'.$post->blog_id : 'a'.$post->activity_id), 180);
        if (! $lock->get()) {
            $post->error = __('Bu kayıt şu anda zaten gönderiliyor.');

            return $post;
        }
        try {
            return $this->postLocked($post, $prepare);
        } finally {
            $lock->release();
        }
    }

    private function postLocked(TumblrPost $post, \Closure $prepare): TumblrPost
    {
        try {
            [$title, $summary, $bullets, $url, $more, $tags, $image] = $prepare();
            $title = Str::limit(trim($title), 137);
            $card = ['type' => 'link', 'url' => $url, 'title' => $title, 'description' => Str::limit($summary, 137), 'site_name' => 'TripSpoiler'];
            $media = $image ? [['url' => $image, 'type' => self::mime($image), 'width' => 1200, 'height' => 800]] : null;

            $rest = [];
            // özet kartta kısaltıldıysa tamamı ayrıca yazılır (yoksa aynı metin iki kez görünür)
            if (mb_strlen($summary) > 137) {
                $rest[] = ['type' => 'text', 'text' => Str::limit($summary, 1000)];
            }
            foreach ($bullets as $line) {
                $rest[] = ['type' => 'text', 'subtype' => 'unordered-list-item', 'text' => Str::limit($line, 300)];
            }
            $rest[] = ['type' => 'text', 'text' => $more, 'formatting' => [
                ['start' => 0, 'end' => mb_strlen($more), 'type' => 'link', 'url' => $url],
            ]];

            $variants = $media ? [
                array_merge([['type' => 'image', 'media' => $media, 'alt_text' => $title], $card], $rest),
                array_merge([$card], $rest),
            ] : [array_merge([$card], $rest)];

            foreach ($variants as $i => $content) {
                try {
                    $response = $this->request('post', '/blog/'.self::blogName().'.tumblr.com/posts', [
                        'content' => $content,
                        'state' => 'published',
                        'tags' => implode(',', $tags),
                    ]);
                    break;
                } catch (\RuntimeException $e) {
                    // yalnızca "istek hatalı" (resim kabul edilmedi) durumunda sıradaki biçim denenir
                    if ($e->getCode() !== 400 || $i === count($variants) - 1) {
                        throw $e;
                    }
                }
            }
            $post->post_id = (string) ($response['id'] ?? $response['id_string'] ?? '');
            if ($post->post_id === '') {
                throw new \RuntimeException(__('Tumblr gönderi numarası dönmedi.'));
            }
        } catch (\Throwable $e) {
            $post->post_id = null;
            $post->error = Str::limit($e->getMessage(), 490);
        }
        $post->save();
        if (! $post->post_id) {
            self::alertIfFailing();
        }

        return $post;
    }

    /** Gönderiyi Tumblr'dan siler ve kaydını kaldırır: blog / aktivite yeniden sıraya girer */
    public function delete(TumblrPost $post): void
    {
        if ($post->post_id) {
            try {
                $this->request('post', '/blog/'.self::blogName().'.tumblr.com/post/delete', ['id' => $post->post_id]);
            } catch (\RuntimeException $e) {
                // Tumblr'da zaten silinmişse kayıt yine kaldırılır
                if ($e->getCode() !== 404) {
                    throw $e;
                }
            }
        }
        TumblrPost::where(fn ($q) => $post->blog_id ? $q->where('blog_id', $post->blog_id) : $q->where('activity_id', $post->activity_id))->delete();
    }

    private static function mime(string $url): string
    {
        return match (strtolower(pathinfo(parse_url($url, PHP_URL_PATH) ?: '', PATHINFO_EXTENSION))) {
            'png' => 'image/png',
            'webp' => 'image/webp',
            'gif' => 'image/gif',
            default => 'image/jpeg',
        };
    }

    private static function plain(mixed $text): string
    {
        return trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags((string) $text))));
    }

    /**
     * Konu kelimesi → etiket (İngilizce başlıkta aranır). Tumblr aramada ilk 5 etiketi kullanır; bunlar 5'ten sonra gelir.
     */
    private const TOPIC_TAGS = [
        'itinerary|days in|day in|weekend in' => ['travel itinerary', 'city break'],
        'airport' => ['airport transfer', 'travel tips'],
        'christmas' => ['christmas markets', 'christmas travel', 'winter travel'],
        'new year' => ['new years eve', 'winter travel'],
        'winter|snow|ski' => ['winter travel'],
        'summer|beach|beaches' => ['summer travel', 'beach'],
        'spring|cherry blossom' => ['spring travel'],
        'autumn|fall foliage' => ['autumn travel'],
        'food|eat|restaurant|restaurants|dishes|cuisine|cafe|cafes|coffee' => ['food travel', 'foodie', 'local food'],
        'street food' => ['street food'],
        'wine|beer|brewery' => ['wine and beer', 'food travel'],
        'budget|cheap|free|save money' => ['budget travel', 'travel on a budget'],
        'day trip|day trips|from' => ['day trip'],
        'museum|museums|gallery|art' => ['museums', 'art'],
        'castle|palace|cathedral|church|history|ancient|ruins' => ['history', 'architecture'],
        'hidden gem|hidden gems|secret|secrets|off the beaten path' => ['hidden gems', 'off the beaten path'],
        'pass|passes|city card' => ['city pass', 'sightseeing'],
        'ticket|tickets' => ['tickets', 'sightseeing'],
        'tour|tours' => ['tours', 'sightseeing'],
        'cruise|boat|canal|river' => ['boat tour', 'cruise'],
        'skip the line|skip-the-line|fast track' => ['skip the line'],
        'transport|metro|train|bus|tram|ferry' => ['public transport', 'travel tips'],
        'where to stay|hotel|neighbourhood|neighborhood' => ['where to stay', 'hotels'],
        'family|kids|children' => ['family travel', 'travel with kids'],
        'solo' => ['solo travel'],
        'romantic|honeymoon|couple' => ['romantic getaway', 'couples travel'],
        'nightlife|bar|bars|night' => ['nightlife'],
        'view|views|viewpoint|sunset|rooftop' => ['views', 'sunset'],
        'hike|hiking|nature|mountain|mountains|lake|park' => ['nature', 'hiking'],
        'shopping|market|markets' => ['shopping', 'markets'],
        'photo|instagram' => ['travel photography', 'instagrammable places'],
        'safe|safety|scam|scams|tips|mistakes|etiquette|packing' => ['travel tips', 'travel advice'],
        'worth it|vs' => ['travel advice'],
        'zoo|aquarium|theme park|disneyland' => ['family travel', 'theme parks'],
    ];

    /** Şehir etiketleri (aramada ilk 5 sayılır): şehir, "şehir travel", "things to do in şehir", ülke */
    private static function placeTags(iterable $cities): array
    {
        $first = [];
        $more = [];
        foreach ($cities as $i => $city) {
            $country = $city->country?->name;
            if ($i === 0) {
                $first = array_filter([$city->name, $city->name.' travel', 'things to do in '.$city->name, $country]);
                $more = array_filter([$country ? $country.' travel' : null, 'visit '.$city->name]);
            } else {
                $more[] = $city->name;
                $more[] = $country;
            }
        }

        return [$first, array_filter($more)];
    }

    private static function topicTags(string $text): array
    {
        $text = mb_strtolower($text);
        $out = [];
        foreach (self::TOPIC_TAGS as $words => $tags) {
            // tam kelime: "skip" "ski", "Barcelona" "bar" sayılmasın
            $pattern = '/\b(?:'.implode('|', array_map(fn ($w) => preg_quote(trim($w), '/'), explode('|', $words))).')\b/u';
            if (preg_match($pattern, $text)) {
                array_push($out, ...$tags);
            }
        }

        return $out;
    }

    /** En fazla 30 etiket (Tumblr sınırı), tekrar yok; ilk 5 en önemliler */
    private static function cleanTags(iterable $tags): array
    {
        return collect($tags)->map(fn ($t) => trim(str_replace([',', '#', '"'], '', (string) $t)))
            ->filter(fn ($t) => $t !== '' && mb_strlen($t) <= 60)
            ->unique(fn ($t) => mb_strtolower($t))->take(30)->values()->all();
    }

    public static function blogTags(Blog $blog): array
    {
        $cities = $blog->cities()->with('country')->orderBy('name')->get();
        if ($cities->isEmpty() && $blog->city) {
            $cities = collect([$blog->city->loadMissing('country')]);
        }
        [$first, $more] = self::placeTags($cities->take(3)->values());
        $own = $blog->getTranslation('tags', 'en', false);
        $own = is_array($own) ? $own : explode(',', (string) $own);
        $kind = $blog->kind === 'news' ? ['travel news'] : ['travel guide', 'city guide'];

        return self::cleanTags(array_merge(
            $first, ['travel'], $more, $kind,
            self::topicTags($blog->getTranslation('title', 'en', false).' '.$blog->getTranslation('excerpt', 'en', false)),
            $own,
            ['travel tips', 'travel blog', 'wanderlust', 'bucket list', 'vacation', 'explore', 'travel inspiration'],
        ));
    }

    public static function activityTags(Activity $activity): array
    {
        $activity->loadMissing('city.country');
        [$first, $more] = self::placeTags($activity->city ? [$activity->city] : []);
        $city = $activity->city?->name;
        $type = match ($activity->type?->value) {
            'pass' => ['city pass', 'sightseeing pass', $city ? $city.' pass' : null],
            'package' => ['travel deals', 'combo tickets'],
            default => [$city ? $city.' tours' : null, 'tours and activities'],
        };

        return self::cleanTags(array_merge(
            $first, ['travel'], $more, array_filter($type),
            self::topicTags($activity->getTranslation('name', 'en', false).' '.$activity->getTranslation('meta_description', 'en', false)),
            ['things to do', 'sightseeing', 'travel tips', 'bucket list', 'vacation', 'wanderlust', 'explore'],
        ));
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

    /** Otomatik sıradaki aktiviteler: sitede görünen (resimli), hiç gönderilmemiş; popülerler önce, şehirler karışık */
    public static function activityQueue()
    {
        return Activity::visible()
            ->whereDoesntHave('tumblrPosts', fn ($q) => $q->whereNotNull('post_id'))
            ->whereDoesntHave('tumblrPosts', fn ($q) => $q->whereNull('post_id')->where('created_at', '>', now()->subHours(self::RETRY_HOURS)))
            ->has('tumblrPosts', '<', self::MAX_TRIES)
            ->orderByDesc('is_popular')->orderBy('sort_order')->orderBy('id');
    }

    /** Günde kaç aktivite (varsayılan 2) */
    public static function dailyActivities(): int
    {
        $v = Setting::get('tumblr_daily_activities');

        return max(0, min(20, $v === null || $v === '' ? 2 : (int) $v));
    }

    /** Bugün otomatik giden bloglar / aktiviteler (hatalılar da sayılır) */
    /** Son 3 gönderim de hata verdiyse (ör. bağlantı koptu) */
    public static function failing(): bool
    {
        $last = TumblrPost::latest('id')->limit(3)->pluck('post_id');

        return $last->count() === 3 && $last->filter()->isEmpty();
    }

    /** Üst üste hata: yöneticilere günde en fazla bir bildirim (panel zili) */
    private static function alertIfFailing(): void
    {
        if (self::failing() && Setting::get('tumblr_alerted_on') !== now()->toDateString()) {
            Setting::put('tumblr_alerted_on', now()->toDateString());
            \App\Support\Notify::admins('system', __('Tumblr gönderimi hata veriyor'),
                Str::limit((string) TumblrPost::latest('id')->value('error'), 200), route('tumblr.index'));
        }
    }

    public static function sentToday(?string $kind = null): int
    {
        return TumblrPost::where('manual', false)->where('created_at', '>=', now()->startOfDay())
            ->when($kind === 'blog', fn ($q) => $q->whereNotNull('blog_id'))
            ->when($kind === 'activity', fn ($q) => $q->whereNotNull('activity_id'))
            ->count();
    }

    /** Saat başı: blog ve aktivite günlük haklarını kalan saatlere rastgele yayarak gönderir. @return int denenen sayı */
    public function sendScheduled(): int
    {
        if (! self::enabled() || ! self::connected()) {
            return 0;
        }
        $hour = (int) now()->format('G');
        if ($hour < self::FIRST_HOUR || $hour > self::LAST_HOUR) {
            return 0;
        }
        $hoursLeft = self::LAST_HOUR - $hour + 1;
        $count = fn (int $left) => $left <= 0 ? 0 : intdiv($left, $hoursLeft) + (random_int(1, $hoursLeft) <= $left % $hoursLeft ? 1 : 0);

        $sent = 0;
        foreach (self::queue()->limit($count(self::daily() - self::sentToday('blog')))->get() as $blog) {
            $this->send($blog);
            $sent++;
        }
        foreach (self::activityQueue()->limit($count(self::dailyActivities() - self::sentToday('activity')))->get() as $activity) {
            $this->sendActivity($activity);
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
            // Tumblr her yenilemede yeni refresh_token verir, eskisi geçersiz olur: iki işlem aynı anda yenilerse bağlantı
            // kopar. Kilitle tek işlem yeniler; bekleyen işlem kilit açılınca yenilenmiş anahtarı okur.
            \Illuminate\Support\Facades\Cache::lock('tumblr-token-refresh', 30)->block(25, function () {
                if ((int) Setting::get('tumblr_token_expires_at') < now()->addMinutes(5)->timestamp) {
                    $this->storeTokens($this->tokenRequest([
                        'grant_type' => 'refresh_token',
                        'refresh_token' => self::decrypt(Setting::get('tumblr_refresh_token')),
                    ]));
                }
            });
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
