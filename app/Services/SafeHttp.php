<?php

namespace App\Services;

use App\Services\Social\SafeImageFetcher;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Dışarıdan verilen bir adresi (Claude'un okuduğu ürün sayfası, indirdiği resim) güvenle açar.
 * Sunucu kendi iç ağına / yerel servislerine (localhost, 10.x, 192.168.x, 169.254.169.254 bulut bilgi adresi…)
 * asla istek atmaz; bir sayfadaki gizli talimat Claude'u kandırsa bile iç bilgiler okunamaz (SSRF koruması).
 *
 *  - yalnızca http(80) / https(443), adreste kullanıcı adı/şifre olamaz,
 *  - alan adının TÜM IP'leri herkese açık olmalı (kontrol SafeImageFetcher::isPublicIp ile aynı),
 *  - bağlantı doğrulanan IP'ye sabitlenir (CURLOPT_RESOLVE: arada DNS değiştirilemez),
 *  - yönlendirmeler otomatik izlenmez; en fazla 5 tanesi aynı kontrollerden geçirilerek elle izlenir,
 *  - boyut sınırı (sayfa 8 MB, resim 15 MB).
 * Kendi media diskimizin adresleri ağdan değil doğrudan diskten okunur.
 */
class SafeHttp
{
    public const PAGE_MAX_BYTES = 8 * 1024 * 1024;

    public const IMAGE_MAX_BYTES = 15 * 1024 * 1024;

    /** Testler için DNS çözücü değiştirilebilir: fn (string $host): list<string> */
    public static ?\Closure $resolver = null;

    public static function get(string $url, array $headers = [], int $timeout = 30, int $maxBytes = self::PAGE_MAX_BYTES): Response
    {
        for ($hop = 0; $hop <= 5; $hop++) {
            [$host, $port, $ip] = self::check($url);

            $response = Http::timeout($timeout)->connectTimeout(10)->withHeaders($headers)->withOptions([
                'allow_redirects' => false,
                'curl' => [
                    CURLOPT_RESOLVE => ["{$host}:{$port}:" . (str_contains($ip, ':') ? "[{$ip}]" : $ip)],
                    CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
                ],
                'progress' => function ($total, $downloaded) use ($maxBytes) {
                    if ($total > $maxBytes || $downloaded > $maxBytes) {
                        throw new RuntimeException('The response is too large.');
                    }
                },
            ])->get($url);

            if ($response->redirect()) {
                $location = (string) $response->header('Location');
                if ($location === '') {
                    throw new RuntimeException('Redirect without a target.');
                }
                $url = (string) \GuzzleHttp\Psr7\UriResolver::resolve(new \GuzzleHttp\Psr7\Uri($url), new \GuzzleHttp\Psr7\Uri($location));

                continue;
            }

            return $response;
        }

        throw new RuntimeException('Too many redirects.');
    }

    /** Resim indirir (kendi media diskimizdeyse diskten); resim değilse hata. Ham veriyi döner. */
    public static function image(string $url, int $timeout = 30): string
    {
        $base = ImageUploader::baseUrl();
        if (str_starts_with($url, $base)) {
            $path = rawurldecode((string) strtok(substr($url, strlen($base)), '?#'));
            if ($path === '' || str_contains($path, '..') || str_contains($path, "\0") || str_starts_with($path, '/') || !Storage::disk('media')->exists($path)) {
                throw new RuntimeException('Image not found on our server.');
            }

            return (string) Storage::disk('media')->get($path);
        }

        $response = self::get($url, ['User-Agent' => 'Mozilla/5.0 TripSpoiler', 'Accept' => 'image/*'], $timeout, self::IMAGE_MAX_BYTES);
        if (!$response->successful() || !str_starts_with((string) $response->header('Content-Type'), 'image/')) {
            throw new RuntimeException('not an image');
        }

        return $response->body();
    }

    /**
     * Adres kurallara uyuyor mu; uyuyorsa [host, port, bağlanılacak herkese açık IP].
     *
     * @return array{0: string, 1: int, 2: string}
     */
    public static function check(string $url): array
    {
        $parts = parse_url($url);
        $scheme = strtolower($parts['scheme'] ?? '');
        if (!$parts || !in_array($scheme, ['http', 'https'], true) || empty($parts['host'])) {
            throw new RuntimeException('Only http:// or https:// addresses are allowed.');
        }
        if (isset($parts['user']) || isset($parts['pass'])) {
            throw new RuntimeException('Addresses with a username or password are not allowed.');
        }
        $port = (int) ($parts['port'] ?? ($scheme === 'https' ? 443 : 80));
        if ($port !== ($scheme === 'https' ? 443 : 80)) {
            throw new RuntimeException('Only the standard web ports are allowed.');
        }
        $host = strtolower(trim($parts['host'], '[]'));
        if ($host === 'localhost' || preg_match('/\.(localhost|local|internal|lan|home|corp)$/', $host)) {
            throw new RuntimeException('This address is not allowed (internal network).');
        }

        $ips = filter_var($host, FILTER_VALIDATE_IP) ? [$host] : self::resolve($host);
        if ($ips === []) {
            throw new RuntimeException('The address could not be found.');
        }
        foreach ($ips as $ip) {
            if (!SafeImageFetcher::isPublicIp($ip)) {
                throw new RuntimeException('This address points to a private or internal network and is not allowed.');
            }
        }

        return [$host, $port, $ips[0]];
    }

    /** @return list<string> */
    private static function resolve(string $host): array
    {
        if (self::$resolver) {
            return (self::$resolver)($host);
        }
        $ips = [];
        foreach (@dns_get_record($host, DNS_A | DNS_AAAA) ?: [] as $record) {
            $ips[] = $record['ip'] ?? $record['ipv6'] ?? null;
        }

        return array_values(array_unique(array_filter($ips)));
    }
}
