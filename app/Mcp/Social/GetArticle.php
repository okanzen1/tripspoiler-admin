<?php

namespace App\Mcp\Social;

use App\Models\SocialPost;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('get_article')]
#[IsReadOnly]
#[Description('Get one published article with all details: title, description, SEO texts, tags, destinations, full text (plain and HTML), FAQs, related tours, all images (cover + images in the text) and its social share history.')]
class GetArticle extends SocialTool
{
    public function schema(JsonSchema $schema): array
    {
        return ['article' => $schema->string()->description('Article id or slug')->required()];
    }

    protected function run(Request $request): array
    {
        $blog = $this->article($request->get('article'));
        $blog->load(['city.country', 'cities.country', 'faqs']);

        return Articles::full($blog, SocialPost::where('blog_id', $blog->id)->latest('id')->get());
    }
}
