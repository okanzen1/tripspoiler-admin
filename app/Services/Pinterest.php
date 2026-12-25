<?php

namespace App\Services;

use App\Models\Activity;
use App\Models\Attraction;
use App\Models\Blog;
use App\Models\PinterestPin;
use App\Models\Setting;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Pinterest API v5 (ücretsiz): blogları pin olarak gönderir (Yönetim › Pinterest).
 * Uygulama kimliği / gizli anahtarı panelden girilir; "Pinterest'e bağlan" ile alınan erişim anahtarları
 * şifreli saklanır ve süresi dolmadan kendiliğinden yenilenir.
 *
 * Otomatik sıra (php artisan pinterest:send, saat başı): yayında + kapak resmi olan bloglar (eskiden yeniye), sitede görünen
 * resimli yer sayfaları (attractions) ve aktiviteler (popülerler önce). Günlük hak (en fazla "pinterest_daily", varsayılan 20,
 * tavan 30, 09–21 arasına yayılır) paylaşılır: sıra blog, yer, blog, aktivite… bir tür biterse sıradaki tür devam eder.
 *
 * Bir kayıt birden çok kez pinlenebilir (sahibin onayı, 2026-12-25; kayıt başına "pinterest_per_item", varsayılan 3, en fazla 5),
 * Pinterest'in spam kuralına göre: her pin başka bir resim ve başka bir başlık/açıklama açısı (PinterestCreative, kaydın kendi
 * metninden), aynı kayıt en az 14 gün arayla, aynı resim aynı kayıtta iki kez kullanılmaz. Tek resimli kayıt en fazla 2 pin alır
 * (ikincisi farklı açıyla, en az 30 gün sonra). Önce hiç gitmemiş kayıtlar, onlar bitince 2./3. pin turları.
 * Pinterest hız sınırı / spam uyarısı verirse sıra birkaç saat durur (backoffHours) ve sebebi panelde görünür.
 * Resimsiz kayıt hiçbir zaman gitmez.
 */
class Pinterest
{
    public const API = 'https://api.pinterest.com/v5';

    public const SCOPES = 'boards:read,boards:write,pins:read,pins:write,user_accounts:read';

    /** Şehri olmayan (genel) yazıların panosu; şehirlerinki "<Şehir> Travel Guide" */
    public const BOARD_NAME = 'TripSpoiler Travel Guides';

    public const BOARD_DESCRIPTION = 'City guides, travel tips, itineraries and things to do from tripspoiler.com.';

    /** Otomatik gönderimin yapıldığı saatler (sunucu saati) */
    public const FIRST_HOUR = 9;

    public const LAST_HOUR = 21;

    /** Gönderilemeyen blog otomatik olarak en fazla bu kadar denenir, denemeler arası en az RETRY_HOURS saat */
    public const MAX_TRIES = 3;

    public const RETRY_HOURS = 3;

    /** Günlük pin: varsayılan ve tavan. API sınırı çok yüksek (dakikada ~100), asıl sınır spam algısı: günde 15–25 düzenli pin güvenli kabul edilir */
    public const DAILY_DEFAULT = 20;

    public const DAILY_MAX = 30;

    /** Bir kayda toplamda en fazla kaç pin (ayar): varsayılan ve tavan */
    public const PER_ITEM_DEFAULT = 3;

    public const PER_ITEM_MAX = 5;

    /** Aynı kaydın iki pini arasında en az bu kadar gün */
    public const MIN_GAP_DAYS = 14;

    /** Tek resmi olan kayıt: en fazla bu kadar pin, ikincisi en az bu kadar gün sonra */
    public const SINGLE_IMAGE_MAX = 2;

    public const SINGLE_IMAGE_GAP_DAYS = 30;

    public static function appId(): ?string
    {
        return Setting::get('pinterest_app_id') ?: null;
    }

    public static function appSecret(): ?string
    {
        return self::decrypt(Setting::get('pinterest_app_secret'));
    }

    public static function hasApp(): bool
    {
        return self::appId() && self::appSecret();
    }

    public static function connected(): bool
    {
        return filled(Setting::get('pinterest_refresh_token'));
    }

    public static function boardId(): ?string
    {
        return Setting::get('pinterest_board_id') ?: null;
    }

    public static function enabled(): bool
    {
        return Setting::get('pinterest_enabled') === '1';
    }

    public static function daily(): int
    {
        return max(1, min(self::DAILY_MAX, (int) (Setting::get('pinterest_daily') ?: self::DAILY_DEFAULT)));
    }

    /** Bir kayda toplamda en fazla kaç pin (1 = eski kural: her kayıt bir kez) */
    public static function perItem(): int
    {
        return max(1, min(self::PER_ITEM_MAX, (int) (Setting::get('pinterest_per_item') ?: self::PER_ITEM_DEFAULT)));
    }

