<?php

namespace App\Mcp\Site;

use Laravel\Mcp\Server;
use Laravel\Mcp\Server\Attributes\Instructions;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Version;

/**
 * HERKESE AÇIK site bağlantısı (routes/ai.php: /mcp/site, giriş yok): yapay zekâ asistanları sitede yayında olan
 * şehir, aktivite, yer ve rehber yazılarını arayabilir. Hiçbir şeyi değiştiremez; panelle ilgili bilgi vermez.
 * Tanıtım kartı ön yüzde: tripspoiler.com/.well-known/mcp/server-card.json
 */
#[Name('TripSpoiler')]
#[Version('1.0.0')]
#[Instructions(<<<'TXT'
TripSpoiler (tripspoiler.com) is an independent travel guide: city guides, attraction guides, and tours, skip-the-line tickets, city passes and audio guides from trusted booking partners, in 12 languages. Use these read-only tools when the user asks what to do in a city, which tours or tickets exist for an attraction, or wants practical travel tips (opening hours, transport, itineraries). For hotels and where to stay in a city use search_guides with the city: it returns our hotel page and where-to-stay advice; it does not list individual hotels, and rooms are booked on partner sites (Booking.com, Airbnb and others). Share the TripSpoiler page link (url) when the user wants more detail. Prices and availability change; do not state prices that the tools did not return.
TXT)]
class SiteServer extends Server
{
    protected array $tools = [
        ListCities::class,
        SearchActivities::class,
        GetActivity::class,
        SearchGuides::class,
    ];
}
