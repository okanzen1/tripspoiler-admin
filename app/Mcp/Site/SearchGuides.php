<?php

namespace App\Mcp\Site;

use App\Models\Attraction;
use App\Models\Blog;
use App\Models\City;
use App\Models\CityGuideSection;
use App\Models\Setting;
use App\Support\HotelFirms;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Str;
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
#[Description('Search TripSpoiler travel guides: blog articles (tips, itineraries, how-to) and attraction guides (opening hours, tickets, history). Also answers "where to stay" and "hotels in" a city: the city hotel page plus our where-to-stay advice (no hotel names or prices; booking happens on partner sites). Returns title, short summary and link.')]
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

        // "Where to stay / hotels in X": şehrin otel sayfası en üstte
        $stay = $this->whereToStay($search, $city, $locale);
        $also = fn (array $items) => $stay === null ? $items : [$stay, ...array_values(array_filter($items, fn ($item) => $item['url'] !== ($stay['article']['url'] ?? null)))];

        // Uzun soruda bütün sözcükler başlıkta geçmeyebilir: boşsa sözcüklerden biriyle yeniden ara
        $found = $find(true);

        return $also($found === [] && count($this->words($search)) > 1 ? $this->rank($find(false), $search, ['title', 'city'], 10) : $found);
    }

    /**
     * Konaklama sorusu ve şehri belliyse: sitedeki otel sayfası, şehir rehberinin "Nerede kalınır" metni ve (varsa) o yazı.
     * Otel adı ve fiyat verilmez. Oteller sitede kapalıysa (HotelController::toggle) null.
     */
    private function whereToStay(string $search, string $city, string $locale): ?array
    {
        $asks = preg_match('~\b(hotels?|hostels?|accommodations?|lodgings?|airbnb|apartments?|where (to|should|can|do) (\w+ )?(stay|sleep)|(places?|areas?|neighbou?rhoods?|districts?) to stay|stay(ing)? in)\b~i', $search) === 1
            // "kaç gün kalmalı" ve "havalimanından otele" konaklama sorusu değil
            && preg_match('~\b(how (long|many)|days?|airport|transfers?)\b~i', $search) !== 1;
        if (! $asks || Setting::get('travel_hotel_active') !== '1' || HotelFirms::active()->isEmpty()) {
            return null;
        }

        // Şehir: verilen ad, yoksa soruda geçen ad (uzun ad önce: "Mexico City")
        $flat = fn (string $text) => ' '.trim(preg_replace('/[^a-z0-9]+/', ' ', Str::lower(Str::ascii($text)))).' ';
        $where = $flat($city !== '' ? $city : $search);
        $cities = City::visible()->get()->sortByDesc(fn (City $c) => strlen($c->name));
        $named = fn (string $before) => $cities->first(fn (City $c) => Str::contains($where, [$before.$flat($c->name), $before.$flat($c->slug)]));
        $found = $named(' in') ?? $named(''); // "nice hotels in Rome": Nice değil Rome
        if (! $found) {
            return null;
        }

        $section = CityGuideSection::where('city_id', $found->id)->where('active', true)->whereHas('topic', fn ($q) => $q->where('key', 'stay'))->first();
        $post = Blog::select(['id', 'city_id', 'slug', 'title', 'published_at'])->where('active', true)
            ->where(fn ($q) => $q->where('city_id', $found->id)->orWhere('title', 'like', $this->like($found->name)))
            ->whereNotNull('cover_path')->where('cover_path', '!=', '')
            ->where(fn ($q) => $q->whereNull('published_at')->orWhere('published_at', '<=', now()))->latest('published_at')->get()
            ->first(fn (Blog $post) => preg_match('~\b(where (to|should (you|i|we)) (stay|sleep)|(places|areas?|neighbou?rhoods?|districts?) to stay)\b~i', (string) $post->getTranslation('title', 'en', false)) === 1);

        return array_filter([
            'type' => 'where_to_stay',
            'title' => "Hotels in {$found->name}",
            'city' => $found->name,
            'summary' => $section?->isWritten() ? $this->plain($section->getTranslation('content', $locale), 1500) : null,
            'url' => $this->siteUrl('hotels', $found->slug, $locale),
            'article' => $post ? ['title' => $post->getTranslation('title', $locale), 'url' => $this->siteUrl('blog', $this->slug($post, $locale), $locale)] : null,
            'note' => 'TripSpoiler does not sell rooms or list prices. The hotel page links to partner booking sites, where availability is checked and the booking is made.',
        ]);
    }
}
