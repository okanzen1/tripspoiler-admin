<?php

namespace App\Mcp\Social;

use App\Models\SocialPost;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Carbon;
use Laravel\Mcp\Request;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;

#[Name('log_social_post')]
#[Description('Record that an article was scheduled/published on social media through Metricool: article, platform (instagram or tiktok), planned date, image URL, Metricool post id and status. Calling it again with the same platform + metricool_post_id updates that record (e.g. scheduled → published or failed); fields you leave out keep their value. Only mark a post published after Metricool confirms it (then give published_at and post_url if known): a passed planned time does not mean it was published.')]
class LogSocialPost extends SocialTool
{
    public function schema(JsonSchema $schema): array
    {
        return [
            'article' => $schema->string()->description('Article id or slug')->required(),
            'platform' => $schema->string()->enum(SocialPost::PLATFORMS)->required(),
            'status' => $schema->string()->enum(SocialPost::STATUSES)->description('scheduled, published, failed or cancelled')->required(),
            'shared_at' => $schema->string()->description('Planned publish date-time, ISO 8601 with timezone, e.g. 2026-12-08T18:00:00+03:00. Default for a new record: now. Left out on an update: unchanged.'),
            'published_at' => $schema->string()->description('Actual publish date-time confirmed by Metricool (ISO 8601). Only when status is published.'),
            'post_url' => $schema->string()->description('Public link of the live post on Instagram / TikTok, if Metricool gives it'),
            'image_url' => $schema->string()->description('The image URL sent to Metricool'),
            'metricool_post_id' => $schema->string()->description('Post id returned by Metricool'),
            'caption' => $schema->string()->description('The caption text that was posted'),
            'error' => $schema->string()->description('Error message when status is failed'),
        ];
    }

    protected function run(Request $request): array
    {
        $data = $request->validate([
            'article' => ['required', 'string', 'max:255'],
            'platform' => ['required', 'in:' . implode(',', SocialPost::PLATFORMS)],
            'status' => ['required', 'in:' . implode(',', SocialPost::STATUSES)],
            'shared_at' => ['nullable', 'date'],
            'published_at' => ['nullable', 'date'],
            'post_url' => ['nullable', 'url:https', 'max:1000'],
            'image_url' => ['nullable', 'url:https', 'max:1000'],
            'metricool_post_id' => ['nullable', 'string', 'max:100'],
            'caption' => ['nullable', 'string', 'max:5000'],
            'error' => ['nullable', 'string', 'max:2000'],
        ]);
        $blog = $this->article($data['article']);

        $post = !empty($data['metricool_post_id'])
            ? SocialPost::firstOrNew(['platform' => $data['platform'], 'metricool_post_id' => $data['metricool_post_id']])
            : new SocialPost(['platform' => $data['platform']]);

        $post->fill(['blog_id' => $blog->id, 'status' => $data['status']]);
        $post->user_id ??= $request->user()?->id;
        // planlanan zaman: verilirse yazılır; güncellemede verilmezse eskisi kalır (yayınlandı bildirimi planı silmez)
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
        $created = !$post->exists;
        $post->save();

        return ['result' => $created ? 'created' : 'updated'] + $post->load('blog')->toSummary();
    }
}
