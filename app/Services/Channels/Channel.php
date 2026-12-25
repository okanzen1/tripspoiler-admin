<?php

namespace App\Services\Channels;

use App\Models\Activity;
use App\Models\Blog;
use App\Models\ChannelPost;
use App\Models\Setting;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;

/**
 * Otomatik paylaşım kanalı (Bluesky, Mastodon, Telegram, Facebook sayfası, Threads). Ortak olanlar burada:
 * ayarlar (ch_{kanal}_…; gizliler şifreli), sıra, günlük sayılar, gönderme, silme. Her kanal yalnızca
 * bağlantıyı (verify), gönderimi (publish) ve silmeyi (remove) yazar.
 *
 * Sıra: yayında + kapaklı bloglar (yeniden eskiye) ve sitede görünen aktiviteler (popülerler önce); her kayıt bir
 * kanala bir kez gider. Günde "daily" blog + "daily_activities" aktivite (varsayılan 2 + 2), 10:00–20:00 arasına
 * rastgele yayılır (php artisan channels:send, saat başı).
 */
abstract class Channel
{
    public const FIRST_HOUR = 10;

    public const LAST_HOUR = 20;

    public const MAX_TRIES = 3;

    public const RETRY_HOURS = 3;

    abstract public function key(): string;

    abstract public function name(): string;

    /** Marka rengi (panel başlığı) */
    abstract public function color(): string;

    /** Panel ikonunun SVG içi */
    abstract public function icon(): string;

    /** Kurulum adımları (Türkçe, sırayla) */
    abstract public function steps(): array;

    /**
     * Bağlantı bilgileri: ad → [etiket, gizli mi, ipucu, örnek, isteğe bağlı mı]
     *
     * @return array<string, array{0: string, 1: bool, 2?: ?string, 3?: ?string, 4?: bool}>
     */
    abstract public function fields(): array;

    /** Kayıtlı bilgilerle bağlantıyı dener; hesabın adını (ve adresini) kaydeder. Olmazsa hata fırlatır. */
    abstract protected function verify(): void;

    /** @return array{0: string, 1: ?string} [uzaktaki numara, gönderinin adresi] */
    abstract protected function publish(Payload $payload): array;

    abstract protected function remove(ChannelPost $post): void;

    /** Gönderilerin dili (ör. Misskey: ja); o dilde çeviri yoksa İngilizce */
    public function locale(): string
    {
        return 'en';
    }

    /** true: yalnızca locale() dilinde çevirisi olan kayıtlar gider (İngilizceye düşmez) */
    public function strictLocale(): bool
    {
        return false;
    }

    private function strictField(Blog|Activity|string $item): string
    {
        return ($item === Blog::class || $item instanceof Blog) ? 'title' : 'name';
    }

    /** OAuth ile bağlanan kanallar (Threads) "Bağlan" düğmesi gösterir */
    public function usesOAuth(): bool
    {
        return false;
    }

    /** OAuth düğmesinin yazısı (Türkçe ek kanala göre değişir) */
    public function connectLabel(): string
    {
        return __(':name\'e bağlan', ['name' => $this->name()]);
    }

    /** Saat başı çalışmadan önce (ör. anahtar yenileme) */
    public function maintain(): void {}

    // ---------- ayarlar ----------

    public function setting(string $name): ?string
    {
        return Setting::get('ch_'.$this->key().'_'.$name) ?: null;
    }

    public function put(string $name, ?string $value): void
    {
        Setting::put('ch_'.$this->key().'_'.$name, $value);
    }

    public function secret(string $name): ?string
    {
        try {
            return filled($v = $this->setting($name)) ? Crypt::decryptString($v) : null;
        } catch (\Throwable) {
            return null;
        }
    }

    public function putSecret(string $name, ?string $value): void
    {
        $this->put($name, filled($value) ? Crypt::encryptString($value) : null);
    }

    public function connected(): bool
    {
        return filled($this->setting('account'));
    }

    public function account(): ?string
    {
        return $this->setting('account');
    }

