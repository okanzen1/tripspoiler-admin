<?php

namespace App\Mcp\Social;

use App\Models\SocialPost;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Carbon;
use Laravel\Mcp\Request;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use RuntimeException;

/**
 * Paylaşım planlar ya da planı değiştirir. Planlanan saat gelince panel kendisi Instagram / TikTok'a gönderir
 * (App\Services\Social\SocialPublisher); "published" / "failed" durumunu panel yazar, ChatGPT yazamaz
 * (eski Metricool kayıtları hariç: metricool_post_id ile).
 */
#[Name('log_social_post')]
#[Description('Schedule an article post on Instagram or TikTok. TripSpoiler publishes it itself at shared_at through its own Instagram / TikTok connection (no Metricool) and records the result (published with the post link, or failed with the reason). New posts: status "scheduled" with shared_at, image_url (a prepare_social_image URL) and caption. Log each platform separately. To change a planned post (new time, caption or image) or cancel it, call again with its post_id (status "scheduled" or "cancelled"). Published posts cannot be changed. Never set published or failed yourself.')]
class LogSocialPost extends SocialTool
{
    public function schema(JsonSchema $schema): array
    {
        return [
            'article' => $schema->string()->description('Article id or slug')->required(),
            'platform' => $schema->string()->enum(SocialPost::PLATFORMS)->required(),
            'status' => $schema->string()->enum(['scheduled', 'cancelled'])->description('scheduled (publish at shared_at) or cancelled')->required(),
            'post_id' => $schema->integer()->description('Change this existing planned post (from get_shared_articles) instead of creating a new one'),
            'shared_at' => $schema->string()->description('Publish date-time, ISO 8601 with timezone, e.g. 2026-12-08T18:00:00+03:00. Default for a new post: now (published within a minute). Left out on a change: unchanged.'),
            'image_url' => $schema->string()->description('Public https JPG URL from prepare_social_image or upload_social_image (required for a new post)'),
            'caption' => $schema->string()->description('Caption with hashtags and the article link (required for a new post; Instagram max 2200 characters)'),
            'metricool_post_id' => $schema->string()->description('Only for old posts that were made in Metricool'),
            'published_at' => $schema->string()->description('Only for old Metricool posts'),
            'post_url' => $schema->string()->description('Only for old Metricool posts'),
            'error' => $schema->string()->description('Only for old Metricool posts'),
        ];
    }

    protected function run(Request $request): array
    {
        $data = $request->validate([
            'article' => ['required', 'string', 'max:255'],
            'platform' => ['required', 'in:' . implode(',', SocialPost::PLATFORMS)],
            'status' => ['required', 'in:' . implode(',', SocialPost::STATUSES)],
            'post_id' => ['nullable', 'integer'],
            'shared_at' => ['nullable', 'date'],
            'published_at' => ['nullable', 'date'],
            'post_url' => ['nullable', 'url:https', 'max:1000'],
            'image_url' => ['nullable', 'url:https', 'max:1000'],
            'metricool_post_id' => ['nullable', 'string', 'max:100'],
            'caption' => ['nullable', 'string', 'max:2200'],
            'error' => ['nullable', 'string', 'max:2000'],
        ]);
        $blog = $this->article($data['article']);

        // eski Metricool kayıtları: önceki gibi kimlikle güncellenir
        if (!empty($data['metricool_post_id'])) {
            return $this->legacy($data, $blog->id, $request);
        }
        if (!in_array($data['status'], ['scheduled', 'cancelled'], true)) {
            throw new RuntimeException('Only "scheduled" or "cancelled". TripSpoiler publishes the post itself at shared_at and records published / failed.');
        }

        if (!empty($data['post_id'])) {
            $post = SocialPost::find($data['post_id']) ?? throw new RuntimeException('Post not found. Use get_shared_articles for post ids.');
            if ($post->platform !== $data['platform'] || $post->blog_id !== $blog->id) {
                throw new RuntimeException('This post belongs to another article or platform.');
            }
            if ($post->status === 'published') {
                throw new RuntimeException('This post is already published and cannot be changed.');
            }
            if ($post->status === 'scheduled' && $post->external_id && str_starts_with($post->external_id, 'publish:')) {
                throw new RuntimeException('TikTok is processing this post right now; it cannot be changed.');
            }
        } else {
            if ($data['status'] !== 'scheduled') {
                throw new RuntimeException('Give post_id to cancel a planned post.');
            }
            if (empty($data['image_url']) || empty($data['caption'])) {
                throw new RuntimeException('A new post needs image_url (from prepare_social_image) and caption.');
            }
            $post = new SocialPost(['platform' => $data['platform'], 'blog_id' => $blog->id, 'user_id' => $request->user()?->id]);
        }

        $post->status = $data['status'];
        if (!empty($data['shared_at'])) {
            $post->shared_at = Carbon::parse($data['shared_at'])->setTimezone(config('app.timezone'));
        } elseif (!$post->exists) {
            $post->shared_at = now();
        }
        foreach (['image_url', 'caption'] as $field) {
            if (!empty($data[$field])) {
                $post->{$field} = $data[$field];
            }
        }
        // yeniden planlanan (ya da düzeltilen) gönderi baştan denenir
        if ($post->exists && $post->status === 'scheduled' && $post->isDirty(['shared_at', 'image_url', 'caption', 'status'])) {
            $post->forceFill(['attempts' => 0, 'attempted_at' => null, 'error' => null, 'external_id' => null]);
        }
        $created = !$post->exists;
        $post->save();

        return ['result' => $created ? 'created' : 'updated'] + $post->load('blog')->toSummary()
            + ['note' => $post->status === 'scheduled' ? 'TripSpoiler will publish it at shared_at (checked every minute). Check get_shared_articles later for the result.' : 'Cancelled; it will not be published.'];
    }

    /** Metricool döneminden kalan kayıtlar (metricool_post_id ile) */
    private function legacy(array $data, int $blogId, Request $request): array
    {
        $post = SocialPost::firstOrNew(['platform' => $data['platform'], 'metricool_post_id' => $data['metricool_post_id']]);
        $post->fill(['blog_id' => $blogId, 'status' => $data['status']]);
        $post->user_id ??= $request->user()?->id;
        if (!empty($data['shared_at'])) {
            $post->shared_at = Carbon::parse($data['shared_at'])->setTimezone(config('app.timezone'));
        } elseif (!$post->exists && in_array($data['status'], ['published', 'scheduled'], true)) {
            $post->shared_at = now();
        }
        if (!empty($data['published_at'])) {
            $post->published_at = Carbon::parse($data['published_at'])->setTimezone(config('app.timezone'));
        }
        foreach (['image_url', 'post_url', 'caption', 'error'] as $field) {
            if (array_key_exists($field, $data) && $data[$field] !== null) {
                $post->{$field} = $data[$field];
            }
        }
        // Metricool kayıtlarını panel göndermez (Metricool zaten gönderdi / gönderecek)
        $post->attempts = \App\Services\Social\SocialPublisher::MAX_TRIES;
        $created = !$post->exists;
        $post->save();

        return ['result' => $created ? 'created' : 'updated'] + $post->load('blog')->toSummary();
    }
}
