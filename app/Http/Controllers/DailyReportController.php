<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\AffiliateClick;
use App\Models\ChannelPost;
use App\Models\PinterestPin;
use App\Models\SocialPost;
use App\Models\TumblrPost;
use App\Models\Visit;
use App\Services\Channels\Channels;
use App\Services\Pinterest;
use App\Services\Tumblr;
use App\Support\CronRuns;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Yönetim › Raporlar › Günlük rapor: seçilen günün (varsayılan dün) karnesi.
 * Görevler (cron) kontrol listesi, sosyal medya paylaşımları, ekibin panelde yaptıkları, hatalar.
 */
class DailyReportController extends Controller
{
    public function index(Request $request)
    {
        $request->validate(['tarih' => ['nullable', 'date_format:Y-m-d']]);
        $day = $request->filled('tarih') ? Carbon::parse($request->string('tarih'))->startOfDay() : now()->subDay()->startOfDay();
        if ($day->isFuture()) {
            $day = now()->startOfDay();
        }
        $range = [$day->copy()->startOfDay(), $day->copy()->endOfDay()];

        $firstDate = DB::table('cron_runs')->min('date');
        // Görev kaydı başlamadan önceki günler için kontrol listesi yok (hepsi "çalışmadı" görünmesin)
        $tasks = $firstDate && $day->toDateString() >= $firstDate ? $this->tasks($day) : collect();
        $channels = $this->channels($range);
        $team = $this->team($range);
        $failedJobs = DB::table('failed_jobs')->whereBetween('failed_at', $range)->latest('id')->limit(50)->get()
            ->map(fn ($j) => ['at' => Carbon::parse($j->failed_at), 'name' => class_basename(json_decode($j->payload, true)['displayName'] ?? '?'), 'error' => Str::limit(preg_replace('/ in \/.*$/', '', trim(strtok($j->exception, "\n"))), 250)]);

        return view('admin.reports.daily', [
            'day' => $day,
            'prev' => $day->copy()->subDay(),
            'next' => $day->isToday() ? null : $day->copy()->addDay(),
            'tasks' => $tasks,
            'tasksSince' => $firstDate ? Carbon::parse($firstDate) : null,
            'channels' => $channels,
            'team' => $team,
            'failedJobs' => $failedJobs,
            'visits' => Visit::human()->whereBetween('created_at', $range)->count(),
            'visitors' => Visit::human()->whereBetween('created_at', $range)->distinct()->count(DB::raw('COALESCE(ip_hash, visitor_id)')),
            'clicks' => AffiliateClick::human()->whereBetween('created_at', $range)->count(),
            'clickTypes' => AffiliateClick::countByType(AffiliateClick::human()->whereBetween('created_at', $range)),
            // Otel tıklamalarında önde giden şehir ve otel sitesi
            'hotelClicks' => AffiliateClick::hotelCounts(AffiliateClick::human()->whereBetween('created_at', $range)),
            // Yapay zekâ: botların okuduğu sayfa ve asistanlardan gelen kişiler (App\Services\AiVisibility)
            'ai' => \App\Services\AiVisibility::day($day),
            // Gömülü araçlar: o gün ilk kez görülen siteler ve görüntüleme (App\Services\EmbedUsageStats)
            'embeds' => \App\Services\EmbedUsageStats::day($day),
            // Robotlar: Googlebot isteği ve en çok okuyan yapay zekâ botu; trafiğe eklenmez (App\Services\BotTrafficStats)
            'bots' => \App\Services\BotTrafficStats::day($day),
            'failedLogins' => ActivityLog::where('action', 'login_failed')->whereBetween('created_at', $range)->count(),
            'translation' => $this->translation($range),
        ]);
    }

