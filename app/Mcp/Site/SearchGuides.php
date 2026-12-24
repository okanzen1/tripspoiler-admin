<?php

namespace App\Mcp\Site;

use App\Models\Attraction;
use App\Models\Blog;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Title('Search travel guides')]
#[IsReadOnly]
#[IsDestructive(false)]
#[IsIdempotent]
#[IsOpenWorld(false)]
#[Description('Search TripSpoiler travel guides: blog articles (tips, itineraries, how-to) and attraction guides (opening hours, tickets, history). Returns title, short summary and link.')]
class SearchGuides extends SiteTool
{
    public function schema(JsonSchema $schema): array
    {
        return [
            'query' => $schema->string()->required()->description('Keywords, e.g. "Hagia Sophia dress code", "airport transfer", "3 days"'),
            'city' => $schema->string()->description('Optional city name to narrow results, e.g. "Prague"'),
            'language' => $schema->string()->description('Language code for texts and links (default en)'),
        ];
    }

    protected function run(Request $request): array
    {
        $locale = $this->locale($request->get('language'));
        $search = (string) $request->get('query');
        $city = trim((string) $request->get('city'));
        $inCity = fn ($q) => $q->when($city !== '', fn ($q) => $q->whereHas('city', fn ($c) => $c->where('name', 'like', $this->like($city))->orWhere('slug', 'like', $this->like($city))));

        // Yazıların bir kısmı şehre bağlı değil: başlığında şehir adı geçen yazı da o şehrin sayılır
        $postInCity = fn ($q) => $q->when($city !== '', fn ($q) => $q->where(fn ($q) => $q
            ->whereHas('city', fn ($c) => $c->where('name', 'like', $this->like($city))->orWhere('slug', 'like', $this->like($city)))
            ->orWhere(fn ($q) => $this->matchWords($q, [['title', 'en']], $city))));
        $find = function (bool $all) use ($search, $locale, $inCity, $postInCity) {
            $places = Attraction::visible()->select(['id', 'city_id', 'slug', 'name', 'summary'])->with('city')
                ->where(fn ($q) => $this->matchWords($q, [['name', 'en'], ['name', $locale]], $search, $all))->tap($inCity)
                ->limit($all ? 10 : 300)->get()
                ->map(fn (Attraction $place) => [
                    'type' => 'attraction',
                    'title' => $place->getTranslation('name', $locale),
                    'city' => $place->city->name,
                    'summary' => $this->plain($place->getTranslation('summary', $locale), 220),
                    'url' => $this->siteUrl('attraction', $place->slug, $locale),
                ]);

            $posts = Blog::select(['id', 'city_id', 'slug', 'title', 'excerpt', 'published_at'])->where('active', true)->whereNotNull('cover_path')->where('cover_path', '!=', '')
                ->where(fn ($q) => $q->whereNull('published_at')->orWhere('published_at', '<=', now()))
                ->where(fn ($q) => $this->matchWords($q, [['title', 'en'], ['title', $locale], ['tags', 'en']], $search, $all))->tap($postInCity)
                ->latest('published_at')->limit($all ? 10 : 300)->get()
                ->map(fn (Blog $post) => [
                    'type' => 'article',
                    'title' => $post->getTranslation('title', $locale),
                    'summary' => $this->plain($post->getTranslation('excerpt', $locale), 220),
                    'url' => $this->siteUrl('blog', $this->slug($post, $locale), $locale),
                ]);

            return $places->concat($posts)->values()->all();
        };

        // Uzun soruda bütün sözcükler başlıkta geçmeyebilir: boşsa sözcüklerden biriyle yeniden ara
        $found = $find(true);

        return $found === [] && count($this->words($search)) > 1 ? $this->rank($find(false), $search, ['title', 'city'], 10) : $found;
    }
}
