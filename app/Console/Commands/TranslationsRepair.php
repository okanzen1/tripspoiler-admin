<?php

namespace App\Console\Commands;

use App\Services\Translation\ModelTranslator;
use App\Support\Queues;
use App\Support\TranslationQueue;
use App\Support\TranslationThrottle;
use App\Support\TranslationTodo;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use App\Models\TranslationState;

/**
 * Çeviri sırasını onarır ve baştan kurar. Kaç kez çalıştırılırsa çalıştırılsın aynı sonucu verir (her kayıt sırada bir kez).
 *
 *  1. jobs tablosundaki eski çeviri işleri (TranslateModel, QueueTranslations; 2026-12-25'te 56.568 tekrarlı iş) yeni
 *     sıraya (translation_queue, kayıt başına tek satır) taşınır ve silinir. "Yeniden çevir" istekleri korunur.
 *  2. Eski "bu kayıt zaten sırada" kilitleri silinir.
 *  3. Sitenin kuralına göre (SiteCompleteness = sitedeki Translated::isComplete) çevirisi eksik / yarım / İngilizce kalmış
 *     her kayıt bir kez sıraya alınır (SSS'ler kaydıyla birlikte).
 *
 * --sweep: zamanlayıcının hafif taraması (hazır listeden; "olmadı" satırlarını yalnızca İngilizce değiştiyse döndürür).
 *   2026-12-25: ARTIMLI — yalnızca son taramadan sonra değişen kayıtlar (updated_at / çeviri durumu translated_at).
 *   Eskiden 10 dakikada bir bütün listeyi ve 2.000 "olmadı" satırını baştan tarıyordu (Hostinger: 123% CPU).
 * Günde bir (gece 04:20 taraması) bütün kayıtlar baştan (artımlıda kaçan bir şey kalmasın); gece atlandıysa son tam
 *   tarama 26 saati geçince ilk taramada. --sweep --full: hemen tam tarama.
 * Elle (seçeneksiz) çalıştırma eskisi gibi: her şey baştan.
 */
class TranslationsRepair extends Command
{
    protected $signature = 'translations:repair {--sweep : Hafif, artımlı tarama (zamanlayıcı)} {--full : --sweep ile: bütün kayıtlar baştan (günde bir)}';

    /** Son tarama / son tam tarama anı (artımlı tarama bundan sonra değişenlere bakar) */
    public const LAST_SWEEP = 'translations:sweep:last';

    public const LAST_FULL = 'translations:sweep:full';

    /** Tam taramanın sessiz saati (gece 04:20) */
    public const FULL_HOUR = 4;

    protected $description = 'Çeviri sırasını onarır: tekrarlı işleri siler, çevirisi eksik her kaydı bir kez sıraya alır';

    public function handle(ModelTranslator $translator): int
    {
        if (!TranslationQueue::ready()) {
            $this->warn('Önce php artisan migrate --force çalıştır (translation_queue tablosu yok).');

            return self::FAILURE;
        }
        $sweep = (bool) $this->option('sweep');
        $started = now()->getTimestamp();
        $lastSweep = (int) Cache::get(self::LAST_SWEEP, 0);
        $lastFull = (int) Cache::get(self::LAST_FULL, 0);
        // Artımlı: zamanlayıcının taramasında. Tam tarama günde bir: sessiz saatte (04:xx) son tam tarama 12 saatten
        // eskiyse ya da (gece atlandıysa) 26 saatten eskiyse
        $hour = (int) now()->format('G');
        $fullDue = !$lastFull || $lastFull < $started - 26 * 3600 || ($hour === self::FULL_HOUR && $lastFull < $started - 12 * 3600);
        $incremental = $sweep && !$this->option('full') && $lastSweep && !$fullDue;

        if ($incremental) {
            $changed = self::changedSince($lastSweep);
            $stale = DB::table('translation_queue')->whereNotNull('reserved_at')
                ->where('reserved_at', '<', now()->subMinutes(TranslationQueue::STALE_RESERVATION))->update(['reserved_at' => null]);
            // hazır liste (panel:refresh-counters artımlı yeniler); yalnızca değişen kayıtlar ve onların SSS'leri
            $keys = TranslationTodo::all()
                ->filter(fn ($item) => isset($changed[$item['type'] . ':' . $item['id']]) || (($item['parent'] ?? null) && isset($changed[$item['parent']])))
                ->map(fn ($item) => $item['parent'] ?? $item['type'] . ':' . $item['id'])->unique()->values()->all();
            $revived = TranslationQueue::reviveChanged(fn ($model) => $translator->hash($model), $changed);
            $queued = $keys ? TranslationQueue::pushKeys($keys, TranslationQueue::BULK, revive: false) : 0;
            Cache::forever(self::LAST_SWEEP, $started);
            $status = TranslationQueue::status();
            $this->line('Artımlı tarama: değişen ' . count($changed) . " kayıt, sıraya {$queued}, tekrar {$revived}, yarıda kalan {$stale}; sırada {$status['pending']}, olmadı {$status['failed']}");

            return self::SUCCESS;
        }

        [$converted, $deletedJobs] = $this->convertLegacyJobs();
        $locks = DB::table('cache_locks')->where('key', 'like', '%laravel_unique_job%TranslateModel%')->delete();
        // sunucu süreci ölünce "işleniyor"da kalan satırlar
        $stale = DB::table('translation_queue')->whereNotNull('reserved_at')
            ->where('reserved_at', '<', now()->subMinutes(TranslationQueue::STALE_RESERVATION))->update(['reserved_at' => null]);

        // tam tarama: liste de baştan hesaplanır (günde bir)
        TranslationTodo::refresh(force: true);
        $items = TranslationTodo::all();
        // SSS kaydıyla birlikte çevrilir: kaydın anahtarı
        $keys = $items->map(fn ($item) => $item['parent'] ?? $item['type'] . ':' . $item['id'])->unique()->values()->all();
        $revived = TranslationQueue::reviveChanged(fn ($model) => $translator->hash($model));
        $queued = TranslationQueue::pushKeys($keys, TranslationQueue::BULK, revive: !$sweep);
        Cache::forever(self::LAST_SWEEP, $started);
        Cache::forever(self::LAST_FULL, $started);

        $status = TranslationQueue::status();
        if ($sweep) {
            $this->line("Tam tarama: eksik {$items->count()} kayıt, sırada {$status['pending']}, olmadı {$status['failed']}"
                . ($deletedJobs ? ", eski iş silindi {$deletedJobs}" : ''));

            return self::SUCCESS;
        }

        $this->line("Silinen eski / tekrarlı çeviri işi: {$deletedJobs} (yeni sıraya taşınan kayıt: {$converted})");
        $this->line("Silinen eski kilit: {$locks}, yarıda kalmış satır: {$stale}, tekrar denenecek: {$revived}");
        $this->line("Çevirisi eksik / yarım kayıt: {$items->count()} → sıraya alınan kayıt (SSS'ler kaydıyla): {$queued}");
        $this->info("Sırada: {$status['pending']} kayıt · olmadı: {$status['failed']} · son 24 saatte çevrilen: {$status['last24']}");
        foreach ($status['by_type'] as $type => $n) {
            $this->line("  {$type}: {$n}");
        }
        if (TranslationThrottle::open()) {
            $this->warn('Google şu an bekletiyor: ' . (int) ceil(TranslationThrottle::remaining() / 60) . ' dk sonra devam eder.');
        }
        $this->line($status['eta_hours'] !== null
            ? "Tahmini bitiş: ~{$status['eta_hours']} saat (son saatlerin hızıyla: saatte {$status['rate']} kayıt)"
            : 'Tahmini bitiş: henüz hız ölçülmedi (ilk saatten sonra panelde görünür; tahmini saatte ~60–80 kayıt)');

        return self::SUCCESS;
    }

