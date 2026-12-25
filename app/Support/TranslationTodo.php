<?php

namespace App\Support;

use App\Models\TranslationState;
use App\Services\Translation\ModelTranslator;
use Illuminate\Support\Collection;
use Throwable;

/**
 * "Çevirisi unutulanlar": İngilizcesi girilmiş ama bir ya da daha fazla dilde çevirisi eksik / eskimiş kayıtlar.
 * Panelde menüde, Yönetim kartlarında, sayfa satırlarında ve listelerde mor sayı olarak gösterilir; böylece
 * hangi içeriğin çevrilmediği iz sürerek bulunur. Kayıtlar ya da çeviriler değişince önbellek silinir (AppServiceProvider).
 */
class TranslationTodo
{
    private const CACHE = 'translation-todo';

    /** Listenin son hesaplandığı an (artımlı yenileme bundan sonra değişenlere bakar) */
    private const BUILT = 'translation-todo:built';

    /** Dil eklendi / değişti: bir sonraki yenileme baştan (bütün kayıtların durumu değişir) */
    private const FULL = 'translation-todo:full';

    /** Baştan hesaplama en geç bu kadar saniyede bir (artımlıda kaçan bir şey kalmasın) */
    public const FULL_EVERY = 86400;

    /** Menüdeki yerler → kayıt türleri */
    public const AREAS = [
        'activities' => ['activity'],
        'shop' => ['shop-product', 'shop-category', 'shop-seller'],
        'attractions' => ['attraction'],
        'blogs' => ['blog'],
        'city-guides' => ['city-guide', 'city-guide-section', 'city-guide-topic'],
        'faqs' => ['faq'],
        'campaigns' => ['campaign'],
        'announcements' => ['announcement'],
        'management' => ['page', 'hero', 'section', 'step', 'feature'],
    ];

    private static ?Collection $items = null;

    private static ?Collection $all = null;

    /** Hızlı arama dizinleri (27 bin kayıtta her satır için listeyi baştan taramak sayfaları saniyelerce yavaşlatıyordu) */
    private static ?Collection $queued = null;

    private static ?array $index = null;

    private static array $counts = [];

    /**
     * @return Collection<int, array{type: string, id: int, url: string, title: string, locales: int}>
     */
    public static function items(): Collection
    {
        // Çeviri sırasında olanlar eksik sayılmaz (queued() ile ayrıca gösterilir)
        return self::$items ??= self::all()->reject(fn ($item) => self::isQueued($item))->values();
    }

    /**
     * Listenin bir sayfaya düşen kısmı (x-admin.todo-list): types = kayıt türleri (aktivite / blog listesinde onların
     * SSS'leri de), under = yalnızca bu adreslerin altındakiler. "Tümünü sırayla çevir" de aynı kapsamı sunucuda hesaplar.
     *
     * @param  list<string>|null  $types
     * @param  string|list<string>|null  $under
     */
    public static function scope(Collection $items, ?array $types = null, string|array|null $under = null): Collection
    {
        $prefixes = collect((array) $under)->filter()->map(fn ($u) => rtrim($u, '/') . '/')->all();

        return $items
            ->when($types, fn ($c) => $c->filter(fn ($i) => in_array($i['type'], $types, true) || ($i['parent'] ?? null) && in_array(strtok($i['parent'], ':'), $types, true)))
            ->when($prefixes, fn ($c) => $c->filter(fn ($i) => \Illuminate\Support\Str::startsWith(rtrim(strtok($i['url'], '#?'), '/') . '/', $prefixes)))
            ->values();
    }

    /** Çevirisi eksik ama zaten çeviri sırasında bekleyen / şu an çevrilen kayıtlar */
    public static function queued(): Collection
    {
        return self::$queued ??= self::all()->filter(fn ($item) => self::isQueued($item))->values();
    }

    /** Sıradakiler dahil bütün eksikler */
    public static function all(): Collection
    {
        // Hazır değer okunur, sayfa hesaplama beklemez (App\Support\StaleCache; zamanlayıcı dakikada bir yeniler)
        return self::$all ??= collect(StaleCache::get(self::CACHE, fn () => self::safeBuild()));
    }

    private static function isQueued(array $item): bool
    {
        $keys = Queues::translationKeys();

        // SSS'ler kendi aktivitesi / blogu ile birlikte çevrilir
        return isset($keys[$item['type'] . ':' . $item['id']]) || (($item['parent'] ?? null) && isset($keys[$item['parent']]));
    }

