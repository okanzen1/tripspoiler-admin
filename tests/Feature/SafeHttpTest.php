<?php

namespace Tests\Feature;

use App\Mcp\Servers\TripSpoilerServer;
use App\Mcp\Tools;
use App\Services\SafeHttp;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\TestCase;

/**
 * Claude'un sayfa okuma / resim indirme araçları sunucunun iç ağına istek atamaz (SSRF).
 * Bir ürün sayfasındaki gizli talimat Claude'u kandırsa bile 127.0.0.1, 10.x, 169.254.169.254… açılmaz.
 */
class SafeHttpTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        SafeHttp::$resolver = fn (string $host) => match ($host) {
            'evil.example' => ['127.0.0.1'],
            'meta.example' => ['169.254.169.254'],
            'mixed.example' => ['93.184.216.34', '10.0.0.5'],
            default => ['93.184.216.34'],
        };
    }

    public static function blockedUrls(): array
    {
        return [
            'loopback' => ['http://127.0.0.1/'],
            'bulut bilgi adresi' => ['http://169.254.169.254/latest/meta-data/'],
            'özel ağ' => ['http://10.0.0.1/'],
            'ev ağı' => ['http://192.168.1.1/'],
            'ipv6 loopback' => ['http://[::1]/'],
            'localhost' => ['http://localhost/'],
            'yerel ada çözülen alan adı' => ['https://evil.example/'],
            'metadata ya çözülen alan adı' => ['https://meta.example/'],
            'bir IP si özel olan alan adı' => ['https://mixed.example/'],
            'dosya' => ['file:///etc/passwd'],
            'başka protokol' => ['gopher://public.example/'],
            'standart dışı port' => ['http://public.example:8080/'],
            'şifreli adres' => ['https://user:pass@public.example/'],
        ];
    }

    /** @dataProvider blockedUrls */
    public function test_internal_addresses_are_blocked(string $url): void
    {
        Http::fake(['*' => Http::response('SECRET', 200)]);

        $this->expectException(RuntimeException::class);
        SafeHttp::get($url);
    }

    public function test_redirect_to_an_internal_address_is_blocked(): void
    {
        Http::fake([
            'public.example/*' => Http::response('', 302, ['Location' => 'http://169.254.169.254/latest/meta-data/']),
            '*' => Http::response('SECRET', 200),
        ]);

        $this->expectException(RuntimeException::class);
        SafeHttp::get('https://public.example/product');
    }

    public function test_public_page_and_redirect_work(): void
    {
        Http::fake([
            'public.example/old' => Http::response('', 301, ['Location' => '/new']),
            'public.example/new' => Http::response('<title>Pass</title>', 200),
        ]);

        $this->assertSame('<title>Pass</title>', SafeHttp::get('https://public.example/old')->body());
    }

    public function test_read_web_page_tool_refuses_internal_address(): void
    {
        Http::fake(['*' => Http::response('<title>SECRET</title>', 200)]);

        TripSpoilerServer::tool(Tools\ReadWebPage::class, ['url' => 'http://169.254.169.254/latest/meta-data/'])
            ->assertHasErrors()
            ->assertDontSee('SECRET');
    }
}
