<?php

namespace App\Services\Channels;

/**
 * Nostr için gereken küçük araçlar (dış paket yok, yalnızca PHP'nin gmp eklentisi):
 *  - secp256k1 üzerinde BIP-340 Schnorr imza (anahtar üretme, imzalama),
 *  - bech32 (npub / note adresleri),
 *  - NIP-01 olay kimliği ve imzası,
 *  - röleye (relay) websocket ile olay gönderme.
 * İmza BIP-340'ın resmi test değerleriyle doğrulanmıştır (tests/Unit/NostrKitTest.php).
 */
class NostrKit
{
    private const P = 'FFFFFFFFFFFFFFFFFFFFFFFFFFFFFFFFFFFFFFFFFFFFFFFFFFFFFFFEFFFFFC2F';

    private const N = 'FFFFFFFFFFFFFFFFFFFFFFFFFFFFFFFEBAAEDCE6AF48A03BBFD25E8CD0364141';

    private const GX = '79BE667EF9DCBBAC55A06295CE870B07029BFCDB2DCE28D959F2815B16F81798';

    private const GY = '483ADA7726A3C4655DA4FBFC0E1108A8FD17B448A68554199C47D08FFB10D4B8';

    public static function available(): bool
    {
        return extension_loaded('gmp');
    }

    // ---------- eliptik eğri ----------

    private static function p(): \GMP
    {
        return gmp_init(self::P, 16);
    }

    private static function n(): \GMP
    {
        return gmp_init(self::N, 16);
    }

    /** @return array{0: \GMP, 1: \GMP}|null null = sonsuzdaki nokta */
    private static function add(?array $a, ?array $b): ?array
    {
        if ($a === null) {
            return $b;
        }
        if ($b === null) {
            return $a;
        }
        $p = self::p();
        if (gmp_cmp($a[0], $b[0]) === 0) {
            if (gmp_cmp(gmp_mod(gmp_add($a[1], $b[1]), $p), 0) === 0) {
                return null;
            }
            // nokta ikiye katlama: λ = 3x² / 2y
            $l = gmp_mod(gmp_mul(gmp_mul(3, gmp_pow($a[0], 2)), gmp_invert(gmp_mul(2, $a[1]), $p)), $p);
        } else {
            $l = gmp_mod(gmp_mul(gmp_sub($b[1], $a[1]), gmp_invert(gmp_mod(gmp_sub($b[0], $a[0]), $p), $p)), $p);
        }
        $x = gmp_mod(gmp_sub(gmp_sub(gmp_pow($l, 2), $a[0]), $b[0]), $p);
        $y = gmp_mod(gmp_sub(gmp_mul($l, gmp_sub($a[0], $x)), $a[1]), $p);

        return [$x, $y];
    }

    private static function mul(\GMP $k): ?array
    {
        $r = null;
        $q = [gmp_init(self::GX, 16), gmp_init(self::GY, 16)];
        $bits = gmp_strval($k, 2);
        for ($i = strlen($bits) - 1; $i >= 0; $i--) {
            if ($bits[$i] === '1') {
                $r = self::add($r, $q);
            }
            $q = self::add($q, $q);
        }

        return $r;
    }

    private static function bytes(\GMP $x): string
    {
        return hex2bin(str_pad(gmp_strval($x, 16), 64, '0', STR_PAD_LEFT));
    }

    private static function int(string $bytes): \GMP
    {
        return gmp_init(bin2hex($bytes), 16);
    }

    private static function taggedHash(string $tag, string $data): string
    {
        $t = hash('sha256', $tag, true);

        return hash('sha256', $t.$t.$data, true);
    }

    // ---------- anahtar ve imza ----------

    /** Yeni gizli anahtar (64 hex) */
    public static function newSecret(): string
    {
        do {
            $d = self::int(random_bytes(32));
        } while (gmp_cmp($d, 0) === 0 || gmp_cmp($d, self::n()) >= 0);

        return bin2hex(self::bytes($d));
    }

    /** Gizli anahtardan x-only açık anahtar (64 hex) */
    public static function publicKey(string $secretHex): string
    {
        return bin2hex(self::bytes(self::mul(gmp_init($secretHex, 16))[0]));
    }

