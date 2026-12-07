<?php

namespace App\Services\Social;

use App\Services\ImageUploader;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Dış adresten resim indirir; SSRF'e (sunucunun iç ağına / yerel servislere istek attırma) karşı korumalı:
 *  - yalnızca https ve 443 portu; adreste kullanıcı adı/şifre olamaz,
 *  - alan adının TÜM IP'leri herkese açık olmalı (özel, yerel, ayrılmış aralıklar reddedilir),
 *  - bağlantı doğrulanan IP'ye sabitlenir (CURLOPT_RESOLVE: DNS rebinding olmaz),
 *  - yönlendirmeler otomatik izlenmez; en fazla 3 tanesi aynı kontrollerden geçirilerek elle izlenir,
 *  - boyut (15 MB), süre (20 sn), tür (JPEG/PNG/WebP) ve piksel (40 MP; "resim bombası") sınırları.
 * Kendi media diskimizin adresleri ağdan değil doğrudan diskten okunur.
 */
class SafeImageFetcher
{
    public const MAX_BYTES = 15 * 1024 * 1024;

    public const MAX_PIXELS = 40_000_000;

    public const MIN_SIDE = 300;

    public const TYPES = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];

    /** Testler için DNS çözücü değiştirilebilir: fn (string $host): list<string> */
    public static ?\Closure $resolver = null;

    /**
     * @return array{bytes: string, mime: string, width: int, height: int}
     */
    public function fetch(string $url): array
    {
        if ($local = $this->ownMediaPath($url)) {
            $disk = Storage::disk('media');
            if (!$disk->exists($local)) {
                throw new RuntimeException('Image not found on our server: ' . $url);
            }

            return $this->validate((string) $disk->get($local));
        }

        for ($hop = 0; $hop <= 3; $hop++) {
            [$host, $ip] = $this->checkUrl($url);

            $received = 0;
            $response = Http::timeout(20)->connectTimeout(8)
                ->withHeaders(['User-Agent' => 'TripSpoiler-Social/1.0 (+https://tripspoiler.com)', 'Accept' => 'image/jpeg,image/png,image/webp'])
                ->withOptions([
                    'allow_redirects' => false,
                    'curl' => [CURLOPT_RESOLVE => ["{$host}:443:{$ip}"], CURLOPT_PROTOCOLS => CURLPROTO_HTTPS],
                    'progress' => function ($total, $downloaded) use (&$received) {
                        $received = $downloaded;
                        if ($total > self::MAX_BYTES || $downloaded > self::MAX_BYTES) {
                            throw new RuntimeException('Image is larger than 15 MB.');
                        }
                    },
                ])
                ->get($url);

            if ($response->redirect()) {
                $location = (string) $response->header('Location');
                if ($location === '') {
                    throw new RuntimeException('Redirect without a target.');
                }
                $url = (string) \GuzzleHttp\Psr7\UriResolver::resolve(new \GuzzleHttp\Psr7\Uri($url), new \GuzzleHttp\Psr7\Uri($location));

                continue;
            }
            if (!$response->successful()) {
                throw new RuntimeException("Image could not be downloaded (HTTP {$response->status()}).");
            }

            return $this->validate($response->body());
        }

        throw new RuntimeException('Too many redirects.');
    }

    /**
     * Ham veriyi resim olarak doğrular (tür, boyut, piksel).
     *
     * @return array{bytes: string, mime: string, width: int, height: int}
     */
    public function validate(string $bytes): array
    {
        if ($bytes === '') {
            throw new RuntimeException('The file is empty.');
        }
        if (strlen($bytes) > self::MAX_BYTES) {
            throw new RuntimeException('Image is larger than 15 MB.');
        }
        $info = @getimagesizefromstring($bytes);
        if (!$info || !isset(self::TYPES[$info['mime'] ?? ''])) {
            throw new RuntimeException('Only JPEG, PNG or WebP images are accepted.');
        }
        [$width, $height] = $info;
        if ($width * $height > self::MAX_PIXELS) {
            throw new RuntimeException('Image has too many pixels (max 40 megapixels).');
        }
        if (min($width, $height) < self::MIN_SIDE) {
            throw new RuntimeException('Image is too small (shortest side must be at least ' . self::MIN_SIDE . ' px).');
        }

        return ['bytes' => $bytes, 'mime' => $info['mime'], 'width' => $width, 'height' => $height];
    }

    /**
     * Adres kurallara uyuyor mu; uyuyorsa [host, bağlanılacak herkese açık IP].
     *
     * @return array{0: string, 1: string}
     */
    public function checkUrl(string $url): array
    {
        $parts = parse_url($url);
        if (!$parts || strtolower($parts['scheme'] ?? '') !== 'https' || empty($parts['host'])) {
            throw new RuntimeException('Only https:// image URLs are allowed.');
        }
        if (isset($parts['user']) || isset($parts['pass'])) {
            throw new RuntimeException('URLs with credentials are not allowed.');
        }
        if (isset($parts['port']) && (int) $parts['port'] !== 443) {
            throw new RuntimeException('Only the standard https port (443) is allowed.');
        }
        $host = strtolower(trim($parts['host'], '[]'));
        if (in_array($host, ['localhost'], true) || str_ends_with($host, '.localhost') || str_ends_with($host, '.local') || str_ends_with($host, '.internal')) {
            throw new RuntimeException('This host is not allowed.');
        }

        $ips = filter_var($host, FILTER_VALIDATE_IP) ? [$host] : $this->resolve($host);
        if ($ips === []) {
            throw new RuntimeException('The image host could not be resolved.');
        }
        foreach ($ips as $ip) {
            if (!self::isPublicIp($ip)) {
                throw new RuntimeException('The image host points to a private or reserved network address.');
            }
        }

        return [$host, $ips[0]];
    }

    public static function isPublicIp(string $ip): bool
    {
        if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
            return false;
        }
        // PHP'nin listesinde olmayan özel amaçlı aralıklar
        foreach (['100.64.0.0/10', '192.0.0.0/24', '192.0.2.0/24', '198.18.0.0/15', '198.51.100.0/24', '203.0.113.0/24', '224.0.0.0/4', '::ffff:0:0/96', '64:ff9b::/96', 'fc00::/7', 'fe80::/10', '2001:db8::/32'] as $range) {
            if (self::inRange($ip, $range)) {
                return false;
            }
        }

        return true;
    }

    private static function inRange(string $ip, string $cidr): bool
    {
        [$subnet, $bits] = explode('/', $cidr);
        $ipBin = @inet_pton($ip);
        $subBin = @inet_pton($subnet);
        if ($ipBin === false || $subBin === false || strlen($ipBin) !== strlen($subBin)) {
            return false;
        }
        $bytes = intdiv((int) $bits, 8);
        $rest = (int) $bits % 8;
        if (substr($ipBin, 0, $bytes) !== substr($subBin, 0, $bytes)) {
            return false;
        }
        if ($rest === 0) {
            return true;
        }
        $mask = chr((0xFF << (8 - $rest)) & 0xFF);

        return (($ipBin[$bytes] & $mask) === ($subBin[$bytes] & $mask));
    }

    /** @return list<string> */
    private function resolve(string $host): array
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

    /** Adres bizim media diskimizdeyse diskteki yolu (yoksa null) */
    private function ownMediaPath(string $url): ?string
    {
        $base = ImageUploader::baseUrl();
        if (!str_starts_with($url, $base)) {
            return null;
        }
        $path = rawurldecode(strtok(substr($url, strlen($base)), '?#'));
        if ($path === '' || str_contains($path, '..') || str_contains($path, "\0") || str_starts_with($path, '/')) {
            throw new RuntimeException('Invalid media path.');
        }

        return $path;
    }
}
