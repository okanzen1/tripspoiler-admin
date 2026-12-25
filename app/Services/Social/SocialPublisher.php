<?php

namespace App\Services\Social;

use App\Models\SocialPost;
use App\Services\Buffer;
use App\Services\Instagram;
use App\Services\TikTok;
use Illuminate\Support\Str;

/**
 * Planlı sosyal medya paylaşımlarını panel kendisi yapar (Metricool'un yerine). php artisan social:publish her dakika:
 *  - saati gelmiş "scheduled" kayıtlar ilgili platforma gönderilir (Instagram: hemen yayında; TikTok: işlenip yayına girer),
 *  - TikTok'ta işlenmekte olanların durumu sorulur,
 *  - başarısız deneme RETRY_MINUTES sonra tekrarlanır; MAX_TRIES denemeden sonra "failed" olur (sebebi kayıtta).
 * TikTok: Buffer bağlıysa Buffer üzerinden (herkese açık), değilse kendi TikTok uygulamamızla gider.
 * Platform bağlı değilse kayıt beklemede kalır (bağlanınca gider). Aynı kayıt iki kez gönderilmez: her deneme önce
 * kaydı "attempted_at" ile kilitler.
 */
class SocialPublisher
{
    public const MAX_TRIES = 3;

    public const RETRY_MINUTES = 30;

    /** Buffer'a verilmiş, sonucu beklenen gönderi (genel "publish:" önekinin altında: aynı durum sorgusuna girer) */
    private const BUFFER_PREFIX = 'publish:buffer:';

    /** TikTok bu kadar süre "işleniyor" derse başarısız sayılır */
    public const TIKTOK_TIMEOUT_MINUTES = 120;

    /** Bu kadar gecikmiş gönderiler birikim sayılır; aynı platformda en az CATCH_UP_GAP_HOURS arayla gider */
    public const CATCH_UP_LATE_MINUTES = 60;

    public const CATCH_UP_GAP_HOURS = 20;

    public function __construct(private Instagram $instagram, private TikTok $tiktok, private Buffer $buffer) {}

    public static function connected(string $platform): bool
    {
        return match ($platform) {
            'instagram' => Instagram::connected(),
            'tiktok' => Buffer::connected() || TikTok::connected(),
            default => false,
        };
    }

    /** TikTok onayı bekleniyor (yalnızca kendi uygulamamızla giderken; Buffer'ın onayı var) */
    public static function paused(string $platform): bool
    {
        return $platform === 'tiktok' && !Buffer::connected() && TikTok::paused();
    }

    /** @return array{published: int, failed: int, waiting: int} */
    public function run(int $limit = 10): array
    {
        $counts = ['published' => 0, 'failed' => 0, 'waiting' => 0];
        // TikTok onay beklerken TikTok gönderileri sırada kalır
        $platforms = array_values(array_filter(SocialPost::PLATFORMS, fn ($p) => self::connected($p) && !self::paused($p)));
        if (!$platforms) {
            return $counts;
        }

        $due = SocialPost::query()
            ->where('status', 'scheduled')
            ->whereNull('metricool_post_id') // Metricool kayıtlarını Metricool gönderir
            ->whereIn('platform', $platforms)
            ->whereNotNull('shared_at')->where('shared_at', '<=', now())
            // TikTok'ta işlenmekte olan son deneme de sorulmaya devam eder
            ->where(fn ($q) => $q->where('attempts', '<', self::MAX_TRIES)->orWhere('external_id', 'like', 'publish:%'))
            ->orderBy('shared_at')->limit($limit)->get();

        foreach ($due as $post) {
            if ($this->catchingUp($post)) {
                $counts['waiting']++;

                continue;
            }
            $result = $this->process($post);
            $counts[$result]++;
        }

        return $counts;
    }

    /**
     * Gecikmiş birikim (ör. platform günler sonra bağlandı) bir anda gitmesin: saatinden CATCH_UP_LATE_MINUTES fazla
     * gecikmiş gönderi, aynı platformda son CATCH_UP_GAP_HOURS içinde panelin paylaştığı bir gönderi varsa bekler.
     * Saatinde gidenler etkilenmez; birikim günde bir eriyerek gider.
     */
    private function catchingUp(SocialPost $post): bool
    {
        if ($post->shared_at->gt(now()->subMinutes(self::CATCH_UP_LATE_MINUTES)) || ($post->external_id && str_starts_with($post->external_id, 'publish:'))) {
            return false;
        }

        return SocialPost::query()->where('platform', $post->platform)->where('status', 'published')
            ->whereNull('metricool_post_id')->whereNotNull('attempted_at')
            ->where('published_at', '>=', now()->subHours(self::CATCH_UP_GAP_HOURS))->exists();
    }

    /** "Şimdi paylaş": saatini beklemeden gönderir. Döner: published | failed | waiting */
    public function publishNow(SocialPost $post): string
    {
        if ($post->status !== 'scheduled') {
            throw new \RuntimeException(__('Yalnızca planlanmış paylaşımlar gönderilebilir.'));
        }
        if ($post->metricool_post_id) {
            throw new \RuntimeException(__('Bu paylaşım Metricool\'da planlanmış; panel göndermez.'));
        }
        if (!self::connected($post->platform)) {
            throw new \RuntimeException(__(':platform bağlı değil.', ['platform' => self::label($post->platform)]));
        }
        // elle denemede bekleme süresi yok, ama aynı anda iki kez gönderilmesin
        $post->attempts = min($post->attempts, self::MAX_TRIES - 1);

        return $this->process($post, force: true);
    }