    /** Tekrar pinlerin yarısı ülke panosuna da gitsin mi ("Italy Travel Guide"; varsayılan evet, sabit pano seçiliyse yok sayılır) */
    public static function countryBoards(): bool
    {
        return Setting::get('pinterest_country_boards') !== '0';
    }

    public static function redirectUri(): string
    {
        return route('pinterest.callback');
    }

    public function authorizeUrl(string $state): string
    {
        return 'https://www.pinterest.com/oauth/?' . http_build_query([
            'client_id' => self::appId(),
            'redirect_uri' => self::redirectUri(),
            'response_type' => 'code',
            'scope' => self::SCOPES,
            'state' => $state,
        ]);
    }

    /** "Pinterest'e bağlan" dönüşü: gelen kodu erişim anahtarlarına çevirir */
    public function connect(string $code): void
    {
        $this->storeTokens($this->tokenRequest(['grant_type' => 'authorization_code', 'code' => $code, 'redirect_uri' => self::redirectUri()]));
        Setting::put('pinterest_account', $this->get('/user_account')['username'] ?? null);
        // bağlanınca otomatik gönderim açılır; panolar ilk gönderimde şehir şehir açılır
        Setting::put('pinterest_enabled', '1');
    }

    /**
     * Pano açma izni var mı. Pinterest izinleri bağlanırken bildirirse ona bakılır; bildirmediyse bilinmiyor sayılır
     * ve doğrudan denenir (Pinterest reddederse "yeniden bağlan" uyarısı çıkar).
     */
    public static function canCreateBoards(): bool
    {
        $scope = (string) Setting::get('pinterest_scope');

        return $scope === '' || str_contains($scope, 'boards:write');
    }

    public function disconnect(): void
    {
        foreach (['pinterest_access_token', 'pinterest_refresh_token', 'pinterest_token_expires_at', 'pinterest_account', 'pinterest_scope'] as $key) {
            Setting::put($key, null);
        }
    }

    /**
     * Blogun gideceği pano. Panelden tek pano seçildiyse hep o. Seçilmediyse her şehrin kendi panosu
     * ("Rome Travel Guide"); şehri olmayan genel yazılar "TripSpoiler Travel Guides". Pano Pinterest'te aynı adla
     * varsa o kullanılır, yoksa açılır; eşleşme "pinterest_boards" ayarında saklanır.
     * Tekrar pinlerde çift turlar (2., 4. pin) şehrin ülkesinin panosuna gider ("Italy Travel Guide"): aynı kayıt aynı panoya
     * art arda düşmez, ülke panosu da kendi kitlesini toplar.
     */
    public function boardFor(Blog|Activity|Attraction $item, int $round = 1): string
    {
        if ($id = self::boardId()) {
            return $id;
        }
        // aktivite / yer: kendi şehrinin panosu (o şehrin blog yazılarıyla aynı pano)
        $city = !$item instanceof Blog ? $item->city : ($item->cities()->orderBy('name')->first() ?? $item->city);
        $country = $round % 2 === 0 && self::countryBoards() ? $city?->country : null;
        $key = $country ? 'country:' . $country->id : ($city ? 'city:' . $city->id : 'general');
        $map = self::boardMap();
        if (isset($map[$key]['id'])) {
            return $map[$key]['id'];
        }

        $name = $country ? $country->name . ' Travel Guide' : ($city ? $city->name . ' Travel Guide' : self::BOARD_NAME);
        $board = collect($this->boards())->first(fn ($b) => mb_strtolower($b['name']) === mb_strtolower($name));
        if (!$board) {
            try {
                $created = $this->request('post', '/boards', [
                'name' => $name,
                'description' => match (true) {
                    (bool) $country => "Things to do, travel tips and city guides for {$country->name} from tripspoiler.com.",
                    (bool) $city => "Things to do, travel tips, itineraries and guides for {$city->name} from tripspoiler.com.",
                    default => self::BOARD_DESCRIPTION,
                },
                'privacy' => 'PUBLIC',
                ]);
            } catch (\RuntimeException $e) {
                // izin yok (eski bağlantı pano açma iznini içermiyor)
                if (in_array($e->getCode(), [401, 403], true)) {
                    throw new \RuntimeException(__('Pinterest\'te pano açma izni yok. Yönetim › Pinterest\'te "Bağlantıyı kaldır" deyip yeniden bağlan.') . ' (' . $e->getMessage() . ')', $e->getCode());
                }
                throw $e;
            }
            $board = ['id' => (string) $created['id'], 'name' => (string) ($created['name'] ?? $name)];
            $this->boards = null; // yeni pano listeye girsin
        }
        $map[$key] = $board;
        Setting::put('pinterest_boards', json_encode($map, JSON_UNESCAPED_UNICODE));

        return $board['id'];
    }

    /** Otomatik açılan / bulunan panolar: ['city:12' => ['id' => …, 'name' => 'Rome Travel Guide'], 'general' => …] */
    public static function boardMap(): array
    {
        return json_decode((string) Setting::get('pinterest_boards'), true) ?: [];
    }

