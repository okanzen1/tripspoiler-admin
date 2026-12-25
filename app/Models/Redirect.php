<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Eski adres → yeni adres (301). Front her istekte from_path'e bakar.
 */
class Redirect extends Model
{
    protected $fillable = ['from_path', 'to_path'];

    /**
     * Blog adresinden yönlendirme eklenince / silinince o yazı "Yönlendirildi / Arşiv" olur ya da çıkar (Blog::retired):
     * yazının zaman damgası güncellenir ki çeviri ve eksik listeleri (artımlı yenileme) yeni durumu görsün.
     */
    protected static function booted(): void
    {
        $touch = function (self $redirect) {
            foreach (array_unique([$redirect->from_path, $redirect->getOriginal('from_path')]) as $path) {
                if (is_string($path) && preg_match('#^/[^/]+/' . Blog::SITE_PATH . '/([^/]+)$#', $path, $m)) {
                    Blog::where('slug', $m[1])->orWhere(fn ($q) => $q->whereIn('id', Blog::where('active', false)->get(['id', 'slugs'])
                        ->filter(fn ($b) => in_array($m[1], (array) $b->slugs, true))->pluck('id')))
                        ->get()->each->touch();
                }
            }
        };
        static::saved($touch);
        static::deleted($touch);
    }

    protected function casts(): array
    {
        return ['last_hit_at' => 'datetime'];
    }

    /**
     * Yönlendirme ekler. Zincir oluşmasın diye eski adrese giden yönlendirmeler de yeni adrese çevrilir;
     * yeni adres daha önce yönlendirildiyse (slug geri alındı) o yönlendirme silinir.
     */
    public static function point(string $from, string $to): void
    {
        $from = self::normalize($from);
        $to = self::normalize($to);
        if ($from === $to) {
            return;
        }

        static::where('to_path', $from)->update(['to_path' => $to]);
        static::where('from_path', $to)->delete();
        static::where('from_path', $from)->whereColumn('from_path', 'to_path')->delete();
        static::updateOrCreate(['from_path' => $from], ['to_path' => $to]);
    }

    /**
     * Baştaki / ile, sondaki / olmadan, % kodları çözülmüş yol.
     */
    public static function normalize(string $path): string
    {
        // parse_url çok baytlı karakterleri (中文, العربية) bozduğu için elle: alan adı, sorgu ve # atılır
        $path = preg_replace(['#^[a-z][a-z0-9+.-]*://[^/]*#i', '/[?#].*$/s'], '', trim($path));
        $path = rawurldecode($path);

        return '/' . trim($path, '/');
    }
}
