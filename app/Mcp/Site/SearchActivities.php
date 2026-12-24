<?php

namespace App\Mcp\Site;

use App\Models\Activity;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Title('Search tours and tickets')]
#[IsReadOnly]
#[IsDestructive(false)]
#[IsIdempotent]
#[IsOpenWorld(false)]
#[Description('Search TripSpoiler tours, skip-the-line tickets, city passes and audio guides by keyword and/or city. Returns name, city, duration, a short summary and the TripSpoiler page link.')]
class SearchActivities extends SiteTool
{
    public function schema(JsonSchema $schema): array
    {
        return [
            'query' => $schema->string()->description('Keywords, e.g. "Colosseum", "Bosphorus cruise", "museum pass"'),
            'city' => $schema->string()->description('City name, e.g. "Rome"'),
            'language' => $schema->string()->description('Language code for texts and links (default en)'),
        ];
    }

    protected function run(Request $request): array
    {
        $locale = $this->locale($request->get('language'));
        $query = trim((string) $request->get('query'));
        $city = trim((string) $request->get('city'));

        $find = fn (bool $all) => Activity::visible()->with('city')
            ->when($query !== '', fn ($q) => $this->matchWords($q, [['name', 'en'], ['name', $locale], ['slug', null]], $query, $all))
            ->when($city !== '', fn ($q) => $q->whereHas('city', fn ($c) => $c->where('name', 'like', $this->like($city))->orWhere('slug', 'like', $this->like($city))))
            ->orderByDesc('is_popular')->orderBy('sort_order')->limit($all ? 20 : 100)->get();
        // Uzun soruda bütün sözcükler başlıkta geçmeyebilir: boşsa sözcüklerden biriyle yeniden ara
        $found = $find(true);
        $fallback = $found->isEmpty() && count($this->words($query)) > 1;
        if ($fallback) {
            $found = $find(false);
        }

        $items = $found
            ->map(fn (Activity $a) => [
                'slug' => $a->slug,
                'name' => $a->getTranslation('name', $locale),
                'city' => $a->city->name,
                'duration' => $a->duration,
                'summary' => $this->plain($a->getTranslation('meta_description', $locale), 220) ?? $this->plain($a->getTranslation('description', $locale), 220),
                'url' => $this->siteUrl('activity', $this->slug($a, $locale), $locale),
            ])->all();

        return $fallback ? $this->rank($items, $query, ['name', 'city'], 20) : $items;
    }
}
