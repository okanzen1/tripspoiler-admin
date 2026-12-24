<?php

namespace App\Mcp\Tools;

use App\Mcp\Support\Panel;
use App\Models\Blog;
use App\Services\ImageUploader;
use App\Support\HtmlSanitizer;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Server\Attributes\Description;

#[Description(<<<'TXT'
Create a blog post, or update one when "blog" is given (only sent fields change). English only; content_html uses <h2>/<h3>, <p>, <ul><li>, <strong>, <a href>.
cover_image_url is downloaded as the cover. related_activities are shown under the post ("related tours", where clicks come from).
faqs are added to the post (shown as its FAQ section). published_at sets the post date (YYYY-MM-DD), also for drafts.
New posts are drafts (active=false) unless the user asks to publish. Always tell the user the edit_url.
TXT)]
class SaveBlogPost extends PanelTool
{
    public function schema(JsonSchema $schema): array
    {
        return [
            'blog' => $schema->string()->description('To UPDATE: blog id or slug. Empty = CREATE'),
            'title' => $schema->string()->description('Required when creating'),
            'excerpt' => $schema->string()->description('1–2 sentence summary shown in the blog list'),
            'content_html' => $schema->string(),
            'kind' => $schema->string()->enum(['guide', 'news'])->description('guide = city / museum / activity / travel guide (default when creating); news = current travel news (visas, transport, events, tourism) shown under Travel News, not in city lists'),
            'cities' => $schema->array()->items($schema->string())->description('Cities (names or ids) the post is published in. Empty array = not tied to a city.'),
            'tags' => $schema->array()->items($schema->string()),
            'cover_image_url' => $schema->string(),
            'related_activities' => $schema->array()->items($schema->string())->description('Activity ids, slugs or names (REPLACES the list)'),
            'add_related_activities' => $schema->array()->items($schema->string())->description('Activity ids/slugs to ADD to the existing related list without removing any'),
            'meta_title' => $schema->string(),
            'meta_description' => $schema->string(),
            'active' => $schema->boolean(),
            'published_at' => $schema->string()->description('Post date, e.g. "2026-12-10" (kept for drafts; shown when published)'),
            'faqs' => $schema->array()->items($schema->object([
                'question' => $schema->string()->required(),
                'answer' => $schema->string()->required(),
            ]))->description('Questions and answers to add to the post (English, plain text)'),
        ];
    }