    /** Pinterest'te silinen otomatik pano: eşleşme unutulur, sonraki denemede yeniden bulunur / açılır */
    private function forgetBoard(string $boardId): void
    {
        $map = array_filter(self::boardMap(), fn ($b) => ($b['id'] ?? null) !== $boardId);
        Setting::put('pinterest_boards', json_encode($map, JSON_UNESCAPED_UNICODE));
    }

    /** @var list<array{id: string, name: string}>|null istek boyunca bir kez çekilir */
    private ?array $boards = null;

    /** @return list<array{id: string, name: string}> */
    public function boards(): array
    {
        if ($this->boards !== null) {
            return $this->boards;
        }
        $boards = [];
        $bookmark = null;
        do {
            $page = $this->get('/boards', array_filter(['page_size' => 100, 'bookmark' => $bookmark]));
            foreach ($page['items'] ?? [] as $board) {
                $boards[] = ['id' => (string) $board['id'], 'name' => (string) $board['name']];
            }
            $bookmark = $page['bookmark'] ?? null;
        } while ($bookmark && count($boards) < 1000);

        return $this->boards = $boards;
    }

    /** Blogun sıradaki pini (bkz. sendItem) */
    public function send(Blog $blog, bool $manual = false): PinterestPin
    {
        return $this->sendItem($blog, $manual);
    }

    /** Aktivitenin (tur, bilet, şehir kartı) sıradaki pini (bkz. sendItem) */
    public function sendActivity(Activity $activity, bool $manual = false): PinterestPin
    {
        return $this->sendItem($activity, $manual);
    }

    /** Yer sayfasının (Topkapı Sarayı, Akropolis…) sıradaki pini (bkz. sendItem) */
    public function sendAttraction(Attraction $attraction, bool $manual = false): PinterestPin
    {
        return $this->sendItem($attraction, $manual);
    }

    /**
     * Kaydın sıradaki pinini gönderir. 1. pin: kaydın İngilizce adı, kendi kısa metni, ilk resmi, şehrin panosu.
     * Sonrakiler (kayıt başına en fazla perItem()): her seferinde kullanılmamış bir resim ve kullanılmamış bir açı
     * (PinterestCreative), aynı kayıt en az MIN_GAP_DAYS gün arayla; bağlantı hep aynı (sitedeki asıl adres).
     * Kurala uymayan gönderim (çok erken, hak dolu, resim yok) Pinterest'e gitmez, kayıt da tutulmaz; sebebi error'da döner.
     */
    public function sendItem(Blog|Activity|Attraction $item, bool $manual = false): PinterestPin
    {
        $pin = new PinterestPin([self::column($item) => $item->id, 'board_id' => self::boardId(), 'manual' => $manual]);
        $item->unsetRelation('pinterestPins');
        if (($why = self::blocker($item)) !== null) {
            $pin->error = $why;

            return $pin;
        }
        $creative = self::nextCreative($item);
        $pin->fill(['round' => $creative['round'], 'angle' => $creative['angle'], 'image_path' => $creative['image'], 'title' => $creative['title']]);

        return $this->pin($pin, fn () => [$this->boardFor($item, $creative['round']), $creative['title'], $creative['description'],
            $item->siteUrl(), ImageUploader::url($creative['image'])]);
    }

    /** pinterest_pins'te kaydın sütunu */
    private static function column(Blog|Activity|Attraction $item): string
    {
        return match (true) {
            $item instanceof Activity => 'activity_id',
            $item instanceof Attraction => 'attraction_id',
            default => 'blog_id',
        };
    }

    /** Kaydın başarılı pinleri (en yenisi önce) */
    private static function sentPins(Blog|Activity|Attraction $item)
    {
        return $item->pinterestPins->whereNotNull('pin_id')->values();
    }

    /** Tek resmi olan kayıt için iki pin arası daha uzun */
    public static function gapDays(Blog|Activity|Attraction $item): int
    {
        return count(PinterestCreative::images($item)) === 1 ? self::SINGLE_IMAGE_GAP_DAYS : self::MIN_GAP_DAYS;
    }

    /** Kayıt en erken ne zaman yeniden pinlenebilir (hiç gitmediyse null: hemen) */
    public static function nextAllowedAt(Blog|Activity|Attraction $item): ?\Illuminate\Support\Carbon
    {
        $last = self::sentPins($item)->max('created_at');

        return $last ? \Illuminate\Support\Carbon::parse($last)->addDays(self::gapDays($item)) : null;
    }

