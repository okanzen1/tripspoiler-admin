<?php

namespace App\Services;

use App\Models\AffiliateClick;
use App\Models\Visit;
use App\Support\AiAssistants;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Analitik › Yapay zekâ: ChatGPT, Claude, Perplexity, Gemini… siteyle nasıl ilgileniyor.
 *  - Tarayıcılar: hangi bot kaç sayfa okudu, en çok okunan sayfalar (ai_crawler_hits; site günlük toplam yazar)
 *  - Gönderilen ziyaretçiler: asistandaki bağlantıya tıklayıp gelenler ve partner tıklamaları (visits + affiliate_clicks)
 */
class AiVisibility
{
    public const RANGES = [1 => 'Bugün', 7 => 'Son 7 gün', 30 => 'Son 30 gün', 90 => 'Son 90 gün'];

    /** Tarayıcı kayıtları bu kadar gün saklanır (routes/console.php her gece siler) */
    public const KEEP_DAYS = 180;

    public readonly CarbonImmutable $start;

    public readonly CarbonImmutable $end;

    public function __construct(public readonly int $days)
    {
        $this->end = CarbonImmutable::now(Analytics::TIMEZONE)->endOfDay();
        $this->start = $this->end->subDays($days - 1)->startOfDay();
    }

    /** Tablo var mı (panelde migrate yapılınca gelir) */
    public static function ready(): bool
    {
        return once(fn () => Schema::hasTable('ai_crawler_hits'));
    }

    private function hits()
    {
        return DB::table('ai_crawler_hits')->whereBetween('date', [$this->start->toDateString(), $this->end->toDateString()]);
    }

    /** Bot başına: okunan sayfa sayısı (istek), farklı adres, son görülme; en çok okuyan önce */
    public function bots(): Collection
    {
        if (!self::ready()) {
            return collect();
        }

        return $this->hits()->selectRaw('bot, SUM(hits) as hits, COUNT(DISTINCT path) as pages, MAX(last_at) as last_at')
            ->groupBy('bot')->orderByDesc('hits')->get()
            ->map(function ($row) {
                [$company, $kind] = AiAssistants::bot($row->bot);

                return (object) ['bot' => $row->bot, 'company' => $company, 'kind' => $kind, 'hits' => (int) $row->hits,
                    'pages' => (int) $row->pages, 'last_at' => $row->last_at ? CarbonImmutable::parse($row->last_at) : null];
            });
    }

    /** Gün gün toplam okuma (grafik): [tarih => [tür => sayı]] */
    public function daily(): Collection
    {
        $rows = self::ready()
            ? $this->hits()->selectRaw('date, bot, SUM(hits) as hits')->groupBy('date', 'bot')->get()
            : collect();
        $byDay = $rows->groupBy(fn ($r) => (string) $r->date);

        return collect(range(0, $this->days - 1))->map(function ($i) use ($byDay) {
            $day = $this->start->addDays($i);
            $kinds = ['user' => 0, 'search' => 0, 'train' => 0];
            foreach ($byDay->get($day->toDateString(), []) as $row) {
                $kinds[AiAssistants::bot($row->bot)[1]] += (int) $row->hits;
            }

            return (object) ['day' => $day, 'kinds' => $kinds, 'total' => array_sum($kinds)];
        });
    }

    /** En çok okunan sayfalar: toplam okuma ve hangi botlar */
    public function topPages(int $limit = 25): Collection
    {
        if (!self::ready()) {
            return collect();
        }
        $top = $this->hits()->selectRaw('path, SUM(hits) as hits, MAX(last_at) as last_at')->groupBy('path')
            ->orderByDesc('hits')->limit($limit)->get();
        if ($top->isEmpty()) {
            return collect();
        }
        $bots = $this->hits()->whereIn('path', $top->pluck('path'))->selectRaw('path, bot, SUM(hits) as hits')
            ->groupBy('path', 'bot')->get()->groupBy('path');

        return $top->map(fn ($row) => (object) [
            'path' => $row->path,
            'hits' => (int) $row->hits,
            'last_at' => $row->last_at ? CarbonImmutable::parse($row->last_at) : null,
            'bots' => ($bots[$row->path] ?? collect())->sortByDesc('hits')->map(fn ($b) => (object) ['bot' => $b->bot, 'hits' => (int) $b->hits])->values(),
        ]);
    }

