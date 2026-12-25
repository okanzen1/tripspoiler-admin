<?php

namespace App\Support;

use App\Models\City;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;

/**
 * Şehrin otelleri: ortağın (Stay22) canlı listesi; sitedekiyle aynı soru (tripspoiler: App\Support\Stays). Şartları gereği
 * HİÇBİR ŞEY saklanmaz (veritabanı, önbellek, kayıt, resim kopyası); her açılışta sorulur. Fiyat istenmez.
 */
class Stays
{
    private const API = 'https://api.stay22.com/v3/accommodations';

    private const SUPPLIERS = ['booking' => 'Booking.com', 'expedia' => 'Expedia', 'hotelscom' => 'Hotels.com', 'vrbo' => 'Vrbo', 'agoda' => 'Agoda', 'kayak' => 'KAYAK'];

    /** Açık ve anahtarı okunabilen Stay22 firması var mı */
    public static function ready(): bool
    {
        return self::key() !== null;
    }

    /**
     * @param  list<string>  $ids  seçimi olan oteller (öne alınan, gizlenen): olağan listede olmasalar da tek ek istekle sorulur
     * @return list<array{id: ?string, type: string, name: string, url: string, image: string, supplier: string, rating: ?float, reviews: ?int}>|null null: cevap gelmedi
     */
    public static function forCity(City $city, array $ids = []): ?array
    {
        $key = self::key();
        if (!$key) {
            return null;
        }
        $query = [
            'address' => implode(', ', array_filter([$city->name, $city->country?->name])),
            'campaign' => str_replace('-', '_', $city->slug) . '_en',
            'minguestrating' => 8,
        ];
        $requests = [
            'hotel' => $query + ['type' => 'hotel', 'pageSize' => 24, 'minratingcount' => 100],
            'home' => $query + ['type' => 'rental', 'pageSize' => 12, 'minratingcount' => 20],
        ];
        if ($ids) {
            $requests['chosen'] = ['hotelids' => implode(',', array_slice($ids, 0, 100)), 'pageSize' => 100, 'campaign' => $query['campaign']];
        }
        $responses = rescue(fn () => Http::pool(fn (Pool $pool) => array_map(
            fn ($name) => $pool->as($name)->withHeaders(['X-API-KEY' => $key])->acceptJson()->connectTimeout(3)->timeout(8)->get(self::API, $requests[$name]),
            array_keys($requests),
        )), [], false);

        $stays = null;
        foreach (array_keys($requests) as $type) {
            $response = $responses[$type] ?? null;
            if (!$response instanceof Response || !$response->successful()) {
                continue;
            }
            $stays ??= [];
            foreach ((array) $response->json('results') as $row) {
                $row = (array) $row;
                $kind = $type !== 'chosen' ? $type
                    : (preg_match('~apart|home|house|condo|villa|chalet|cottage|cabin|bungalow|residence~i', (string) ($row['type'] ?? '')) ? 'home' : 'hotel');
                if ($stay = self::card($kind, $row)) {
                    $stays[$stay['id'] ?? $stay['url']] ??= $stay;
                }
            }
        }

        return $stays === null ? null : array_values($stays);
    }

    /** Resmi ve bağlantısı olan ilk satıcı; ikisi de https değilse kart yok */
    private static function card(string $type, array $row): ?array
    {
        $name = trim((string) ($row['name'] ?? ''));
        $id = is_scalar($row['id'] ?? null) ? trim((string) $row['id']) : '';
        foreach ((array) ($row['suppliers'] ?? []) as $supplier => $offer) {
            $url = (string) ($offer['link'] ?? '');
            $image = (string) ($offer['media']['thumbnail'] ?? '');
            if ($name === '' || !str_starts_with($url, 'https://') || !str_starts_with($image, 'https://')) {
                continue;
            }
            $rating = $offer['rating']['value'] ?? null;

            return [
                // numarası olmayan otelde seçim yapılamaz (listede yine görünür)
                'id' => $id !== '' && strlen($id) <= 191 ? $id : null,
                'type' => $type, 'name' => $name, 'url' => $url, 'image' => $image,
                'supplier' => self::SUPPLIERS[strtolower((string) $supplier)] ?? ucfirst((string) $supplier),
                'rating' => is_numeric($rating) ? (float) $rating : null,
                'reviews' => is_numeric($offer['rating']['count'] ?? null) ? (int) $offer['rating']['count'] : null,
            ];
        }

        return null;
    }

    private static function key(): ?string
    {
        $firm = HotelFirms::all()->first(fn ($firm) => $firm['active'] && filled($firm['key'] ?? null)
            && preg_match('~(^|\.)stay22\.com$~i', (string) parse_url($firm['url'], PHP_URL_HOST)));

        return $firm ? rescue(fn () => Crypt::decryptString($firm['key']), null, false) : null;
    }
}