    /**
     * Son taramadan sonra değişen (kaydedilen ya da çevirisi kaydedilen) kayıtlar: ["blog:12" => true, …]
     *
     * @return array<string, true>
     */
    public static function changedSince(int $since): array
    {
        $from = now()->setTimestamp($since - 120); // aynı saniye / saat farkı payı
        $changed = [];
        foreach (ModelTranslator::TYPES as $type => $class) {
            $model = new $class;
            $ids = $model->usesTimestamps() ? $class::query()->where($model->getUpdatedAtColumn(), '>=', $from)->pluck($model->getKeyName())->all() : [];
            $ids = array_merge($ids, TranslationState::where('translatable_type', $model->getMorphClass())->where('translated_at', '>=', $from)->distinct()->pluck('translatable_id')->all());
            foreach ($ids as $id) {
                $changed[$type . ':' . $id] = true;
            }
        }

        return $changed;
    }

    /**
     * jobs tablosundaki eski çeviri işlerini yeni sıraya taşır. Çalışmakta olan (reserved) işe dokunulmaz.
     *
     * @return array{0: int, 1: int}  taşınan kayıt, silinen iş
     */
    private function convertLegacyJobs(): array
    {
        $types = array_flip(array_map('class_basename', ModelTranslator::TYPES)); // Blog => blog
        $deleted = 0;
        $keys = [];
        $lastId = 0;

        do {
            $rows = DB::table('jobs')->where('id', '>', $lastId)->whereNull('reserved_at')
                ->where(fn ($q) => $q->where('payload', 'like', '%TranslateModel%')->orWhere('payload', 'like', '%QueueTranslations%'))
                ->orderBy('id')->limit(1000)->get(['id', 'queue', 'payload']);
            foreach ($rows as $row) {
                $lastId = $row->id;
                $command = (string) (json_decode($row->payload, true)['data']['command'] ?? '');
                $priority = match ($row->queue) {
                    Queues::HIGH => TranslationQueue::HIGH,
                    Queues::DEFAULT => TranslationQueue::DEFAULT,
                    default => TranslationQueue::BULK,
                };
                if (str_contains($command, 'QueueTranslations')) {
                    preg_match_all('/s:\d+:"([a-z-]+:\d+)"/', $command, $found);
                    foreach ($found[1] as $key) {
                        $keys[$priority][$key] = true;
                    }
                } elseif (preg_match('/"class";s:\d+:"App\\\\Models\\\\(\w+)";s:2:"id";i:(\d+);/', $command, $m) && isset($types[$m[1]])) {
                    $key = $types[$m[1]] . ':' . $m[2];
                    $forced = str_contains($command, 's:5:"force";b:1;') && preg_match('/s:7:"locales";a:\d+:\{(.*?)\}/', $command, $l)
                        && preg_match_all('/s:\d+:"([a-z]{2,3})"/', $l[1], $codes) ? $codes[1] : null;
                    if ($forced) {
                        [$type, $id] = explode(':', $key);
                        TranslationQueue::pushKey($type, (int) $id, $priority, $forced);
                    } else {
                        $keys[$priority][$key] = true;
                    }
                }
            }
            if ($rows->isNotEmpty()) {
                $deleted += DB::table('jobs')->whereIn('id', $rows->pluck('id'))->whereNull('reserved_at')->delete();
            }
        } while ($rows->count() === 1000);

        $converted = 0;
        ksort($keys);
        foreach ($keys as $priority => $list) {
            $converted += TranslationQueue::pushKeys(array_keys($list), $priority, revive: false);
        }

        return [$converted, $deleted];
    }
}