    /** Kayıt değişti: liste arka planda yeniden hesaplanacak (panel:refresh-counters) */
    public static function forget(): void
    {
        self::$items = self::$all = self::$queued = self::$index = null;
        self::$counts = [];
        StaleCache::invalidate(self::CACHE);
    }

    /** Dil eklendi / silindi: bütün kayıtların durumu değişir, bir sonraki yenileme baştan hesaplar */
    public static function forgetAll(): void
    {
        rescue(fn () => \Illuminate\Support\Facades\Cache::forever(self::FULL, true), null, false);
        self::forget();
    }

    /**
     * Zamanlayıcıdan: eskimişse yeniden hesapla. 2026-12-25: eskiden her değişiklikte 27 bin kaydın HEPSİ baştan
     * taranıyordu; toplu çeviri her dakika kayıt kaydettiği için panel:refresh-counters dakikada bir tam tarama yapıyor,
     * sunucunun işlemcisini tek başına %100'e çıkarıyordu (Hostinger: 138% CPU). Artık yalnızca son hesaplamadan sonra
     * değişen kayıtlara bakılır (updated_at + çeviri durumu translated_at); baştan hesaplama günde bir, dil değişince
     * ya da --force ile.
     */
    public static function refresh(bool $force = false): bool
    {
        self::$items = self::$all = self::$queued = self::$index = null;
        self::$counts = [];
        $cache = \Illuminate\Support\Facades\Cache::store();
        $built = (int) rescue(fn () => $cache->get(self::BUILT, 0), 0, false);
        $started = now()->getTimestamp();

        $full = $force || !$built || $built < $started - self::FULL_EVERY || $cache->has(self::FULL) || !$cache->has(self::CACHE);
        if ($full) {
            $cache->forget(self::FULL);
            StaleCache::refresh(self::CACHE, fn () => self::safeBuild(), true);
            $cache->forever(self::BUILT, $started);

            return true;
        }

        $done = StaleCache::refresh(self::CACHE, function () use ($cache, $built) {
            try {
                return self::incremental((array) $cache->get(self::CACHE, []), $built);
            } catch (Throwable $e) {
                report($e);

                return self::safeBuild();
            }
        });
        if ($done) {
            $cache->forever(self::BUILT, $started);
        }

        return $done;
    }

    /**
     * Artımlı yenileme: listedeki eski değerler korunur, yalnızca $since'ten (biraz pay bırakarak) sonra değişen,
     * çevirisi kaydedilen ya da silinen kayıtlar yeniden hesaplanır.
     */
    public static function incremental(array $current, int $since): array
    {
        $translator = app(ModelTranslator::class);
        self::$retired = null;
        $from = now()->setTimestamp($since - 120); // saat farkı / aynı saniye payı
        $listed = collect($current)->groupBy('type');
        $touched = [];
        $fresh = [];

        foreach (ModelTranslator::TYPES as $type => $class) {
            $model = new $class;
            $ids = $model->usesTimestamps() ? $class::query()->where($model->getUpdatedAtColumn(), '>=', $from)->pluck($model->getKeyName())->all() : [];
            $ids = array_merge($ids, TranslationState::where('translatable_type', $model->getMorphClass())->where('translated_at', '>=', $from)->distinct()->pluck('translatable_id')->all());
            // listede olup silinen kayıtlar
            $inList = $listed->get($type, collect())->pluck('id')->unique()->values();
            foreach ($inList->chunk(1000) as $chunk) {
                $exists = $class::query()->whereIn($model->getKeyName(), $chunk->all())->pluck($model->getKeyName())->flip();
                foreach ($chunk as $id) {
                    if (!isset($exists[$id])) {
                        $touched[$type . ':' . $id] = true;
                    }
                }
            }
            foreach (array_chunk(array_values(array_unique($ids)), 500) as $chunk) {
                $states = TranslationState::where('translatable_type', $model->getMorphClass())->whereIn('translatable_id', $chunk)->get()->groupBy('translatable_id');
                foreach ($class::query()->whereIn($model->getKeyName(), $chunk)->get() as $record) {
                    $touched[$type . ':' . $record->getKey()] = true;
                    if ($item = self::itemFor($translator, $type, $record, $states->get($record->getKey(), collect()))) {
                        $fresh[] = $item;
                    }
                }
                foreach ($chunk as $id) {
                    $touched[$type . ':' . $id] = true; // bulunamadı = silindi
                }
            }
        }

        return collect($current)->reject(fn ($item) => isset($touched[$item['type'] . ':' . $item['id']]))
            ->concat($fresh)->values()->all();
    }

    private static function safeBuild(): array
    {
        try {
            return self::build();
        } catch (Throwable $e) {
            report($e);

            return [];
        }
    }