    /**
     * Kaydın sıradaki pininin yaratıcı kısmı (aralık bakılmaz): kullanılmamış ilk açı ve kullanılmamış ilk resim.
     * Resim kalmadıysa yalnızca tek resimli kaydın 2. pini aynı resmi (farklı açıyla) kullanabilir.
     *
     * @return array{round: int, angle: string, title: string, description: string, image: string}|null
     */
    public static function nextCreative(Blog|Activity|Attraction $item): ?array
    {
        $sent = self::sentPins($item);
        $images = PinterestCreative::images($item);
        if (!$images) {
            return null;
        }
        // eski kayıtlarda (açı / resim saklanmadan önce) ana açı ve ilk resim kullanılmış sayılır
        $usedAngles = $sent->map(fn ($p) => $p->angle ?: 'main')->all();
        $angle = collect(PinterestCreative::angles($item))->first(fn ($a) => !in_array($a['angle'], $usedAngles, true));
        if (!$angle) {
            return null;
        }
        $usedImages = $sent->map(fn ($p) => $p->image_path ?: $images[0])->all();
        $image = collect($images)->first(fn ($p) => !in_array($p, $usedImages, true));
        if ($image === null) {
            if (count($images) !== 1 || $sent->count() !== 1) {
                return null;
            }
            $image = $images[0];
        }

        return ['round' => $sent->count() + 1, 'image' => $image] + $angle;
    }

    /** Kayıt toplamda kaç pin daha alabilir (resim, açı ve kayıt başı sınıra göre) */
    public static function remaining(Blog|Activity|Attraction $item): int
    {
        $images = PinterestCreative::images($item);
        if (!$images) {
            return 0;
        }
        $cap = min(self::perItem(), count($images) === 1 ? self::SINGLE_IMAGE_MAX : count($images), count(PinterestCreative::angles($item)));

        return max(0, $cap - self::sentPins($item)->count());
    }

    /** Kayıt şimdi pinlenemezse sebebi (Türkçe), pinlenebilirse null */
    public static function blocker(Blog|Activity|Attraction $item): ?string
    {
        $count = self::sentPins($item)->count();
        $images = PinterestCreative::images($item);
        if (!$images) {
            return match (true) {
                $item instanceof Activity => __('Aktivitenin resmi yok; Pinterest resimsiz pin kabul etmez.'),
                $item instanceof Attraction => __('Yerin resmi yok; Pinterest resimsiz pin kabul etmez.'),
                default => __('Blogun kapak resmi yok; Pinterest resimsiz pin kabul etmez.'),
            };
        }
        if ($count >= self::perItem()) {
            return __('Bu kayıt Pinterest\'e :count kez gönderildi; kayıt başına en fazla :max pin gider (Yönetim › Pinterest ayarı).', ['count' => $count, 'max' => self::perItem()]);
        }
        if (count($images) === 1 && $count >= self::SINGLE_IMAGE_MAX) {
            return __('Tek resmi var; tek resimli kayıt en fazla :max kez pinlenir. Yeni pin için resim ekle.', ['max' => self::SINGLE_IMAGE_MAX]);
        }
        if (($next = self::nextAllowedAt($item)) && $next->isFuture()) {
            return __('Bu kayıt :last tarihinde pinlendi; spam sayılmasın diye aynı kayıt en erken :next tarihinde tekrar gider.', [
                'last' => \Illuminate\Support\Carbon::parse(self::sentPins($item)->max('created_at'))->format('d.m.Y'), 'next' => $next->format('d.m.Y'),
            ]);
        }
        if (!self::nextCreative($item)) {
            return __('Yeni pin için kullanılmamış resim ya da farklı başlık/açıklama kalmadı (resim, SSS ya da öne çıkanlar eklenince yeniden gider).');
        }

        return null;
    }

    /**
     * Ortak gönderim: $prepare [pano, başlık, açıklama, bağlantı, resim adresi] verir.
     */
    private function pin(PinterestPin $pin, \Closure $prepare): PinterestPin
    {
        try {
            [$board, $title, $description, $link, $image] = $prepare();
            $pin->board_id = $board;
            $response = $this->request('post', '/pins', [
                'board_id' => $board,
                'title' => Str::limit($title, 97),
                'description' => Str::limit(strip_tags($description), 490),
                'link' => $link,
                'alt_text' => Str::limit($title, 490),
                'media_source' => ['source_type' => 'image_url', 'url' => $image],
            ]);
            $pin->pin_id = (string) $response['id'];
        } catch (\Throwable $e) {
            $pin->error = Str::limit($e->getMessage(), 490);
            if ($e->getCode() === 404 && $pin->board_id && !self::boardId()) {
                $this->forgetBoard($pin->board_id);
            }
            // Uygulama henüz "Trial" erişimde: Pinterest gerçek pin açtırmaz. Otomatik gönderim durur, kayıt deneme hakkı
            // harcamadan sırada kalır (kayıt tutulmaz); Standard erişim gelince panelden yeniden açılır.
            if (self::isTrialError($e->getMessage())) {
                Setting::put('pinterest_enabled', '0');
                if (!self::trialBlocked()) {
                    \App\Support\Notify::admins('system', __('Pinterest otomatik gönderimi durdu'), __('Uygulama henüz "Trial" erişimde; Standard erişim gelince panelden yeniden aç.'), route('pinterest.index'));
                }
                Setting::put('pinterest_trial_blocked', '1');

                return $pin;
            }
            // Pinterest "çok hızlı" ya da "spam" dedi: sıra birkaç saat durur, kayıt deneme hakkı harcamaz (kayıt tutulmaz)
            if ($hours = self::backoffHours($e)) {
                self::pause($hours, $e->getMessage());

                return $pin;
            }
        }
        $pin->save();

        return $pin;
    }

