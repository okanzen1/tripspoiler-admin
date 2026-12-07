<?php

namespace App\Mcp\Social;

use App\Models\SocialPost;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Carbon;
use Laravel\Mcp\Request;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;

#[Name('log_social_post')]
#[Description('Record that an article was scheduled/published on social media through Metricool: article, platform (instagram or tiktok), share date, image URL, Metricool post id and status. Calling it again with the same platform + metricool_post_id updates that record (e.g. scheduled → published or failed).')]
class LogSocialPost extends SocialTool
{
    public function schema(JsonSchema $schema): array
    {
        return [
            'article' => $schema->string()->description('Article id or slug')->required(),
            'platform' => $schema->string()->enum(SocialPost::PLATFORMS)->required(),
            'status' => $schema->string()->enum(SocialPost::STATUSES)->description('scheduled, published, failed or cancelled')->required(),
            'shared_at' => $schema->string()->description('Publish (or planned publish) date-time, ISO 8601 with timezone, e.g. 2026-12-08T18:00:00+03:00. Default: now.'),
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
            'image_url' => ['nullable', 'url:https', 'max:1000'],
            'metricool_post_id' => ['nullable', 'string', 'max:100'],
            'caption' => ['nullable', 'string', 'max:5000'],
            'error' => ['nullable', 'string', 'max:2000'],
        ]);
        $blog = $this->article($data['article']);

        $values = [
            'blog_id' => $blog->id,
            'user_id' => $request->user()?->id,
            'status' => $data['status'],
            'shared_at' => isset($data['shared_at']) ? Carbon::parse($data['shared_at']) : ($data['status'] === 'published' || $data['status'] === 'scheduled' ? now() : null),
        ];
        foreach (['image_url', 'caption', 'error'] as $field) {
            if (array_key_exists($field, $data) && $data[$field] !== null) {
                $values[$field] = $data[$field];
            }
        }

        $post = !empty($data['metricool_post_id'])
            ? SocialPost::updateOrCreate(['platform' => $data['platform'], 'metricool_post_id' => $data['metricool_post_id']], $values)
            : SocialPost::create($values + ['platform' => $data['platform']]);

        return ['result' => $post->wasRecentlyCreated ? 'created' : 'updated'] + $post->load('blog')->toSummary();
    }
}