    private function process(SocialPost $post, bool $force = false): string
    {
        // TikTok'ta başlatılmış gönderi: durum sorulur
        if ($post->platform === 'tiktok' && $post->external_id && str_starts_with($post->external_id, 'publish:')) {
            return $this->checkTikTok($post);
        }
        if (!$force && $post->attempted_at && $post->attempted_at->gt(now()->subMinutes(self::RETRY_MINUTES))) {
            return 'waiting';
        }
        if (!$this->claim($post, $force)) {
            return 'waiting';
        }

        try {
            if (!$post->image_url || !Str::startsWith($post->image_url, 'https://')) {
                throw new \DomainException(__('Paylaşımın resmi yok (herkese açık HTTPS resim adresi gerekli).'));
            }
            if ($post->platform === 'instagram') {
                $result = $this->instagram->publishPhoto($post->image_url, (string) $post->caption);
                $this->markPublished($post, $result['id'], $result['url']);

                return 'published';
            }

            $title = $post->blog?->getTranslation('title', 'en', false) ?: Str::before(trim((string) $post->caption), "\n");
            $id = Buffer::connected()
                ? self::BUFFER_PREFIX . $this->buffer->publishPhoto($post->image_url, (string) $title, (string) $post->caption)
                : 'publish:' . $this->tiktok->publishPhoto($post->image_url, (string) $title, (string) $post->caption)['publish_id'];
            $post->forceFill(['external_id' => $id, 'error' => null])->save();

            // fotoğraf çoğunlukla birkaç saniyede işlenir; olmazsa sonraki çalıştırmada sorulur
            sleep(5);

            return $this->checkTikTok($post);
        } catch (\App\Services\TikTokNotApproved $e) {
            // deneme sayılmaz: onay gelince gider
            $post->forceFill(['attempts' => max(0, $post->attempts - 1), 'error' => __('TikTok uygulaması henüz onaylanmadı; onay gelince gönderilecek.')])->save();

            return 'waiting';
        } catch (\DomainException $e) {
            // düzeltilmeden tekrar denemek anlamsız
            $post->forceFill(['status' => 'failed', 'error' => $e->getMessage(), 'attempts' => self::MAX_TRIES])->save();

            return 'failed';
        } catch (\Throwable $e) {
            return $this->fail($post, $e->getMessage());
        }
    }

    private function checkTikTok(SocialPost $post): string
    {
        $viaBuffer = str_starts_with($post->external_id, self::BUFFER_PREFIX);
        try {
            $status = $viaBuffer
                ? $this->buffer->status(Str::after($post->external_id, self::BUFFER_PREFIX))
                : $this->tiktok->status(Str::after($post->external_id, 'publish:'));
        } catch (\Throwable $e) {
            $post->forceFill(['error' => Str::limit($e->getMessage(), 1000)])->save();

            return 'waiting';
        }

        if ($status['state'] === 'done') {
            $this->markPublished($post, $status['post_id'] ?? $post->external_id, $status['url'] ?? null);

            return 'published';
        }
        if ($status['state'] === 'failed') {
            // TikTok reddetti: yeni deneme yeniden başlatır
            $post->external_id = null;

            return $this->fail($post, __('TikTok gönderiyi yayınlamadı: :reason', ['reason' => $status['error']]));
        }
        if ($post->attempted_at && $post->attempted_at->lt(now()->subMinutes(self::TIKTOK_TIMEOUT_MINUTES))) {
            $post->external_id = null;
            if ($viaBuffer) {
                // sonucu belli değil: yeniden göndermek aynı gönderiyi iki kez paylaşabilir
                $post->attempts = self::MAX_TRIES;
            }

            return $this->fail($post, __('TikTok gönderiyi :min dakikada işleyemedi.', ['min' => self::TIKTOK_TIMEOUT_MINUTES]));
        }

        return 'waiting';
    }

    /** Kaydı bu deneme için kilitler (başka bir çalıştırma ya da "Şimdi paylaş" aynı anda göndermesin) */
    private function claim(SocialPost $post, bool $force): bool
    {
        $lockedBefore = now()->subMinutes($force ? 2 : self::RETRY_MINUTES);
        $claimed = SocialPost::query()->whereKey($post->id)->where('status', 'scheduled')
            ->where(fn ($q) => $q->whereNull('attempted_at')->orWhere('attempted_at', '<=', $lockedBefore))
            ->update(['attempted_at' => now(), 'attempts' => $post->attempts + 1]);
        if ($claimed) {
            $post->refresh();
        }

        return (bool) $claimed;
    }

    private function markPublished(SocialPost $post, ?string $id, ?string $url): void
    {
        $post->forceFill([
            'status' => 'published',
            'published_at' => now(),
            'external_id' => $id,
            'post_url' => $url ?? $post->post_url,
            'error' => null,
        ])->save();
    }

    private function fail(SocialPost $post, string $message): string
    {
        $final = $post->attempts >= self::MAX_TRIES;
        $post->forceFill([
            'status' => $final ? 'failed' : 'scheduled',
            'error' => Str::limit($message, 1000),
        ])->save();

        return $final ? 'failed' : 'waiting';
    }

    public static function label(string $platform): string
    {
        return ['instagram' => 'Instagram', 'tiktok' => 'TikTok'][$platform] ?? $platform;
    }
}