    public static function isTrialError(string $message): bool
    {
        return str_contains($message, 'Trial access');
    }

    /** Son denemede Pinterest "Trial erişim gerçek pin açamaz" dedi mi (Standard erişim bekleniyor) */
    public static function trialBlocked(): bool
    {
        return Setting::get('pinterest_trial_blocked') === '1';
    }

    /**
     * Pinterest hız sınırı (429) ya da spam / engel uyarısı verdiyse sıranın kaç saat duracağı; başka hatada null.
     * Son 7 günde yine durduysa süre her seferinde ikiye katlanır (6 → 12 → 24…, en fazla 72 saat).
     */
    public static function backoffHours(\Throwable $e): ?int
    {
        $m = mb_strtolower($e->getMessage());
        $base = match (true) {
            $e->getCode() === 429 || str_contains($m, 'rate limit') || str_contains($m, 'too many') => 6,
            str_contains($m, 'spam') || str_contains($m, 'blocked') || str_contains($m, 'suspicious') || str_contains($m, 'unusual activity') => 24,
            default => null,
        };
        if ($base === null) {
            return null;
        }
        $strikes = collect(json_decode((string) Setting::get('pinterest_pause_log'), true) ?: [])
            ->filter(fn ($t) => $t > now()->subDays(7)->timestamp)->count();

        return min(72, $base * 2 ** $strikes);
    }

    /** Sırayı $hours saat durdurur, sebebini saklar ve yöneticilere bildirir */
    private static function pause(int $hours, string $reason): void
    {
        $until = now()->addHours($hours);
        Setting::put('pinterest_paused_until', (string) $until->timestamp);
        Setting::put('pinterest_pause_reason', Str::limit($reason, 480));
        $log = json_decode((string) Setting::get('pinterest_pause_log'), true) ?: [];
        Setting::put('pinterest_pause_log', json_encode(array_slice([...$log, now()->timestamp], -10)));
        \App\Support\Notify::admins('system', __('Pinterest sırası :hours saat durdu', ['hours' => $hours]),
            __('Pinterest uyardı: :reason. :until sonra kendiliğinden devam eder.', ['reason' => Str::limit($reason, 200), 'until' => $until->format('d.m H:i')]), route('pinterest.index'));
    }

    /** Sıra beklemedeyse ne zamana kadar (yoksa null) */
    public static function pausedUntil(): ?\Illuminate\Support\Carbon
    {
        $ts = (int) Setting::get('pinterest_paused_until');

        return $ts > now()->timestamp ? \Illuminate\Support\Carbon::createFromTimestamp($ts, config('app.timezone')) : null;
    }

    public static function pauseReason(): ?string
    {
        return self::pausedUntil() ? Setting::get('pinterest_pause_reason') : null;
    }

    /** Beklemeyi elle kaldırır (panelde "Şimdi devam et") */
    public static function resume(): void
    {
        Setting::put('pinterest_paused_until', null);
        Setting::put('pinterest_pause_reason', null);
    }

    /** Sıradaki yayındaki bloglar (resimli) */
    private static function publishedBlogs()
    {
        return Blog::where('active', true)->where(fn ($q) => $q->whereNull('published_at')->orWhere('published_at', '<=', now()))
            ->whereNotNull('cover_path');
    }

    /** Hiç başarıyla gönderilmemiş, son RETRY_HOURS saatte hata vermemiş, MAX_TRIES kez denenmemiş */
    private static function fresh($query)
    {
        return $query->whereDoesntHave('pinterestPins', fn ($q) => $q->whereNotNull('pin_id'))
            // gönderilemeyen kayıt RETRY_HOURS saat sonra yeniden denenir; MAX_TRIES kez olmazsa durur
            // (panelde "Hepsini yeniden sıraya al" ya da "Şimdi gönder" ile yine gönderilebilir)
            ->whereDoesntHave('pinterestPins', fn ($q) => $q->whereNull('pin_id')->where('created_at', '>', now()->subHours(self::RETRY_HOURS)))
            ->has('pinterestPins', '<', self::MAX_TRIES);
    }

    /** Otomatik sıradaki yeni bloglar (1. pin): yayında, kapaklı, hiç gönderilmemiş, eskiden yeniye */
    public static function queue()
    {
        return self::fresh(self::publishedBlogs())->orderByRaw('published_at IS NULL')->orderBy('published_at')->orderBy('id');
    }