    /** BIP-340 Schnorr imza (128 hex); $aux test için verilebilir, normalde rastgele */
    public static function sign(string $msg32, string $secretHex, ?string $aux = null): string
    {
        $n = self::n();
        $d0 = gmp_init($secretHex, 16);
        $P = self::mul($d0);
        $d = gmp_cmp(gmp_mod($P[1], 2), 0) === 0 ? $d0 : gmp_sub($n, $d0);
        $aux ??= random_bytes(32);
        $t = self::bytes($d) ^ self::taggedHash('BIP0340/aux', $aux);
        $px = self::bytes($P[0]);
        $k0 = gmp_mod(self::int(self::taggedHash('BIP0340/nonce', $t.$px.$msg32)), $n);
        if (gmp_cmp($k0, 0) === 0) {
            throw new \RuntimeException('Nostr: imza üretilemedi.');
        }
        $R = self::mul($k0);
        $k = gmp_cmp(gmp_mod($R[1], 2), 0) === 0 ? $k0 : gmp_sub($n, $k0);
        $rx = self::bytes($R[0]);
        $e = gmp_mod(self::int(self::taggedHash('BIP0340/challenge', $rx.$px.$msg32)), $n);

        return bin2hex($rx.self::bytes(gmp_mod(gmp_add($k, gmp_mul($e, $d)), $n)));
    }

    // ---------- olay ----------

    /** NIP-01: imzalı olay (id, pubkey, created_at, kind, tags, content, sig) */
    public static function event(string $secretHex, int $kind, string $content, array $tags = []): array
    {
        $pubkey = self::publicKey($secretHex);
        $createdAt = time();
        $serial = json_encode([0, $pubkey, $createdAt, $kind, $tags, $content],
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_LINE_TERMINATORS);
        $id = hash('sha256', $serial, true);

        return [
            'id' => bin2hex($id),
            'pubkey' => $pubkey,
            'created_at' => $createdAt,
            'kind' => $kind,
            'tags' => $tags,
            'content' => $content,
            'sig' => self::sign($id, $secretHex),
        ];
    }

    // ---------- bech32 (npub1…, note1…) ----------

    public static function bech32(string $hrp, string $hex): string
    {
        $charset = 'qpzry9x8gf2tvdw0s3jn54khce6mua7l';
        $data = [];
        $acc = 0;
        $bits = 0;
        foreach (str_split(hex2bin($hex)) as $byte) {
            $acc = ($acc << 8) | ord($byte);
            $bits += 8;
            while ($bits >= 5) {
                $bits -= 5;
                $data[] = ($acc >> $bits) & 31;
            }
        }
        if ($bits > 0) {
            $data[] = ($acc << (5 - $bits)) & 31;
        }
        $values = array_merge(array_map(fn ($c) => ord($c) >> 5, str_split($hrp)), [0], array_map(fn ($c) => ord($c) & 31, str_split($hrp)), $data, [0, 0, 0, 0, 0, 0]);
        $gen = [0x3B6A57B2, 0x26508E6D, 0x1EA119FA, 0x3D4233DD, 0x2A1462B3];
        $chk = 1;
        foreach ($values as $v) {
            $top = $chk >> 25;
            $chk = (($chk & 0x1FFFFFF) << 5) ^ $v;
            for ($i = 0; $i < 5; $i++) {
                if (($top >> $i) & 1) {
                    $chk ^= $gen[$i];
                }
            }
        }
        $chk ^= 1;
        $out = $hrp.'1';
        foreach ($data as $d) {
            $out .= $charset[$d];
        }
        for ($i = 0; $i < 6; $i++) {
            $out .= $charset[($chk >> (5 * (5 - $i))) & 31];
        }

        return $out;
    }

    // ---------- röle (websocket) ----------

