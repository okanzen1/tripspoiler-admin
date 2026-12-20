<?php

namespace App\Mcp\Social;

use App\Models\SocialPost;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('get_shared_articles')]
#[IsReadOnly]
#[Description('List social media posts (newest first): post_id, article, platform, status (scheduled / published / failed / cancelled, set by TripSpoiler when it publishes), planned and actual date, post link, error, image URL. Use it to avoid posting the same article again too soon and to see results.')]
class GetSharedArticles extends SocialTool
{
    public function schema(JsonSchema $schema): array
    {
        return [
            'platform' => $schema->string()->enum(SocialPost::PLATFORMS),
            'status' => $schema->string()->enum(SocialPost::STATUSES),
            'article' => $schema->string()->description('Only this article (id or slug)'),
            'days' => $schema->integer()->description('Only the last N days (by share date)'),
            'limit' => $schema->integer()->description('Default 50, max 200'),
            'needs_status_check' => $schema->boolean()->description('Only scheduled posts whose planned time has passed but are not published yet (platform not connected or retrying after an error)'),
        ];
    }

    protected function run(Request $request): array
    {
        $data = $request->validate([
            'platform' => ['nullable', 'in:' . implode(',', SocialPost::PLATFORMS)],
            'status' => ['nullable', 'in:' . implode(',', SocialPost::STATUSES)],
            'article' => ['nullable', 'string', 'max:255'],
            'days' => ['nullable', 'integer', 'min:1', 'max:3650'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:200'],
            'needs_status_check' => ['nullable', 'boolean'],
        ]);
        $blogId = !empty($data['article']) ? $this->article($data['article'])->id : null;

        $posts = SocialPost::with('blog')
            ->when($data['platform'] ?? null, fn ($q, $p) => $q->where('platform', $p))
            ->when($data['status'] ?? null, fn ($q, $s) => $q->where('status', $s))
            ->when($blogId, fn ($q, $id) => $q->where('blog_id', $id))
            ->when($data['needs_status_check'] ?? false, fn ($q) => $q->overdue())
            ->when($data['days'] ?? null, fn ($q, $d) => $q->where(fn ($q) => $q->where('shared_at', '>=', now()->subDays($d))
                ->orWhere(fn ($q) => $q->whereNull('shared_at')->where('created_at', '>=', now()->subDays($d)))))
            ->orderByRaw('COALESCE(shared_at, created_at) DESC')->orderByDesc('id')
            ->limit($data['limit'] ?? 50)->get();

        return ['count' => $posts->count(), 'posts' => $posts->map->toSummary()->values()->all()];
    }
}