    /** Aktiviteler de gönderilsin mi (Yönetim › Pinterest; varsayılan evet) */
    public static function activitiesEnabled(): bool
    {
        return Setting::get('pinterest_activities') !== '0';
    }

    /** Otomatik sıradaki yeni aktiviteler (1. pin): sitede görünen, resimli, hiç gönderilmemiş; popülerler önce */
    public static function activityQueue()
    {
        return self::fresh(Activity::visible()->whereHas('images'))
            ->orderByDesc('is_popular')->orderBy('city_id')->orderBy('sort_order')->orderBy('id');
    }

    /** Yer sayfaları da gönderilsin mi (Yönetim › Pinterest; varsayılan evet) */
    public static function attractionsEnabled(): bool
    {
        return Setting::get('pinterest_attractions') !== '0';
    }

    /** Otomatik sıradaki yeni yerler (1. pin): sitede görünen (aktif, resimli, şehri açık), hiç gönderilmemiş; şehir şehir */
    public static function attractionQueue()
    {
        return self::fresh(Attraction::visible())->orderBy('city_id')->orderBy('sort_order')->orderBy('id');
    }

    /** Türün açık olduğu ve sıradaki pinin metni/resmi için gereken ilişkiler */
    private const TYPES = ['blog', 'attraction', 'activity'];

    private static function typeEnabled(string $type): bool
    {
        return match ($type) {
            'activity' => self::activitiesEnabled(),
            'attraction' => self::attractionsEnabled(),
            default => true,
        };
    }

    private static function withCreative(string $type): array
    {
        return match ($type) {
            'activity' => ['images', 'cover', 'faqs', 'city.country'],
            'attraction' => ['faqs', 'city.country'],
            default => ['images', 'faqs'],
        };
    }

    /** Türün yeni (1. pin) sırası */
    private static function freshQueue(string $type)
    {
        $query = match ($type) {
            'activity' => self::activityQueue(),
            'attraction' => self::attractionQueue(),
            default => self::queue(),
        };

        return $query->with(self::withCreative($type));
    }

    /**
     * Tekrar pin sırası (2., 3.… pin): en az bir kez gitmiş, kayıt başı hakkı dolmamış, son :RETRY_HOURS saatte hata vermemiş.
     * Önce az pini olanlar, sonra en uzun süredir pinlenmeyenler. $dueOnly: sadece aralığı (14 gün) dolmuş olanlar.
     */
    public static function repinQuery(string $type, bool $dueOnly = true)
    {
        $sent = fn ($q) => $q->whereNotNull('pin_id');
        $base = match ($type) {
            'activity' => Activity::visible()->whereHas('images'),
            'attraction' => Attraction::visible(),
            default => self::publishedBlogs(),
        };

        return $base->whereHas('pinterestPins', $sent)
            ->whereHas('pinterestPins', $sent, '<', self::perItem())
            ->when($dueOnly, fn ($q) => $q->whereDoesntHave('pinterestPins', fn ($q) => $q->whereNotNull('pin_id')->where('created_at', '>', now()->subDays(self::MIN_GAP_DAYS))))
            ->whereDoesntHave('pinterestPins', fn ($q) => $q->whereNull('pin_id')->where('created_at', '>', now()->subHours(self::RETRY_HOURS)))
            ->withCount(['pinterestPins as pinterest_sent_count' => $sent])
            ->withMax(['pinterestPins as pinterest_last_at' => $sent], 'created_at')
            ->with(['pinterestPins', ...self::withCreative($type)])
            ->orderBy('pinterest_sent_count')->orderBy('pinterest_last_at')->orderBy('id');
    }

    /** Şimdi tekrar pinlenebilecek kayıtlar (en fazla $limit): kural engeli yok, son başarıdan sonra MAX_TRIES kez hata vermemiş */
    public static function repinQueue(string $type, int $limit)
    {
        if (self::perItem() < 2 || !self::typeEnabled($type)) {
            return collect();
        }

        return self::repinQuery($type)->limit(max(50, $limit * 4))->get()
            ->filter(function ($item) {
                $lastId = (int) self::sentPins($item)->max('id');

                return self::blocker($item) === null
                    && $item->pinterestPins->whereNull('pin_id')->where('id', '>', $lastId)->count() < self::MAX_TRIES;
            })->take($limit)->values();
    }

    /** Günlük sıra: 4'lük döngüde blog, yer, blog, aktivite (bloglar hakkın yarısını alır, öncelik onlarda) */
    private const ROTATION = [
        ['blog', 'attraction', 'activity'],
        ['attraction', 'activity', 'blog'],
        ['blog', 'attraction', 'activity'],
        ['activity', 'attraction', 'blog'],
    ];

