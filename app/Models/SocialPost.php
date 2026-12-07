<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Sosyal medyada paylaşılan yazı (Instagram / TikTok, Metricool üzerinden). ChatGPT bağlantısı log_social_post ile kaydeder.
 */
class SocialPost extends Model
{
    public const PLATFORMS = ['instagram', 'tiktok'];

    public const STATUSES = ['scheduled', 'published', 'failed', 'cancelled'];

    protected $fillable = ['blog_id', 'user_id', 'platform', 'status', 'shared_at', 'image_url', 'metricool_post_id', 'caption', 'error'];

    protected function casts(): array
    {
        return ['shared_at' => 'datetime'];
    }

    public function blog(): BelongsTo
    {
        return $this->belongsTo(Blog::class);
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
            'image_url' => $this->image_url,
            'metricool_post_id' => $this->metricool_post_id,
            'caption' => $this->caption,
            'error' => $this->error,
            'logged_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