    /** Toplamlar: okuma, farklı sayfa, bot sayısı */
    public function totals(): array
    {
        if (!self::ready()) {
            return ['hits' => 0, 'pages' => 0, 'user' => 0];
        }
        $row = $this->hits()->selectRaw('SUM(hits) as hits, COUNT(DISTINCT path) as pages')->first();
        $userBots = array_keys(array_filter(AiAssistants::BOTS, fn ($b) => $b[1] === 'user'));

        return [
            'hits' => (int) ($row->hits ?? 0),
            'pages' => (int) ($row->pages ?? 0),
            'user' => (int) $this->hits()->whereIn('bot', $userBots)->sum('hits'),
        ];
    }

    /**
     * Asistanlardan gelen ziyaretçiler (oturumun giriş sayfası asistandan): asistan başına kişi, oturum ve
     * bu kişilerin dönemdeki partner tıklamaları. Son gelenler listesi de döner.
     *
     * @return array{assistants: Collection, recent: Collection, visitors: int, clicks: int}
     */
    public function referrals(int $recent = 30): array
    {
        $range = [$this->start->format('Y-m-d H:i:s'), $this->end->format('Y-m-d H:i:s')];
        $landings = AiAssistants::scope(Visit::query()->human()->whereBetween('created_at', $range))
            ->selectRaw('id, COALESCE(ip_hash, visitor_id) as who, session_id, path, referrer_host, utm_source, country, device, created_at')
            ->orderByDesc('id')->limit(5000)->get();
        $landings->each(fn ($v) => $v->assistant = AiAssistants::forVisit($v) ?? 'Diğer');

        $whos = $landings->pluck('who')->unique()->values();
        $clicks = $whos->isEmpty() ? collect() : AffiliateClick::query()->whereBetween('created_at', $range)
            ->whereIn(DB::raw('COALESCE(ip_hash, visitor_id)'), $whos)
            ->selectRaw('COALESCE(ip_hash, visitor_id) as who, COUNT(*) as total')->groupBy('who')->pluck('total', 'who');

        // kişi birden çok asistandan geldiyse tıklamaları ilk geldiği asistana yazılır (iki kez sayılmaz)
        $owner = $landings->sortBy('id')->unique('who')->pluck('assistant', 'who');
        $assistants = $landings->groupBy('assistant')->map(fn ($rows, $name) => (object) [
            'name' => $name,
            'visitors' => $rows->pluck('who')->unique()->count(),
            'sessions' => $rows->pluck('session_id')->unique()->count(),
            'clicks' => (int) $owner->filter(fn ($a) => $a === $name)->keys()->sum(fn ($who) => $clicks[$who] ?? 0),
        ])->sortByDesc('visitors')->values();

        return [
            'assistants' => $assistants,
            'recent' => $landings->unique('session_id')->take($recent)->map(function ($v) use ($clicks) {
                $v->clicks = (int) ($clicks[$v->who] ?? 0);
                $v->created_at = CarbonImmutable::parse($v->created_at);

                return $v;
            })->values(),
            'visitors' => $whos->count(),
            'clicks' => (int) $clicks->sum(),
        ];
    }

    /** Günlük rapor için tek gün: tarayıcı okuması (tür tür) ve asistanlardan gelen kişi / partner tıklaması */
    public static function day(\DateTimeInterface $day): array
    {
        $date = CarbonImmutable::instance($day)->toDateString();
        $kinds = ['user' => 0, 'search' => 0, 'train' => 0];
        $bots = collect();
        if (self::ready()) {
            $bots = DB::table('ai_crawler_hits')->where('date', $date)->selectRaw('bot, SUM(hits) as hits')->groupBy('bot')->orderByDesc('hits')->pluck('hits', 'bot');
            foreach ($bots as $bot => $hits) {
                $kinds[AiAssistants::bot($bot)[1]] += (int) $hits;
            }
        }
        $range = ["{$date} 00:00:00", "{$date} 23:59:59"];
        $whos = AiAssistants::scope(Visit::query()->human()->whereBetween('created_at', $range))
            ->selectRaw('DISTINCT COALESCE(ip_hash, visitor_id) as who')->pluck('who');

        return [
            'hits' => array_sum($kinds),
            'kinds' => $kinds,
            'bots' => $bots->map(fn ($h) => (int) $h)->take(5),
            'visitors' => $whos->count(),
            'clicks' => $whos->isEmpty() ? 0 : AffiliateClick::query()->whereBetween('created_at', $range)
                ->whereIn(DB::raw('COALESCE(ip_hash, visitor_id)'), $whos)->count(),
        ];
    }
}