    /**
     * Otomatik sıranın aday listeleri (her biri en fazla $limit): önce yeni kayıtlar (1. pin), sonra tekrar pinler. Kapalı tür boş gelir.
     *
     * @return array{fresh: array<string, \Illuminate\Support\Collection>, repin: array<string, \Illuminate\Support\Collection>}
     */
    private static function candidates(int $limit): array
    {
        $out = [];
        foreach (self::TYPES as $type) {
            $out['fresh'][$type] = self::typeEnabled($type) ? self::freshQueue($type)->limit($limit)->get() : collect();
            $out['repin'][$type] = self::repinQueue($type, $limit);
        }

        return $out;
    }

    /**
     * Günün $slot'uncu gönderimi için sıradaki kayıt: yeni kayıtlar her zaman önce (döngüdeki tür sırasıyla),
     * hiç yeni kalmadıysa tekrar pinler (yine aynı tür sırasıyla).
     */
    private static function pick(int $slot, array $candidates): Blog|Activity|Attraction|null
    {
        foreach (['fresh', 'repin'] as $pool) {
            foreach (self::ROTATION[$slot % count(self::ROTATION)] as $type) {
                if ($item = $candidates[$pool][$type]->shift()) {
                    return $item;
                }
            }
        }

        return null;
    }

    /** Bugün otomatik sırayla yapılan gönderimler (hatalılar da sayılır: hata tekrar tekrar denenip günü doldurmasın) */
    public static function sentToday(): int
    {
        return PinterestPin::where('manual', false)->where('created_at', '>=', now()->startOfDay())->count();
    }

    /**
     * Seçilen ileri bir günde otomatik sıranın göndereceği liste: sendScheduled()'ın saat başı (:07) mantığı bugünden o güne
     * kadar taklit edilir. Yeni kayıtlar önce; tekrar pinler aralıkları (14 / 30 gün) dolunca sıraya girer, taklitte giden yeni
     * kayıt da aralığı dolunca 2. pinine döner. Bekleme (Pinterest uyarısı) varsa o saatler atlanır.
     * Yeni eklenen içerik, hata ve elle gönderim sırayı değiştirebilir.
     *
     * @return array<int, array{at: \Illuminate\Support\Carbon, item: Blog|Activity|Attraction, round: int}>
     */
    public static function plan(\Illuminate\Support\Carbon $day, ?int &$before = null): array
    {
        $before = 0;
        $today = now()->startOfDay();
        $days = (int) $today->diffInDays($day->copy()->startOfDay());
        if ($days < 0 || $days > 120) {
            return [];
        }
        $limit = self::daily() * ($days + 1);
        $fresh = [];
        $pool = [];
        foreach (self::TYPES as $type) {
            $fresh[$type] = self::typeEnabled($type) ? self::freshQueue($type)->limit($limit)->get() : collect();
            $pool[$type] = [];
            if (self::perItem() > 1 && self::typeEnabled($type)) {
                foreach (self::repinQuery($type, false)->limit(600)->get() as $item) {
                    if (($left = self::remaining($item)) > 0) {
                        $pool[$type][] = ['item' => $item, 'round' => (int) $item->pinterest_sent_count + 1, 'left' => $left,
                            'next' => \Illuminate\Support\Carbon::parse($item->pinterest_last_at)->addDays(self::gapDays($item))];
                    }
                }
            }
        }
        $paused = self::pausedUntil();

        $out = [];
        for ($d = 0; $d <= $days; $d++) {
            $date = $today->copy()->addDays($d);
            $sent = $d === 0 ? self::sentToday() : 0;
            // bugün: bu saatin :07 çalışması geçtiyse bir sonraki saatten başlar
            $from = $d === 0 ? (int) now()->format('G') + (now()->minute >= 7 ? 1 : 0) : self::FIRST_HOUR;
            for ($h = max(self::FIRST_HOUR, $from); $h <= self::LAST_HOUR; $h++) {
                $at = $date->copy()->setTime($h, 7);
                if ($paused && $at->lt($paused)) {
                    continue;
                }
                $left = self::daily() - $sent;
                if ($left <= 0) {
                    break;
                }
                $n = (int) ceil($left / (self::LAST_HOUR - $h + 1));
                for ($i = 0; $i < $n; $i++) {
                    $row = self::simulatePick($sent, $fresh, $pool, $at);
                    if (!$row) {
                        break; // bu saat gidecek yok; sonraki saatte bir tekrar pinin aralığı dolmuş olabilir
                    }
                    $sent++;
                    if ($d === $days) {
                        $out[] = ['at' => $at] + $row;
                    } else {
                        $before++;
                    }
                }
            }
        }

        return $out;
    }

