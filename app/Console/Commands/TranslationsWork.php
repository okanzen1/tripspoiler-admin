<?php

namespace App\Console\Commands;

use App\Services\Translation\ModelTranslator;
use App\Support\BulkTranslation;
use App\Support\GoogleThrottled;
use App\Support\Queues;
use App\Support\RecentTranslations;
use App\Support\TranslationQueue;
use App\Support\TranslationThrottle;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Çeviri sırasını (App\Support\TranslationQueue) işler. Zamanlayıcı her dakika çalıştırır; paylaşımlı sunucuyu yormasın
 * diye işi SINIRLI: en fazla --max-time saniye boyunca dil başlatır (varsayılan 40), tek süreç (withoutOverlapping),
 * istekler arası bekleme GoogleTranslator'da. Kayıt kayıt ilerler: bir kaydın dilleri bitmeden sıradakine geçmez;
 * süre dolunca kalan diller bir sonraki dakikaya kalır (satır sırada bekler, yeni iş açılmaz).
 *
 * Google "çok istek" derse (429/503) devre kesici açılır ve bu komut o süre boyunca hiç çalışmaz (TranslationThrottle).
 * Panelden tek kayda basılan "Çevir" (high sırası, queue:work) bekliyorsa önce o biter: bu komut o dakika boş geçer.
 */
class TranslationsWork extends Command
{
    protected $signature = 'translations:work {--max-time=40 : En fazla bu kadar saniye yeni dil başlatılır} {--limit=0 : En fazla bu kadar kayıt (0: sınırsız)}';

    protected $description = 'Çeviri sırasındaki kayıtları sınırlı sürede çevirir (zamanlayıcı her dakika)';

    public function handle(ModelTranslator $translator): int
    {
        if (!TranslationQueue::ready()) {
            return self::SUCCESS;
        }
        if (TranslationThrottle::open()) {
            $this->line(sprintf('Google bekletiyor: %d dk sonra devam.', (int) ceil(TranslationThrottle::remaining() / 60)));

            return self::SUCCESS;
        }
        if ($this->panelJobWaiting()) {
            $this->line('Panelden tek kayıt çevirisi bekliyor; önce o.');

            return self::SUCCESS;
        }

        $deadline = microtime(true) + max(1, (int) $this->option('max-time'));
        $limit = (int) $this->option('limit');
        $records = 0;
        $locales = 0;
        $result = 'sıra boş';

        while (microtime(true) < $deadline && (!$limit || $records < $limit)) {
            $row = TranslationQueue::reserve();
            if (!$row) {
                break;
            }
            [$state, $done] = $this->process($translator, $row, $deadline);
            $locales += $done;
            $records += $state === 'done' ? 1 : 0;
            if ($state === 'throttled') {
                $result = 'Google yavaşlattı, durduruldu';
                break;
            }
            if ($state === 'partial') {
                $result = 'süre doldu, kayıt bir sonraki dakikada sürer';
                break;
            }
            $result = 'sıra boş';
        }

        $left = DB::table('translation_queue')->where('status', 'pending')->count();
        $this->line("Çevrilen kayıt: {$records}, dil: {$locales}, sırada: {$left} ({$result})");

        return self::SUCCESS;
    }

    /**
     * Bir kaydı işler.
     *
     * @return array{0: 'done'|'partial'|'throttled'|'error'|'gave-up', 1: int}  durum, çevrilen dil sayısı
     */
    private function process(ModelTranslator $translator, object $row, float $deadline): array
    {
        $class = ModelTranslator::TYPES[$row->type] ?? null;
        $model = $class ? $class::find($row->record_id) : null;
        if (!$model) {
            TranslationQueue::complete($row); // kayıt silinmiş

            return ['done', 0];
        }
        // toplu sıradaki yönlendirilmiş (arşiv) blog yazısı çevrilmez
        if ($model instanceof \App\Models\Blog && (int) $row->priority === TranslationQueue::BULK && empty(json_decode((string) $row->forced_locales, true)) && $model->isRetired()) {
            TranslationQueue::complete($row);

            return ['done', 0];
        }

        $forced = json_decode((string) $row->forced_locales, true) ?: [];
        $targets = \App\Models\Language::targets()->pluck('code')->all();
        $forced = array_values(array_intersect($forced, $targets));
        // önce zorla çevrilecekler (elle "yeniden çevir"), sonra eksik / eskimiş olanlar; dil sırası sitenin sırası
        $pending = $translator->fullPending($model);
        $locales = array_values(array_filter($targets, fn ($l) => in_array($l, $forced, true) || in_array($l, $pending, true)));

        $done = 0;
        foreach ($locales as $i => $locale) {
            if ($i > 0 && microtime(true) >= $deadline) {
                TranslationQueue::release($row, $forced, 0, progress: true);

                return ['partial', $done];
            }
            try {
                $isForced = in_array($locale, $forced, true);
                $translator->translate($model, [$locale], null, $isForced);
                $forced = array_values(array_diff($forced, [$locale]));
                $done++;
                TranslationQueue::stat('locales');
                RecentTranslations::push($model, [$locale]);
            } catch (GoogleThrottled $e) {
                TranslationQueue::release($row, $forced, 0, progress: $done > 0);
                $this->warn($e->getMessage());

                return ['throttled', $done];
            } catch (Throwable $e) {
                report($e);
                $gaveUp = TranslationQueue::fail($row, $locale . ': ' . $e->getMessage(), $forced);
                $gaveUp && BulkTranslation::recordFailed();
                $this->warn("{$row->type}:{$row->record_id} {$locale}: " . $e->getMessage() . ($gaveUp ? ' (vazgeçildi)' : ''));

                return ['error', $done];
            }
        }

        // Çevrildi ama site hâlâ "tam değil" diyorsa (Google bir paragrafı İngilizce bıraktı…) sonsuza dek denenmesin
        $model->refresh();
        $still = $translator->fullPending($model);
        if ($still && $locales) {
            $issues = $translator->siteIssues($model);
            $reason = collect($still)->map(fn ($l) => $l . ': ' . ($issues[$l] ?? 'hâlâ eksik'))->take(4)->implode(' · ');
            TranslationQueue::giveUp($row, __('Çevrildi ama site tam saymıyor: :reason', ['reason' => $reason]), $translator->hash($model));
            TranslationQueue::stat('errors');
            BulkTranslation::recordFailed();

            return ['gave-up', $done];
        }

        TranslationQueue::complete($row);
        if ($done > 0) {
            TranslationQueue::stat('records');
            BulkTranslation::recordDone(); // sıra boşaldıysa başlatana "Toplu çeviri bitti"
        }

        return ['done', $done];
    }

    /** Panelden basılan tek kayıt çevirisi (TranslateLocale, high sırası) bekliyor mu: önce o çevrilsin */
    private function panelJobWaiting(): bool
    {
        return (bool) rescue(fn () => DB::table('jobs')->where('queue', Queues::HIGH)->whereNull('reserved_at')
            ->where('available_at', '<=', time())->exists(), false, false);
    }
}
