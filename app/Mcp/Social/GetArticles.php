<?php

namespace App\Mcp\Social;

use App\Models\SocialPost;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('get_articles')]
#[IsReadOnly]
#[Description('List published TripSpoiler articles (newest first) with title, category, tags, destinations (city + country), short description, cover image and public URL, plus whether each was already shared on social media. Use not_shared_since_days to find articles that are free to post.')]
class GetArticles extends SocialTool
{
    public function schema(JsonSchema $schema): array
    {
        return [
            'search' => $schema->string()->description('Words in the English title'),
            'destination' => $schema->string()->description('City name, e.g. "Rome"'),
            'category' => $schema->string()->enum(['guide', 'news'])->description('guide = Destination Guide, news = Travel News'),
            'not_shared_since_days' => $schema->integer()->description('Only articles not shared (scheduled/published) in the last N days. 0 = never shared at all.'),
            'limit' => $schema->integer()->description('Default 20, max 100'),
            'offset' => $schema->integer()->description('For paging'),
        ];
    }

    protected function run(Request $request): array
    {
        $data = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'destination' => ['nullable', 'string', 'max:100'],
            'category' => ['nullable', 'in:guide,news'],
            'not_shared_since_days' => ['nullable', 'integer', 'min:0', 'max:3650'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:100'],
            'offset' => ['nullable', 'integer', 'min:0'],
        ]);

        $query = Articles::published()
            ->with(['city.country', 'cities.country'])
            ->when($data['search'] ?? null, fn ($q, $s) => $q->where('title->en', 'like', '%' . $s . '%'))
            ->when($data['category'] ?? null, fn ($q, $k) => $q->where('kind', $k))
            ->when($data['destination'] ?? null, fn ($q, $city) => $q->where(fn ($q) => $q
                ->whereHas('cities', fn ($c) => $c->where('name', 'like', $city))
                ->orWhereHas('city', fn ($c) => $c->where('name', 'like', $city))));

        if (array_key_exists('not_shared_since_days', $data) && $data['not_shared_since_days'] !== null) {
            $days = (int) $data['not_shared_since_days'];
            $query->whereDoesntHave('socialPosts', fn ($p) => $p->whereIn('status', ['scheduled', 'published'])
                ->when($days > 0, fn ($p) => $p->where(fn ($p) => $p->where('shared_at', '>=', now()->subDays($days))
                    ->orWhere(fn ($p) => $p->whereNull('shared_at')->where('created_at', '>=', now()->subDays($days))))));
        }

        $total = (clone $query)->count();
        $blogs = $query->orderByDesc('published_at')->orderByDesc('id')
            ->skip($data['offset'] ?? 0)->take($data['limit'] ?? 20)->get();
        $posts = SocialPost::whereIn('blog_id', $blogs->pluck('id'))->get()->groupBy('blog_id');

        return [
            'total' => $total,
            'articles' => $blogs->map(fn ($b) => Articles::summary($b, $posts->get($b->id, collect())))->values()->all(),
        ];
    }
}