    /** plan() için pick(): yeni kayıt önce; sonra aralığı dolmuş tekrar pinlerden en az pini olan / en eski */
    private static function simulatePick(int $slot, array &$fresh, array &$pool, \Illuminate\Support\Carbon $at): ?array
    {
        $types = self::ROTATION[$slot % count(self::ROTATION)];
        foreach ($types as $type) {
            if ($item = $fresh[$type]->shift()) {
                if (self::perItem() > 1 && ($left = self::remaining($item) - 1) > 0) {
                    $pool[$type][] = ['item' => $item, 'round' => 2, 'left' => $left, 'next' => $at->copy()->addDays(self::gapDays($item))];
                }

                return ['item' => $item, 'round' => 1];
            }
        }
        foreach ($types as $type) {
            $best = null;
            foreach ($pool[$type] as $k => $entry) {
                if ($entry['next']->lte($at) && ($best === null || [$entry['round'], $entry['next']] < [$pool[$type][$best]['round'], $pool[$type][$best]['next']])) {
                    $best = $k;
                }
            }
            if ($best !== null) {
                $entry = $pool[$type][$best];
                if (--$pool[$type][$best]['left'] > 0) {
                    $pool[$type][$best]['round']++;
                    $pool[$type][$best]['next'] = $at->copy()->addDays(self::gapDays($entry['item']));
                } else {
                    unset($pool[$type][$best]);
                }

                return ['item' => $entry['item'], 'round' => $entry['round']];
            }
        }

        return null;
    }

    /**
     * Saat başı çalışır: günlük hakkı kalan saatlere bölerek gönderir (20/gün ≈ saatte 1–2).
     *
     * @return int gönderilmeye çalışılan kayıt sayısı (blog, yer, aktivite)
     */
    public function sendScheduled(): int
    {
        if (!self::enabled() || !self::connected() || self::pausedUntil()) {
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
        $now = (int) ceil($left / (self::LAST_HOUR - $hour + 1));

        // Sırayla: yeni kayıtlar önce (blog, yer, blog, aktivite…), sonra tekrar pinler; toplam yine günlük hak kadar
        $candidates = self::candidates($now);
        $sent = 0;
        $base = self::sentToday();
        for ($i = 0; $i < $now && self::enabled() && !self::pausedUntil(); $i++) {
            $item = self::pick($base + $i, $candidates);
            if (!$item) {
                break;
            }
            $this->sendItem($item);
            $sent++;
        }

        return $sent;
    }

    private function get(string $path, array $query = []): array
    {
        return $this->request('get', $path, $query);
    }

    private function request(string $method, string $path, array $data = []): array
    {
        $response = Http::withToken($this->token())->acceptJson()->timeout(30)->{$method}(self::API . $path, $data);
        if ($response->failed()) {
            throw new \RuntimeException(__('Pinterest hatası (:code): :message', [
                'code' => $response->status(),
                'message' => $response->json('message') ?? Str::limit($response->body(), 200),
            ]), $response->status());
        }

        return $response->json() ?? [];
    }

    /** Geçerli erişim anahtarı; süresi bir günden az kaldıysa önce yenilenir */
    private function token(): string
    {
        if (!self::connected()) {
            throw new \RuntimeException(__('Pinterest bağlı değil.'));
        }
        if ((int) Setting::get('pinterest_token_expires_at') < now()->addDay()->timestamp) {
            $this->storeTokens($this->tokenRequest([
                'grant_type' => 'refresh_token',
                'refresh_token' => self::decrypt(Setting::get('pinterest_refresh_token')),
            ]));
        }

        return (string) self::decrypt(Setting::get('pinterest_access_token'));
    }

    private function tokenRequest(array $form): array
    {
        $response = Http::asForm()->withBasicAuth((string) self::appId(), (string) self::appSecret())
            ->acceptJson()->timeout(30)->post(self::API . '/oauth/token', $form);
        if ($response->failed() || !$response->json('access_token')) {
            throw new \RuntimeException(__('Pinterest bağlantısı yapılamadı (:code): :message', [
                'code' => $response->status(),
                'message' => $response->json('message') ?? Str::limit($response->body(), 200),
            ]));
        }

        return $response->json();
    }

    private function storeTokens(array $tokens): void
    {
        Setting::put('pinterest_access_token', Crypt::encryptString($tokens['access_token']));
        if (!empty($tokens['scope'])) {
            Setting::put('pinterest_scope', (string) $tokens['scope']);
        }
        if (!empty($tokens['refresh_token'])) { // yenilemede yeni refresh_token gelmeyebilir
            Setting::put('pinterest_refresh_token', Crypt::encryptString($tokens['refresh_token']));
        }
        Setting::put('pinterest_token_expires_at', (string) (now()->timestamp + (int) ($tokens['expires_in'] ?? 2592000)));
    }

    private static function decrypt(?string $value): ?string
    {
        try {
            return filled($value) ? Crypt::decryptString($value) : null;
        } catch (\Throwable) {
            return null;
        }
    }

    /** Otomatik denemesi biten (MAX_TRIES kez gönderilemeyen) bloglar */
    public static function givenUp()
    {
        return Blog::whereDoesntHave('pinterestPins', fn ($q) => $q->whereNotNull('pin_id'))
            ->has('pinterestPins', '>=', self::MAX_TRIES);
    }
}