    /**
     * Olayı bir röleye gönderir; röle "OK" cevabı verirse true. Bağlanamazsa / reddederse hata fırlatır.
     */
    public static function publish(string $relay, array $event, int $timeout = 10): bool
    {
        $u = parse_url($relay);
        if (($u['scheme'] ?? '') !== 'wss' || empty($u['host'])) {
            throw new \RuntimeException("Geçersiz röle: {$relay}");
        }
        $host = $u['host'];
        $path = ($u['path'] ?? '/') ?: '/';
        $ctx = stream_context_create(['ssl' => ['verify_peer' => true, 'verify_peer_name' => true, 'SNI_enabled' => true, 'peer_name' => $host]]);
        $fp = @stream_socket_client("ssl://{$host}:443", $errno, $errstr, $timeout, STREAM_CLIENT_CONNECT, $ctx);
        if (! $fp) {
            throw new \RuntimeException("{$host}: bağlanılamadı ({$errstr})");
        }
        stream_set_timeout($fp, $timeout);
        try {
            $key = base64_encode(random_bytes(16));
            fwrite($fp, "GET {$path} HTTP/1.1\r\nHost: {$host}\r\nUpgrade: websocket\r\nConnection: Upgrade\r\n"
                ."Sec-WebSocket-Key: {$key}\r\nSec-WebSocket-Version: 13\r\nUser-Agent: TripSpoiler/1.0\r\n\r\n");
            $head = '';
            while (! str_contains($head, "\r\n\r\n") && ! feof($fp) && strlen($head) < 8192) {
                $line = fgets($fp);
                if ($line === false) {
                    break;
                }
                $head .= $line;
            }
            if (! preg_match('#^HTTP/1\.1 101#', $head)) {
                throw new \RuntimeException("{$host}: websocket açılmadı");
            }
            self::send($fp, json_encode(['EVENT', $event], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            $deadline = microtime(true) + $timeout;
            while (microtime(true) < $deadline) {
                $msg = self::read($fp);
                if ($msg === null) {
                    break;
                }
                $data = json_decode($msg, true);
                if (is_array($data) && ($data[0] ?? null) === 'OK' && ($data[1] ?? null) === $event['id']) {
                    if (! ($data[2] ?? false)) {
                        throw new \RuntimeException("{$host}: ".($data[3] ?? 'reddetti'));
                    }

                    return true;
                }
            }
            throw new \RuntimeException("{$host}: cevap gelmedi");
        } finally {
            @fwrite($fp, "\x88\x80".random_bytes(4)); // kapat
            fclose($fp);
        }
    }

    /** İstemciden giden metin çerçevesi (maskeli) */
    private static function send($fp, string $text): void
    {
        $len = strlen($text);
        $head = "\x81";
        if ($len < 126) {
            $head .= chr(0x80 | $len);
        } elseif ($len < 65536) {
            $head .= chr(0x80 | 126).pack('n', $len);
        } else {
            $head .= chr(0x80 | 127).pack('J', $len);
        }
        $mask = random_bytes(4);
        $masked = '';
        for ($i = 0; $i < $len; $i++) {
            $masked .= $text[$i] ^ $mask[$i % 4];
        }
        fwrite($fp, $head.$mask.$masked);
    }

    /** Sunucudan gelen bir metin mesajı (ping/pong atlanır); bağlantı kapanırsa null */
    private static function read($fp): ?string
    {
        while (true) {
            $h = self::exact($fp, 2);
            if ($h === null) {
                return null;
            }
            $opcode = ord($h[0]) & 0x0F;
            $len = ord($h[1]) & 0x7F;
            if ($len === 126) {
                $len = unpack('n', self::exact($fp, 2) ?? "\0\0")[1];
            } elseif ($len === 127) {
                $len = unpack('J', self::exact($fp, 8) ?? str_repeat("\0", 8))[1];
            }
            if ($len > 1_000_000) {
                return null;
            }
            $payload = $len > 0 ? self::exact($fp, $len) : '';
            if ($payload === null || $opcode === 0x8) {
                return null;
            }
            if ($opcode === 0x1) {
                return $payload;
            }
            // 0x9 ping, 0xA pong, diğerleri: atla
        }
    }

    private static function exact($fp, int $n): ?string
    {
        $buf = '';
        while (strlen($buf) < $n) {
            $chunk = fread($fp, $n - strlen($buf));
            if ($chunk === false || $chunk === '') {
                if (feof($fp) || stream_get_meta_data($fp)['timed_out']) {
                    return null;
                }

                continue;
            }
            $buf .= $chunk;
        }

        return $buf;
    }
}