    /**
     * Çeviri: o gün kaç kayıt / dil çevrildi (translation_stats), şu an sırada kaç kayıt, sıra durmuş mu.
     *
     * @return array{records: int, locales: int, errors: int, throttled: int, pending: int, failed: int, rate: float, eta_hours: ?float, stalled: bool}|null
     */
    private function translation(array $range): ?array
    {
        if (!\App\Support\TranslationQueue::ready()) {
            return null;
        }
        $day = DB::table('translation_stats')->whereBetween('hour', $range)
            ->selectRaw('COALESCE(SUM(records),0) records, COALESCE(SUM(locales),0) locales, COALESCE(SUM(errors),0) errors, COALESCE(SUM(throttled),0) throttled')->first();
        $now = \App\Support\TranslationQueue::status();

        return [
            'records' => (int) $day->records, 'locales' => (int) $day->locales, 'errors' => (int) $day->errors, 'throttled' => (int) $day->throttled,
            'pending' => $now['pending'], 'failed' => $now['failed'], 'rate' => $now['rate'], 'eta_hours' => $now['eta_hours'], 'stalled' => $now['stalled'],
        ];
    }

    /** Kontrol listesi: zamanlayıcıdaki her görev o gün kaç kez çalışmalıydı, kaç kez çalıştı */
    private function tasks(Carbon $day)
    {
        $runs = DB::table('cron_runs')->where('date', $day->toDateString())->get()->keyBy('task');
        $schedule = CronRuns::schedule();
        $order = array_flip(array_keys(CronRuns::LABELS));
        // Kaydın başladığı gün: beklenen sayı ilk kayıt saatinden itibaren hesaplanır
        $firstDate = DB::table('cron_runs')->min('date');
        $from = $firstDate === $day->toDateString() ? DB::table('cron_runs')->where('date', $firstDate)->min('first_at') : null;
        $from = $from ? Carbon::parse($from) : null;

        return collect(array_unique([...array_keys($schedule), ...$runs->keys()]))
            ->map(function (string $task) use ($runs, $schedule, $day, $from) {
                $row = $runs->get($task);
                $expected = isset($schedule[$task]) ? CronRuns::expected($schedule[$task]['expression'], $schedule[$task]['timezone'], $day, $from) : null;
                $done = (int) ($row->runs ?? 0) + (int) ($row->skipped ?? 0);
                $failed = (int) ($row->failed ?? 0);
                $status = match (true) {
                    $expected === 0 && !$row => 'idle',
                    $failed > 0 => 'error',
                    $done === 0 => 'missing',
                    // Uzun süren görev bir sonrakini atlatabilir; birkaç eksik normal
                    $expected !== null && $done < $expected - max(1, (int) floor($expected * 0.05)) => 'partial',
                    // Komut "başarılı" bitti ama çıktısında hata yazıyor (ör. IndexNow 429)
                    (bool) preg_match('/hatası|error|exception/iu', (string) ($row->last_output ?? '')) => 'warn',
                    default => 'ok',
                };

                return [
                    'task' => $task,
                    'label' => CronRuns::label($task),
                    'hint' => CronRuns::hint($task),
                    'expected' => $expected,
                    'runs' => (int) ($row->runs ?? 0),
                    'skipped' => (int) ($row->skipped ?? 0),
                    'failed' => $failed,
                    'last_at' => $row?->last_at ? Carbon::parse($row->last_at) : null,
                    'last_ms' => $row->last_ms ?? null,
                    'output' => $row->last_output ?? null,
                    'error' => $row->last_error ?? null,
                    'status' => $status,
                ];
            })
            ->reject(fn ($t) => $t['status'] === 'idle')
            ->sortBy(fn ($t) => [['error' => 0, 'missing' => 1, 'partial' => 2, 'warn' => 3, 'ok' => 4][$t['status']], $order[$t['task']] ?? 999])
            ->values();
    }