    public function accountUrl(): ?string
    {
        return self::safeUrl($this->setting('account_url'));
    }

    /** Dış servisten gelen adres yalnızca https ise kullanılır (javascript: vb. bağlantı olarak basılmasın) */
    public static function safeUrl(?string $url): ?string
    {
        return is_string($url) && preg_match('#^https://[^\s"\'<>]+$#i', $url) ? $url : null;
    }

    /** Varsayılan açık (bağlı değilken zaten bir şey gitmez); yalnızca panelden kapatılınca ya da bağlantı kaldırılınca kapalı */
    public function enabled(): bool
    {
        return $this->setting('enabled') !== '0';
    }

    public function daily(): int
    {
        $v = $this->setting('daily');

        return max(0, min($this->maxDaily(), $v === null ? 2 : (int) $v));
    }

    public function dailyActivities(): int
    {
        $v = $this->setting('daily_activities');

        return max(0, min($this->maxDailyActivities(), $v === null ? 2 : (int) $v));
    }

    /** Paneldeki "günde kaç blog" üst sınırı (Reddit gibi sıkı kanallarda düşük) */
    public function maxDaily(): int
    {
        return 20;
    }

    /** 0: kanala aktivite gitmez (panelde aktivite alanı ve sırası gizlenir) */
    public function maxDailyActivities(): int
    {
        return 20;
    }

    /**
     * Kanala özel seçimler (panelde "Otomatik gönderim" kutusunda): ad → [etiket, [değer → yazı], varsayılan, ipucu]
     *
     * @return array<string, array{0: string, 1: array<string, string>, 2: string, 3?: ?string}>
     */
    public function options(): array
    {
        return [];
    }

    public function option(string $name): string
    {
        $option = $this->options()[$name] ?? null;
        $value = $this->setting('opt_'.$name);

        return $option && isset($option[1][(string) $value]) ? (string) $value : (string) ($option[2] ?? '');
    }

    /** Panelde durumun altında gösterilecek uyarı (ör. "Reddit beklemede") */
    public function notice(): ?string
    {
        return null;
    }

    /** Ayarlar kaydedilince (ör. bekleme kaldırılır) */
    public function resume(): void {}

    /** Paneldeki form: gizli alan boş bırakılırsa eskisi kalır; kaydedince bağlantı denenir, olursa gönderim açılır */
    public function saveCredentials(array $input): void
    {
        foreach ($this->fields() as $name => $field) {
            $value = trim((string) ($input[$name] ?? ''));
            if ($field[1]) {
                if ($value !== '') {
                    $this->putSecret($name, $value);
                }
            } else {
                $this->put($name, $value !== '' ? $value : null);
            }
        }
        if ($this->usesOAuth()) {
            return;
        }
        try {
            $this->verify();
        } catch (\Throwable $e) {
            $this->put('account', null);
            throw $e;
        }
        $this->put('enabled', '1');
    }

    public function hasCredentials(): bool
    {
        foreach ($this->fields() as $name => $field) {
            if (! ($field[4] ?? false) && blank($field[1] ? $this->secret($name) : $this->setting($name))) {
                return false;
            }
        }

        return true;
    }

    public function disconnect(): void
    {
        foreach (array_keys($this->fields()) as $name) {
            $this->put($name, null);
        }
        foreach (['account', 'account_url', 'token', 'token_expires_at', 'user_id', 'extra'] as $name) {
            $this->put($name, null);
        }
        $this->put('enabled', '0');
    }

    // ---------- sıra ve gönderim ----------

    public function queue()
    {
        return Blog::where('active', true)->where(fn ($q) => $q->whereNull('published_at')->orWhere('published_at', '<=', now()))
            ->whereNotNull('cover_path')
            ->whereNotIn('id', $this->doneIds('blog_id'))
            ->when($this->strictLocale(), fn ($q) => $q->whereNotNull('title->'.$this->locale())->where('title->'.$this->locale(), '!=', ''))
            ->orderByDesc('published_at')->orderByDesc('id');
    }