    public static function count(string ...$types): int
    {
        // aktivite / blog: kendi SSS'leri de sayılır
        return self::$counts[implode(',', $types)] ??= self::items()->filter(fn ($item) => in_array($item['type'], $types, true)
            || ($item['parent'] ?? null) && in_array(strtok($item['parent'], ':'), array_diff($types, ['faq']), true))->count();
    }

    public static function area(string $area): int
    {
        return self::count(...self::AREAS[$area] ?? []);
    }

    public static function total(): int
    {
        return self::items()->count();
    }

    /** Düzenleme adresi verilen adreslerden biriyle başlayan kayıt sayısı (ör. bir sayfanın tüm alt sayfaları) */
    public static function under(string ...$urls): int
    {
        $prefixes = array_filter(array_map(fn ($url) => rtrim(strtok($url, '#?'), '/'), $urls));

        return self::items()->filter(function ($item) use ($prefixes) {
            $url = rtrim(strtok($item['url'], '#?'), '/');
            foreach ($prefixes as $prefix) {
                if ($url === $prefix || str_starts_with($url, $prefix . '/')) {
                    return true;
                }
            }

            return false;
        })->count();
    }

    /** Bu kayıt (ya da SSS'leri) çeviri sırasında mı */
    public static function inQueue(string $type, int|string|null $id): bool
    {
        return $id !== null && isset(self::index()['queued'][$type . ':' . $id]);
    }

    public static function has(string $type, int|string|null $id): bool
    {
        return $id !== null && isset(self::index()['missing'][$type . ':' . $id]);
    }

    /** "tür:numara" → var; kaydın kendisi ya da SSS'leri (parent) eksikse kayıt da işaretlenir */
    private static function index(): array
    {
        if (self::$index === null) {
            $build = function (Collection $items) {
                $keys = [];
                foreach ($items as $item) {
                    $keys[$item['type'] . ':' . $item['id']] = true;
                    if ($item['parent'] ?? null) {
                        $keys[$item['parent']] = true;
                    }
                }

                return $keys;
            };
            self::$index = ['missing' => $build(self::items()), 'queued' => $build(self::queued())];
        }

        return self::$index;
    }

    /** Bu hesaplamada atlanan yönlendirilmiş (arşiv) blog yazıları: çevrilmeleri gerekmez (Blog::retired) */
    private static ?array $retired = null;

    private static function build(): array
    {
        $translator = app(ModelTranslator::class);
        $items = [];
        self::$retired = null;

        foreach (ModelTranslator::TYPES as $type => $class) {
            $states = TranslationState::where('translatable_type', (new $class)->getMorphClass())->get()->groupBy('translatable_id');
            foreach ($class::all() as $model) {
                if ($item = self::itemFor($translator, $type, $model, $states->get($model->getKey(), collect()))) {
                    $items[] = $item;
                }
            }
        }

        return $items;
    }

    /** Tek kaydın listedeki satırı; çevirisi tamsa null */
    private static function itemFor(ModelTranslator $translator, string $type, $model, Collection $states): ?array
    {
        // yönlendirilmiş (arşiv) blog yazısı ve SSS'leri çeviri listesine girmez
        $blogId = $type === 'blog' ? $model->getKey() : ($type === 'faq' ? $model->blog_id : null);
        if ($blogId && isset((self::$retired ??= \App\Models\Blog::retired())[$blogId])) {
            return null;
        }
        $status = $translator->status($model, $states->pluck('source_hash', 'locale'));
        $missing = array_keys(array_filter($status, fn ($state) => $state !== 'ok'));
        $pending = count($missing);
        if (!$pending) {
            return null;
        }
        try {
            $owner = ModelTranslator::owner($type, $model);
        } catch (Throwable) {
            return null; // düzenleme sayfası bulunamayan eski kayıt
        }
        // SSS bir aktiviteye / blog yazısına aitse o kaydın listesinde de görünsün
        $parent = $type === 'faq' ? match (true) {
            (bool) $model->activity_id => 'activity:' . $model->activity_id,
            (bool) $model->shop_product_id => 'shop-product:' . $model->shop_product_id,
            (bool) $model->blog_id => 'blog:' . $model->blog_id,
            // gezilecek yerin SSS'leri yerle birlikte çevrilir (ModelTranslator::children)
            (bool) $model->attraction_id => 'attraction:' . $model->attraction_id,
            default => null,
        } : null;

        return ['type' => $type, 'id' => $model->getKey(), 'url' => $owner['url'], 'title' => (string) $owner['title'], 'locales' => $pending, 'missing' => $missing, 'parent' => $parent];
    }
}
