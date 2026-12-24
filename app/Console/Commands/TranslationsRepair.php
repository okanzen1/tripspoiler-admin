<?php

namespace App\Console\Commands;

use App\Services\Translation\ModelTranslator;
use App\Support\Queues;
use App\Support\TranslationQueue;
use App\Support\TranslationThrottle;
use App\Support\TranslationTodo;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Çeviri sırasını onarır ve baştan kurar. Kaç kez çalıştırılırsa çalıştırılsın aynı sonucu verir (her kayıt sırada bir kez).
 *
 *  1. jobs tablosundaki eski çeviri işleri (TranslateModel, QueueTranslations; 2026-12-25'te 56.568 tekrarlı iş) yeni
 *     sıraya (translation_queue, kayıt başına tek satır) taşınır ve silinir. "Yeniden çevir" istekleri korunur.
 *  2. Eski "bu kayıt zaten sırada" kilitleri silinir.
 *  3. Sitenin kuralına göre (SiteCompleteness = sitedeki Translated::isComplete) çevirisi eksik / yarım / İngilizce kalmış
 *     her kayıt bir kez sıraya alınır (SSS'ler kaydıyla birlikte).
 *
 * --sweep: zamanlayıcının 10 dakikalık hafif taraması (hazır listeden; "olmadı" satırlarını yalnızca İngilizce değiştiyse döndürür).
 */
class TranslationsRepair extends Command
{
    protected $signature = 'translations:repair {--sweep : Hafif tarama (zamanlayıcı)}';

    protected $description = 'Çeviri sırasını onarır: tekrarlı işleri siler, çevirisi eksik her kaydı bir kez sıraya alır';

    public function handle(ModelTranslator $translator): int
    {
        if (!TranslationQueue::ready()) {
            $this->warn('Önce php artisan migrate --force çalıştır (translation_queue tablosu yok).');

            return self::FAILURE;
        }
        $sweep = (bool) $this->option('sweep');

        [$converted, $deletedJobs] = $this->convertLegacyJobs();
        $locks = DB::table('cache_locks')->where('key', 'like', '%laravel_unique_job%TranslateModel%')->delete();
        // sunucu süreci ölünce "işleniyor"da kalan satırlar
        $stale = DB::table('translation_queue')->whereNotNull('reserved_at')
            ->where('reserved_at', '<', now()->subMinutes(TranslationQueue::STALE_RESERVATION))->update(['reserved_at' => null]);

        $sweep ? TranslationTodo::refresh() : TranslationTodo::refresh(force: true);
        $items = TranslationTodo::all();
        // SSS kaydıyla birlikte çevrilir: kaydın anahtarı
        $keys = $items->map(fn ($item) => $item['parent'] ?? $item['type'] . ':' . $item['id'])->unique()->values()->all();
        $revived = TranslationQueue::reviveChanged(fn ($model) => $translator->hash($model));
        $queued = TranslationQueue::pushKeys($keys, TranslationQueue::BULK, revive: !$sweep);

        $status = TranslationQueue::status();
        if ($sweep) {
            $this->line("Tarama: eksik {$items->count()} kayıt, sırada {$status['pending']}, olmadı {$status['failed']}"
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