    public function activityQueue()
    {
        return Activity::visible()
            ->whereNotIn('id', $this->doneIds('activity_id'))
            ->when($this->strictLocale(), fn ($q) => $q->whereNotNull('name->'.$this->locale())->where('name->'.$this->locale(), '!=', ''))
            ->orderByDesc('is_popular')->orderBy('sort_order')->orderBy('id');
    }

    /** Bu kanala gitmiş, yakında denenmiş ya da denemesi bitmiş kayıtlar (sıraya girmez) */
    private function doneIds(string $column)
    {
        return ChannelPost::where('channel', $this->key())->whereNotNull($column)
            ->where(fn ($q) => $q->whereNotNull('remote_id')->orWhere('created_at', '>', now()->subHours(self::RETRY_HOURS)))
            ->select($column)
            ->union(
                ChannelPost::where('channel', $this->key())->whereNotNull($column)->whereNull('remote_id')
                    ->groupBy($column)->havingRaw('count(*) >= ?', [self::MAX_TRIES])->select($column)
            );
    }

    public function sentToday(?string $kind = null): int
    {
        return ChannelPost::where('channel', $this->key())->where('manual', false)->where('created_at', '>=', now()->startOfDay())
            ->when($kind === 'blog', fn ($q) => $q->whereNotNull('blog_id'))
            ->when($kind === 'activity', fn ($q) => $q->whereNotNull('activity_id'))
            ->count();
    }

    public function send(Blog|Activity $item, bool $manual = false): ChannelPost
    {
        $column = $item instanceof Blog ? 'blog_id' : 'activity_id';
        $post = new ChannelPost(['channel' => $this->key(), $column => $item->id, 'manual' => $manual]);
        if ($this->strictLocale() && blank($item->getTranslation($this->strictField($item), $this->locale(), false))) {
            $post->error = __(':name kanalına yalnızca :lang çevirisi olan kayıtlar gider.', ['name' => $this->name(), 'lang' => strtoupper($this->locale())]);

            return $post;
        }
        // aynı kayıt aynı kanala aynı anda iki kez gitmesin (çift tıklama ya da elle + otomatik aynı anda)
        $lock = \Illuminate\Support\Facades\Cache::lock('channel-send:'.$this->key().':'.$column.':'.$item->id, 180);
        if (! $lock->get()) {
            $post->error = __('Bu kayıt şu anda zaten gönderiliyor.');

            return $post;
        }
        try {
            return $this->sendLocked($post, $item);
        } finally {
            $lock->release();
        }
    }

    private function sendLocked(ChannelPost $post, Blog|Activity $item): ChannelPost
    {
        $column = $item instanceof Blog ? 'blog_id' : 'activity_id';
        try {
            if (ChannelPost::where('channel', $this->key())->where($column, $item->id)->whereNotNull('remote_id')->exists()) {
                throw new \RuntimeException(__('Bu kayıt zaten :name kanalına gönderildi.', ['name' => $this->name()]));
            }
            [$post->remote_id, $url] = $this->publish(Payload::from($item, $this->locale()));
            $post->url = self::safeUrl($url);
            if (blank($post->remote_id)) {
                throw new \RuntimeException(__(':name gönderi numarası dönmedi.', ['name' => $this->name()]));
            }
        } catch (\Throwable $e) {
            $post->remote_id = null;
            $post->url = null;
            $post->error = Str::limit($e->getMessage(), 490);
        }
        $post->save();
        if (! $post->remote_id) {
            $this->alertIfFailing();
        }

        return $post;
    }

    /** Son 3 gönderim de hata verdiyse (ör. bağlantı koptu, anahtar geçersiz) */
    public function failing(): bool
    {
        $last = ChannelPost::where('channel', $this->key())->latest('id')->limit(3)->pluck('remote_id');

        return $last->count() === 3 && $last->filter()->isEmpty();
    }

