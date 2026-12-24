<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * "Kaynak bağlantısı duruyor mu?": aracı koyan sitenin sayfasını bir kez açar (sunucudan, SafeHttp: iç ağa gitmez,
 * en fazla 2 MB, 15 sn), sayfada tripspoiler.com'a giden normal bir <a href> bağlantısı var mı bakar. iframe'in kendi
 * adresi (/embed/…) bağlantı sayılmaz. Sonuç ve tarih embed_sites'a yazılır. Kibar olsun diye panel dakikada en fazla
 * bir kontrol yaptırır (App\Http\Controllers\EmbedUsageController).
 */
class EmbedLinkChecker
{
    public const MAX_BYTES = 2 * 1024 * 1024;

    public const USER_AGENT = 'Mozilla/5.0 (compatible; TripSpoilerLinkCheck/1.0; +https://tripspoiler.com/widgets)';

    /** @return array{status: string, url: string, note: string} */
    public static function check(string $host): array
    {
        $path = EmbedUsageStats::checkPath($host);
        $url = 'https://' . $host . $path;

        try {
            $response = SafeHttp::get($url, ['User-Agent' => self::USER_AGENT, 'Accept' => 'text/html'], 15, self::MAX_BYTES);
            if (!$response->successful()) {
                $result = ['status' => 'error', 'url' => $url, 'note' => __('Sayfa açılmadı (HTTP :code)', ['code' => $response->status()])];
            } else {
                $result = self::hasCreditLink($response->body())
                    ? ['status' => 'found', 'url' => $url, 'note' => __('tripspoiler.com bağlantısı var')]
                    : ['status' => 'missing', 'url' => $url, 'note' => $path === '/'
                        ? __('Bağlantı bulunamadı (site yalnızca alan adını gönderiyor; ana sayfaya bakıldı)')
                        : __('Bağlantı bulunamadı')];
            }
        } catch (Throwable $e) {
            $result = ['status' => 'error', 'url' => $url, 'note' => Str::limit(__('Sayfa açılamadı: :e', ['e' => $e->getMessage()]), 250, '')];
        }

        DB::table('embed_sites')->where('host', $host)->update([
            'link_status' => $result['status'],
            'link_checked_url' => Str::limit($result['url'], 500, ''),
            'link_note' => Str::limit($result['note'], 255, ''),
            'link_checked_at' => now()->format('Y-m-d H:i:s'),
        ]);

        return $result;
    }

    /** Sayfada tripspoiler.com'a (ya da alt alan adına) giden bir <a href> var mı; /embed/ adresleri sayılmaz */
    public static function hasCreditLink(string $html): bool
    {
        preg_match_all('/<a\b[^>]*?\bhref\s*=\s*["\']?\s*(https?:)?\/\/([a-z0-9-]+\.)*tripspoiler\.com(?<rest>[^"\'\s>]*)/i', $html, $m);
        foreach ($m['rest'] ?? [] as $rest) {
            if (!preg_match('#^(:\d+)?/embed/#i', $rest)) {
                return true;
            }
        }

        return false;
    }
}
