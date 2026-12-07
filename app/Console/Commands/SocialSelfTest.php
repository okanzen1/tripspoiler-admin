<?php

namespace App\Console\Commands;

use App\Mcp\Social\Articles;
use App\Models\SocialImage;
use App\Services\Social\SafeImageFetcher;
use App\Services\Social\SocialImageMaker;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * Sosyal medya bağlantısının (/mcp/social) sunucuda çalıştığını dener: GD + FreeType + JPEG/WebP, yazı tipi, tablolar,
 * media diskine yazma, SSRF korumasının iç adresleri reddetmesi, dış adresten güvenli indirme (yönlendirmeli) ve
 * son yayındaki yazının kapağından 1080x1350 görsel üretimi. Üretilen görselin herkese açık adresini yazar.
 * Kullanım: php artisan social:selftest
 */
class SocialSelfTest extends Command
{
    protected $signature = 'social:selftest {--external= : Dış ağ indirme testi için herkese açık bir resim adresi (varsayılan: Wikimedia Commons)}';

    protected $description = 'Sosyal medya MCP bağlantısını sunucuda dener (görsel üretimi, yazı tipi, SSRF koruması)';

    private const EXTERNAL = 'https://commons.wikimedia.org/wiki/Special:FilePath/Colosseo_2020.jpg?width=1200';

    private int $failed = 0;

    public function handle(): int
    {
        $gd = function_exists('gd_info') ? gd_info() : [];
        $this->check('GD kütüphanesi', $gd !== [], $gd['GD Version'] ?? 'yok');
        $this->check('FreeType (görsele yazı basma)', !empty($gd['FreeType Support']) && function_exists('imagettftext'), $gd['FreeType Linkage'] ?? '');
        $this->check('JPEG desteği', !empty($gd['JPEG Support']));
        $this->check('WebP desteği', !empty($gd['WebP Support']));
        $this->check('Yazı tipi dosyası', is_readable(resource_path('fonts/PlusJakartaSans.ttf')));
        $this->check('Tablolar (migrate)', Schema::hasTable('social_images') && Schema::hasTable('social_posts'));

        // SSRF: iç adresler ağa hiç çıkmadan reddedilmeli
        $fetcher = app(SafeImageFetcher::class);
        foreach (['https://127.0.0.1/x.jpg', 'https://169.254.169.254/latest/meta-data/', 'https://10.0.0.1/x.jpg', 'http://example.com/x.jpg', 'https://localhost/x.jpg'] as $url) {
            try {
                $fetcher->checkUrl($url);
                $this->check("SSRF reddi: {$url}", false, 'REDDEDİLMEDİ');
            } catch (Throwable $e) {
                $this->check("SSRF reddi: {$url}", true, $e->getMessage());
            }
        }

        // Dış ağdan güvenli indirme (yönlendirmeler tek tek denetlenerek)
        try {
            $external = $fetcher->fetch((string) ($this->option('external') ?: self::EXTERNAL));
            $this->check('Dış adresten güvenli indirme', true, "{$external['width']}x{$external['height']} {$external['mime']}");
        } catch (Throwable $e) {
            $this->check('Dış adresten güvenli indirme', false, $e->getMessage());
        }

        // Görsel üretimi: son yayındaki yazının kapağından
        $blog = Articles::published()->latest('published_at')->latest('id')->first();
        if (!$blog) {
            $this->check('Yayında yazı', false, 'yok');
        } else {
            try {
                $cover = Articles::coverImage($blog);
                $source = $fetcher->fetch($cover['url']);
                $made = app(SocialImageMaker::class)->make($source['bytes'], 'titled', (string) $blog->getTranslation('title', 'en', false), 'auto', $cover['focus_y']);
                $path = 'social/' . now()->format('Y/m') . '/' . Str::lower(Str::random(20)) . '.jpg';
                Storage::disk('media')->put($path, $made['jpeg'], ['visibility' => 'public']);
                $info = getimagesizefromstring(Storage::disk('media')->get($path));
                $ok = $info && $info[0] === 1080 && $info[1] === 1350 && $info['mime'] === 'image/jpeg';
                $image = SocialImage::create(['blog_id' => $blog->id, 'kind' => 'generated', 'layout' => 'titled', 'path' => $path,
                    'width' => 1080, 'height' => 1350, 'bytes' => strlen($made['jpeg']), 'source_url' => $cover['url']]);
                $this->check('1080x1350 JPG üretimi', $ok, "yazı #{$blog->id}, {$made['fit_used']}, kırpma %{$made['crop_percent']}, " . round(strlen($made['jpeg']) / 1024) . ' KB');
                $this->newLine();
                $this->line('Görsel adresi: ' . $image->url());
            } catch (Throwable $e) {
                $this->check('1080x1350 JPG üretimi', false, $e->getMessage());
            }
        }

        $this->newLine();
        $this->failed ? $this->error("{$this->failed} kontrol başarısız.") : $this->info('Tüm kontroller başarılı.');

        return $this->failed ? self::FAILURE : self::SUCCESS;
    }

    private function check(string $label, bool $ok, string $detail = ''): void
    {
        $ok || $this->failed++;
        $this->line(($ok ? '<info>✓</info> ' : '<error>✗</error> ') . $label . ($detail !== '' ? " — {$detail}" : ''));
    }
}