    /** Üst üste hata: yöneticilere günde en fazla bir bildirim (panel zili) */
    private function alertIfFailing(): void
    {
        if ($this->failing() && $this->setting('alerted_on') !== now()->toDateString()) {
            $this->put('alerted_on', now()->toDateString());
            \App\Support\Notify::admins('system', __(':name gönderimi hata veriyor', ['name' => $this->name()]),
                Str::limit((string) ChannelPost::where('channel', $this->key())->latest('id')->value('error'), 200),
                route('channels.index', $this->key()));
        }
    }

    /** Saat başı: blog ve aktivite haklarını kalan saatlere rastgele yayarak gönderir */
    public function sendScheduled(): int
    {
        if (! $this->enabled() || ! $this->connected()) {
            return 0;
        }
        $hour = (int) now()->format('G');
        if ($hour < self::FIRST_HOUR || $hour > self::LAST_HOUR) {
            return 0;
        }
        $hoursLeft = self::LAST_HOUR - $hour + 1;
        $count = fn (int $left) => $left <= 0 ? 0 : intdiv($left, $hoursLeft) + (random_int(1, $hoursLeft) <= $left % $hoursLeft ? 1 : 0);

        $sent = 0;
        foreach ($this->queue()->limit($count($this->daily() - $this->sentToday('blog')))->get() as $blog) {
            $this->send($blog);
            $sent++;
        }
        foreach ($this->activityQueue()->limit($count($this->dailyActivities() - $this->sentToday('activity')))->get() as $activity) {
            $this->send($activity);
            $sent++;
        }

        return $sent;
    }

    /** Gönderiyi kanaldan siler; kayıt kalkar, yeniden sıraya girer */
    public function delete(ChannelPost $post): void
    {
        if ($post->remote_id) {
            $this->remove($post);
        }
        ChannelPost::where('channel', $this->key())
            ->where(fn ($q) => $post->blog_id ? $q->where('blog_id', $post->blog_id) : $q->where('activity_id', $post->activity_id))
            ->delete();
    }

    // ---------- yardımcılar ----------

    /** Resmi indirip kanalın sınırına göre küçültür (JPEG) */
    protected function jpeg(string $url, int $maxSide, int $maxBytes): string
    {
        $raw = app(\App\Services\Social\SafeImageFetcher::class)->fetch($url)['bytes'];
        $manager = new \Intervention\Image\ImageManager(new \Intervention\Image\Drivers\Gd\Driver);
        foreach ([[$maxSide, 82], [$maxSide, 70], [(int) ($maxSide * 0.75), 70], [(int) ($maxSide * 0.5), 65]] as [$side, $quality]) {
            $bytes = (string) $manager->read($raw)->scaleDown($side, $side)->toJpeg($quality);
            if (strlen($bytes) <= $maxBytes) {
                return $bytes;
            }
        }

        return $bytes;
    }

    /** Resmin herkese açık JPEG kopyası (WebP kabul etmeyen kanallar için; media diskinde channels/ altında) */
    protected function publicJpeg(string $url, int $maxSide = 1440): string
    {
        $path = 'channels/'.now()->format('Y/m').'/'.Str::lower(Str::random(20)).'.jpg';
        \Illuminate\Support\Facades\Storage::disk('media')->put($path, $this->jpeg($url, $maxSide, 7_000_000));

        return \Illuminate\Support\Facades\Storage::disk('media')->url($path);
    }

    /** Metni karakter sınırına sığdırır (kelime ortasından kesmez) */
    protected static function fit(string $text, int $limit): string
    {
        return mb_strlen($text) <= $limit ? $text : rtrim(mb_substr($text, 0, mb_strrpos(mb_substr($text, 0, $limit - 1), ' ') ?: $limit - 1)).'…';
    }

    protected static function fail(\Illuminate\Http\Client\Response $response, string $name): never
    {
        $json = $response->json();
        $message = is_array($json)
            ? ($json['error']['message'] ?? $json['message'] ?? $json['error_description'] ?? $json['description'] ?? (is_string($json['error'] ?? null) ? $json['error'] : null))
            : null;
        throw new \RuntimeException(__(':name hatası (:code): :message', [
            'name' => $name,
            'code' => $response->status(),
            'message' => $message ?? Str::limit($response->body(), 200),
        ]), $response->status());
    }
}
