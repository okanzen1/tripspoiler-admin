<?php

namespace App\Mcp\Social;

use App\Models\Blog;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Tool;
use RuntimeException;
use Throwable;

/**
 * Sosyal medya bağlantısının (ChatGPT → /mcp/social) araçlarının ortak tabanı:
 *  - her çağrı "social" günlüğüne yazılır (kullanıcı, araç, süre, sonuç; hata ayrıntısı),
 *  - ağır araçlar (görsel hazırlama / yükleme) için kullanıcı başına ek hız sınırı,
 *  - beklenen hatalar (geçersiz giriş, bulunamayan yazı, indirilemeyen görsel) ChatGPT'ye anlaşılır mesaj olarak döner;
 *    beklenmeyenler kayda geçer ve genel bir mesajla döner (iç ayrıntı sızmaz).
 */
abstract class SocialTool extends Tool
{
    /** Dakikada en fazla çağrı (null = yalnızca rota sınırı) */
    protected ?int $perMinute = null;

    abstract protected function run(Request $request): array;

    public function handle(Request $request): Response
    {
        $user = $request->user();
        $started = microtime(true);
        $context = ['tool' => $this->name(), 'user_id' => $user?->id, 'args' => self::redact($request->all())];

        if ($this->perMinute !== null) {
            $key = 'social-mcp:' . $this->name() . ':' . ($user?->id ?? 'guest');
            if (RateLimiter::tooManyAttempts($key, $this->perMinute)) {
                Log::channel('social')->warning('rate limited', $context);

                return Response::error('Too many requests for this tool. Try again in ' . RateLimiter::availableIn($key) . ' seconds.');
            }
            RateLimiter::hit($key, 60);
        }

        try {
            $result = $this->run($request);
            Log::channel('social')->info('ok', $context + ['ms' => (int) ((microtime(true) - $started) * 1000)]);

            return Response::json($result);
        } catch (ValidationException $e) {
            $message = 'Invalid input: ' . collect($e->errors())->flatten()->implode(' ');
        } catch (ModelNotFoundException) {
            $message = 'Article not found (it must exist and be published).';
        } catch (RuntimeException $e) {
            $message = $e->getMessage();
        } catch (Throwable $e) {
            Log::channel('social')->error('failed', $context + ['error' => $e::class . ': ' . $e->getMessage(), 'at' => $e->getFile() . ':' . $e->getLine()]);
            report($e);

            return Response::error('Internal error while running ' . $this->name() . '. It has been logged.');
        }

        Log::channel('social')->notice('rejected', $context + ['reason' => $message]);

        return Response::error($message);
    }

    /** Yayındaki yazıyı id ya da (herhangi bir dildeki) slug ile bulur */
    protected function article(mixed $idOrSlug): Blog
    {
        $value = trim((string) $idOrSlug);
        if ($value === '') {
            throw new RuntimeException('Give the article id or slug.');
        }
        $query = Articles::published();
        if (ctype_digit($value)) {
            return $query->findOrFail((int) $value);
        }

        // İngilizce slug ya da başka bir dildeki slug (sitedeki /tr/blog/... adresinden kopyalanmış olabilir)
        $found = (clone $query)->where('slug', $value)->first();
        if (!$found) {
            foreach (Blog::SLUG_LOCALES as $locale) {
                if ($found = (clone $query)->where("slugs->{$locale}", $value)->first()) {
                    break;
                }
            }
        }

        return $found ?? throw new ModelNotFoundException();
    }

    /** Günlüğe uzun / gizli veri yazılmaz (base64 görseller kısaltılır) */
    private static function redact(array $args): array
    {
        return collect($args)->map(fn ($v) => is_string($v) && strlen($v) > 300 ? '[' . strlen($v) . ' chars]' : $v)->all();
    }
}