    /** Sosyal medya: kanal başına o gün giden / hata veren paylaşımlar ve günlük hedef */
    private function channels(array $range)
    {
        $item = fn ($post, ?string $url) => [
            'title' => $post->title() ?? __('(silinmiş)'),
            'kind' => $post->activity_id ? __('Aktivite') : __('Blog'),
            'url' => $url,
            'error' => $post->error,
            'manual' => (bool) $post->manual,
            'at' => $post->created_at,
        ];
        $list = [];

        $pins = PinterestPin::with(['blog', 'activity', 'attraction'])->whereBetween('created_at', $range)->orderBy('id')->get();
        $list[] = [
            'key' => 'pinterest', 'name' => 'Pinterest', 'url' => route('pinterest.index'),
            'connected' => Pinterest::connected(), 'enabled' => Pinterest::enabled(), 'target' => Pinterest::daily(),
            'items' => $pins->map(fn ($p) => ['kind' => $p->kind()] + $item($p, $p->url())),
        ];

        $tumblr = TumblrPost::with(['blog', 'activity'])->whereBetween('created_at', $range)->orderBy('id')->get();
        $list[] = [
            'key' => 'tumblr', 'name' => 'Tumblr', 'url' => route('tumblr.index'),
            'connected' => Tumblr::connected(), 'enabled' => Tumblr::enabled(), 'target' => Tumblr::daily() + Tumblr::dailyActivities(),
            'items' => $tumblr->map(fn ($p) => $item($p, $p->url())),
        ];

        $posts = ChannelPost::with(['blog', 'activity'])->whereBetween('created_at', $range)->orderBy('id')->get()->groupBy('channel');
        foreach (Channels::all() as $key => $channel) {
            $list[] = [
                'key' => $key, 'name' => $channel->name(), 'url' => route('channels.index', $key),
                'connected' => $channel->connected(), 'enabled' => $channel->enabled(), 'target' => $channel->daily() + $channel->dailyActivities(),
                'items' => ($posts[$key] ?? collect())->map(fn ($p) => $item($p, Channels::ALL[$key]::safeUrl($p->url))),
            ];
        }

        // Instagram / TikTok: planlı paylaşımlar (hedef yok; ne planlandıysa)
        $social = SocialPost::with('blog')->where(fn ($q) => $q->whereBetween('published_at', $range)
            ->orWhere(fn ($q) => $q->where('status', 'failed')->whereBetween('updated_at', $range)))->orderBy('id')->get()->groupBy('platform');
        foreach (['instagram' => 'Instagram', 'tiktok' => 'TikTok'] as $key => $name) {
            $list[] = [
                'key' => $key, 'name' => $name, 'url' => route('social-media.index'),
                'connected' => \App\Services\Social\SocialPublisher::connected($key), 'enabled' => true, 'target' => null,
                'items' => ($social[$key] ?? collect())->map(fn ($p) => [
                    'title' => $p->blog?->getTranslation('title', 'en', false) ?? Str::limit((string) $p->caption, 80),
                    'kind' => __('Paylaşım'), 'url' => \App\Services\Channels\Channel::safeUrl($p->post_url),
                    'error' => $p->status === 'failed' ? ($p->error ?: __('Gönderilemedi')) : null, 'manual' => false, 'at' => $p->published_at ?? $p->updated_at,
                ]),
            ];
        }

        // Kanalın ilk paylaşımı: o günden sonra kurulan kanal "çalışmadı" değil "henüz başlamamıştı" sayılır
        $first = [
            'pinterest' => PinterestPin::min('created_at'),
            'tumblr' => TumblrPost::min('created_at'),
            ...ChannelPost::groupBy('channel')->selectRaw('channel, MIN(created_at) AS first')->pluck('first', 'channel')->all(),
            ...SocialPost::whereNotNull('published_at')->groupBy('platform')->selectRaw('platform, MIN(published_at) AS first')->pluck('first', 'platform')->all(),
        ];
        [$start, $end] = $range;
        $isToday = $start->isToday();

        return collect($list)->map(function ($c) use ($first, $end, $isToday) {
            $sent = $c['items']->whereNull('error')->count();
            $errors = $c['items']->whereNotNull('error')->count();
            $firstAt = isset($first[$c['key']]) ? Carbon::parse($first[$c['key']]) : null;
            $lastError = $c['items']->whereNotNull('error')->last()['error'] ?? null;
            $c['sent'] = $sent;
            $c['errors'] = $errors;
            $c['status'] = match (true) {
                !$c['connected'] => 'off',
                !$c['enabled'] => 'paused',
                $errors > 0 && $sent === 0 => 'error',
                !$isToday && $sent === 0 && (!$firstAt || $firstAt->gt($end)) => 'notyet',
                $c['target'] === null => $sent ? 'ok' : 'none',
                $c['target'] > 0 && $sent === 0 => 'missing',
                $c['target'] > 0 && $sent < $c['target'] => 'partial',
                default => $errors ? 'warn' : 'ok',
            };
            $c['reason'] = match ($c['status']) {
                'off' => __('Hesap bağlı değil; bağlanınca gönderim başlar.'),
                'paused' => __('Otomatik gönderim panelden kapatılmış.'),
                'notyet' => $firstAt ? __('Bu kanal o gün henüz başlamamıştı (ilk paylaşımı :date).', ['date' => $firstAt->translatedFormat('j F H:i')]) : __('Bu kanal o gün henüz başlamamıştı; şimdiye kadar hiç paylaşım yapmadı.'),
                'error' => __('Gönderimler hata verdi: :e', ['e' => Str::limit((string) $lastError, 160)]),
                'warn' => __('Bazı gönderimler hata verdi: :e', ['e' => Str::limit((string) $lastError, 160)]),
                'missing' => $isToday ? __('Gün bitmedi; paylaşımlar gün içine yayılır (saat başı).') : __('Kanal açık ama hiçbir şey gitmedi: sırada gönderilecek yazı kalmamış olabilir ya da görev çalışmamış (1. bölüme bak).'),
                'partial' => $isToday ? __('Gün bitmedi; kalanlar gün içinde gider.') : ($c['key'] === 'misskey' ? __('Hedefin altında: Misskey\'e yalnızca Japonca çevirisi olanlar gider.') : __('Hedefin altında: sırada yeterli yazı kalmamış olabilir.')),
                'none' => __('O gün planlı paylaşım yoktu.'),
                default => null,
            };
            // Pinterest uyarısıyla (hız sınırı / spam) sıra bekliyorsa sebebi o
            if ($c['key'] === 'pinterest' && $isToday && ($until = Pinterest::pausedUntil()) && in_array($c['status'], ['missing', 'partial', 'warn', 'error'], true)) {
                $c['reason'] = __('Pinterest uyardı; sıra :date saatine kadar bekliyor: :e', ['date' => $until->format('H:i'), 'e' => Str::limit((string) Pinterest::pauseReason(), 160)]);
            }

            return $c;
        });
    }

    /** Ekip: panelde kim ne yaptı (giriş/çıkış ayrı sayılır) */
    private function team(array $range)
    {
        $logs = ActivityLog::whereBetween('created_at', $range)->whereNot('action', 'login_failed')->orderBy('created_at')->get();

        return $logs->groupBy(fn ($l) => $l->user_name ?: __('Sistem'))->map(function ($rows, $name) {
            $work = $rows->whereNotIn('action', ['login', 'logout']);

            return [
                'name' => $name,
                'logins' => $rows->where('action', 'login')->count(),
                'first' => $rows->first()->created_at,
                'last' => $rows->last()->created_at,
                'total' => $work->count(),
                'actions' => $work->countBy('action'),
                'types' => $work->countBy('subject_type')->sortDesc(),
                'items' => $work->reverse()->take(300)->values(),
            ];
        })->sortByDesc('total')->values();
    }
}
