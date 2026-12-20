<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Sosyal medyada paylaşılan yazı (Instagram / TikTok). ChatGPT bağlantısı log_social_post ile planlar; planlanan saat gelince
 * panel kendisi paylaşır (App\Services\Social\SocialPublisher). Yönetim › Social Media listeler. Eski kayıtlar Metricool'dandır.
 *  - shared_at: planlanan (ya da kaydedilen) yayın zamanı
 *  - published_at: gerçekleşen yayın zamanı (yalnızca yayın bildirilince dolar)
 * Planlanan saat geçti diye gönderi yayınlandı sayılmaz: durum "scheduled" kalır ve "doğrulanmadı" olarak işaretlenir.
 */
class SocialPost extends Model
{
    public const PLATFORMS = ['instagram', 'tiktok'];

    public const STATUSES = ['scheduled', 'published', 'failed', 'cancelled'];

    protected $fillable = ['blog_id', 'user_id', 'platform', 'status', 'shared_at', 'published_at', 'image_url', 'metricool_post_id', 'external_id', 'post_url', 'caption', 'error', 'attempts', 'attempted_at'];

    protected function casts(): array
    {
        return ['shared_at' => 'datetime', 'published_at' => 'datetime', 'attempted_at' => 'datetime', 'attempts' => 'integer'];
    }

    public function blog(): BelongsTo
    {
        return $this->belongsTo(Blog::class);
    }

    /** Planlanmış ama planlanan saati geçmiş, durumu henüz güncellenmemiş gönderiler */
    public function scopeOverdue(Builder $query): void
    {
        $query->where('status', 'scheduled')->whereNotNull('shared_at')->where('shared_at', '<', now());
    }

    /** Planlanan saat geçti ama yayınlandığı (ya da başarısız olduğu) bildirilmedi */
    public function needsStatusCheck(): bool
    {
        return $this->status === 'scheduled' && $this->shared_at !== null && $this->shared_at->isPast();
    }

    /** Gerçekleşen yayın zamanı: bildirildiyse o; eski kayıtlarda (alan yokken) yayınlandı olarak kaydedilen zaman */
    public function publishedTime(): ?Carbon
    {
        return $this->published_at ?? ($this->status === 'published' ? $this->shared_at : null);
    }

    /** Açıklamadaki hashtag'ler (#rome, #travel…) */
    public function hashtags(): array
    {
        preg_match_all('/(?<![\w#])#([\p{L}\p{N}_]+)/u', (string) $this->caption, $m);

        return array_values(array_unique($m[1]));
    }

    /** Açıklamanın hashtag'siz metni (hashtag'ler ayrı gösterilir) */
    public function captionText(): string
    {
        $text = preg_replace('/(?<![\w#])#[\p{L}\p{N}_]+/u', '', str_replace("\r", '', (string) $this->caption));
        $lines = array_map(fn ($line) => trim(preg_replace('/[ \t]{2,}/', ' ', $line)), explode("\n", $text));

        return trim(preg_replace("/\n{3,}/", "\n\n", implode("\n", $lines)));
    }

    /** @return array<string, mixed> */
    public function toSummary(): array
    {
        return [
            'post_id' => $this->id,
            'article_id' => $this->blog_id,
            'article_title' => $this->blog?->getTranslation('title', 'en', false),
            'article_url' => $this->blog?->siteUrl(),
            'platform' => $this->platform,
            'status' => $this->status,
            'shared_at' => $this->shared_at?->toIso8601String(),
            'published_at' => $this->published_at?->toIso8601String(),
            'needs_status_check' => $this->needsStatusCheck(),
            'image_url' => $this->image_url,
            'metricool_post_id' => $this->metricool_post_id,
            'platform_post_id' => $this->external_id,
            'attempts' => $this->attempts,
            'post_url' => $this->post_url,
            'caption' => $this->caption,
            'error' => $this->error,
            'logged_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