    protected function run(Request $request): array
    {
        $blog = filled($request->get('blog')) ? Panel::blog($request->get('blog')) : new Blog(['active' => false]);
        $creating = !$blog->exists;
        // Bazı istemciler yeni alanları (faqs, add_related_activities) JSON metni olarak gönderir: diziye çevir
        foreach (['faqs', 'add_related_activities', 'related_activities', 'cities', 'tags'] as $key) {
            $value = $request->get($key);
            if (is_string($value) && str_starts_with(ltrim($value), '[')) {
                $request->merge([$key => json_decode($value, true) ?? $value]);
            }
        }
        $data = $request->validate([
            'title' => [$creating ? 'required' : 'sometimes', 'string', 'max:255'],
            'excerpt' => ['nullable', 'string', 'max:500'],
            'content_html' => ['nullable', 'string', 'max:200000'],
            'kind' => ['sometimes', 'in:guide,news'],
            'cities' => ['nullable', 'array', 'max:50'],
            'tags' => ['nullable', 'array', 'max:20'],
            'tags.*' => ['string', 'max:50'],
            'cover_image_url' => ['nullable', 'url'],
            'related_activities' => ['nullable', 'array', 'max:12'],
            'add_related_activities' => ['nullable', 'array', 'max:12'],
            'meta_title' => ['nullable', 'string', 'max:255'],
            'meta_description' => ['nullable', 'string', 'max:500'],
            'active' => ['sometimes', 'boolean'],
            'published_at' => ['nullable', 'date'],
            'faqs' => ['nullable', 'array', 'max:30'],
            'faqs.*.question' => ['required', 'string', 'max:500'],
            'faqs.*.answer' => ['required', 'string', 'max:5000'],
        ]);

        if (isset($data['title'])) {
            $blog->setTranslation('title', 'en', trim($data['title']));
        }
        if (isset($data['kind'])) {
            $blog->kind = $data['kind'];
        }
        foreach (['excerpt' => 'excerpt', 'content_html' => 'content', 'meta_title' => 'meta_title', 'meta_description' => 'meta_description', 'tags' => 'tags'] as $input => $field) {
            if (array_key_exists($input, $data)) {
                $value = $field === 'content' ? HtmlSanitizer::clean($data[$input]) : $data[$input];
                filled($value) ? $blog->setTranslation($field, 'en', $value) : $blog->forgetTranslation($field, 'en');
            }
        }
        $cityIds = null;
        if (array_key_exists('cities', $data)) {
            // boş = genel yazı (her şehirde); ilk şehir ana şehir olur
            $cityIds = collect($data['cities'] ?? [])->filter(fn ($c) => filled($c))->map(fn ($c) => Panel::city($c)->id)->unique()->values()->all();
            $blog->city_id = $cityIds[0] ?? null;
        }
        if (array_key_exists('active', $data)) {
            $blog->active = $data['active'];
            $blog->published_at ??= $data['active'] ? now() : null;
        }
        if (filled($data['published_at'] ?? null)) {
            $blog->published_at = \Illuminate\Support\Carbon::parse($data['published_at'])->setTime(9, 0);
        }
        if ($creating) {
            $blog->slug = Panel::slug(Blog::class, $data['title']);
        }

        $coverFailed = false;
        if (filled($data['cover_image_url'] ?? null)) {
            $cover = Panel::downloadImages([$data['cover_image_url']], fn ($binary) => app(ImageUploader::class)->named(ImageUploader::nameFor($blog))->cover($binary, replace: $blog->cover_path));
            $blog->cover_path = $cover['saved'][0] ?? $blog->cover_path;
            $coverFailed = $cover['failed'] !== [];
        }
        $blog->save();

        if ($cityIds !== null) {
            $blog->cities()->sync($cityIds);
        }

        if (array_key_exists('related_activities', $data)) {
            $ids = collect($data['related_activities'] ?? [])->map(fn ($a) => Panel::activity($a)->id)->unique()->values();
            $blog->activities()->sync($ids->mapWithKeys(fn ($id, $i) => [$id => ['sort_order' => $i]])->all());
        }

        if (filled($data['add_related_activities'] ?? null)) {
            $next = (int) $blog->activities()->max('activity_blog.sort_order');
            $existing = $blog->activities()->pluck('activities.id')->all();
            $add = collect($data['add_related_activities'])->map(fn ($a) => Panel::activity($a)->id)->unique()->reject(fn ($id) => in_array($id, $existing, true))->values();
            $blog->activities()->attach($add->mapWithKeys(fn ($id) => [$id => ['sort_order' => ++$next]])->all());
        }

        $faqOrder = (int) $blog->faqs()->max('sort_order');
        foreach ($data['faqs'] ?? [] as $faq) {
            $blog->faqs()->create(['question' => ['en' => trim($faq['question'])], 'answer' => ['en' => trim($faq['answer'])], 'sort_order' => ++$faqOrder, 'active' => true]);
        }

        return [
            'result' => $creating ? 'created' : 'updated', 'id' => $blog->id, 'slug' => $blog->slug, 'active' => $blog->active,
            'faqs_added' => count($data['faqs'] ?? []), 'published_at' => $blog->published_at?->toDateString(),
            'cover' => (bool) $blog->cover_path, 'cover_failed' => $coverFailed, 'edit_url' => route('blogs.edit', $blog),
        ];
    }
}
