<?php

namespace App\Http\Controllers;

use App\Services\ContentStats;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Analitik › İçerik performansı: blog / aktivite / yer / şehir sayfaları tek tek (görüntüleme, okuma süresi, kaydırma,
 * partner tıklaması) ve tek içeriğin ayrıntısı. Hesaplar App\Services\ContentStats.
 */
class ContentStatsController extends Controller
{
    public const RANGES = [7 => 'Son 7 gün', 30 => 'Son 30 gün', 90 => 'Son 90 gün', 180 => 'Son 6 ay'];

    public const SORTS = ['views' => 'Görüntüleme', 'clicks' => 'Tıklama', 'duration' => 'Okuma süresi', 'rate' => 'Tıklama oranı', 'scroll' => 'Kaydırma'];

    private const CACHE_SECONDS = 300;

    public function index(Request $request)
    {
        [$stats, $filters] = $this->resolve($request);
        $type = $request->query('type');
        $type = array_key_exists((string) $type, ContentStats::TYPES) ? $type : null;
        $sort = array_key_exists((string) $request->query('sort'), self::SORTS) ? $request->query('sort') : 'views';
        $q = mb_substr(trim((string) $request->query('q')), 0, 100);

        $key = $this->cacheKey($filters);
        $all = Cache::remember("{$key}:rows", self::CACHE_SECONDS, fn () => $stats->rows());
        $scoped = $type ? $all->where('type', $type)->values() : $all;

        $data = Cache::remember("{$key}:summary:" . ($type ?? '-'), self::CACHE_SECONDS, fn () => [
            'kpis' => $stats->kpis($scoped, $type),
            'daily' => $stats->daily($type),
        ]);

        // Liderler: en çok okunan blog, en çok tıklanan aktivite, en uzun okunan (en az 5 ölçümlü görüntüleme)
        $leaders = [
            'blogs' => $all->where('type', 'blog')->where('views', '>', 0)->sortByDesc('views')->take(6)->values(),
            'activities' => $all->where('type', 'activity')->where('clicks', '>', 0)->sortByDesc('clicks')->take(6)->values(),
            'engaging' => $all->where('dur_n', '>=', 5)->sortByDesc('duration')->take(6)->values(),
        ];

        // Türlere göre görüntüleme payı
        $sum = max(1, $all->sum('views'));
        $byType = collect(ContentStats::TYPES)->map(fn ($t, $k) => (object) [
            'key' => $k, 'label' => $t['label'], 'views' => (int) $all->where('type', $k)->sum('views'),
            'clicks' => (int) $all->where('type', $k)->sum('clicks'), 'count' => $all->where('type', $k)->count(),
        ])->each(fn ($t) => $t->percent = round($t->views / $sum * 100, 1))->values();

        // Tablo: arama (başlık, adres, şehir) + sıralama + sayfalama
        $needle = Str::lower(Str::ascii($q));
        $list = $scoped
            ->when($q !== '', fn ($c) => $c->filter(fn ($r) => str_contains(Str::lower(Str::ascii($r->title . ' ' . $r->slug . ' ' . $r->city)), $needle)))
            ->sortBy([fn ($a, $b) => ($b->{$sort} ?? -1) <=> ($a->{$sort} ?? -1), fn ($a, $b) => $b->views <=> $a->views])->values();
        $perPage = 50;
        $page = max(1, (int) $request->query('page', 1));
        $paginator = new LengthAwarePaginator($list->forPage($page, $perPage)->values(), $list->count(), $perPage, $page, [
            'path' => $request->url(), 'query' => $request->except('page'),
        ]);
        $maxViews = max(1, (int) $list->max('views'));

        return view('admin.content-stats.index', [
            'stats' => $stats, 'filters' => $filters + ['type' => $type, 'sort' => $sort, 'q' => $q],
            'rows' => $paginator, 'leaders' => $leaders, 'byType' => $byType, 'maxViews' => $maxViews, ...$data,
        ]);
    }

    /** Arama listesi (JSON): eşleşen içerikler + seçili dönemdeki görüntüleme / tıklama */
    public function search(Request $request)
    {
        [$stats, $filters] = $this->resolve($request);
        $q = mb_substr(trim((string) $request->query('q')), 0, 100);
        $rows = Cache::remember($this->cacheKey($filters) . ':rows', self::CACHE_SECONDS, fn () => $stats->rows())
            ->filter(fn ($r) => $r->id)->keyBy(fn ($r) => $r->type . ':' . $r->id);
        $period = array_filter(['range' => $filters['custom'] ? null : ($filters['range'] !== 30 ? $filters['range'] : null),
            'from' => $filters['custom'] ? $filters['from'] : null, 'to' => $filters['custom'] ? $filters['to'] : null, 'device' => $filters['device']]);

        return response()->json($stats->search($q)->map(function ($m) use ($rows, $period) {
            $row = $rows[$m['type'] . ':' . $m['id']] ?? null;

            return [
                'type' => $m['type'], 'title' => $m['title'], 'city' => $m['city'],
                'label' => __(ContentStats::TYPES[$m['type']]['label']),
                'views' => $row ? number_format($row->views, 0, ',', '.') : null,
                'clicks' => $row ? number_format($row->clicks, 0, ',', '.') : null,
                'url' => route('content-stats.show', [$m['type'], $m['id']] + $period),
            ];
        }));
    }

    public function show(Request $request, string $type, int $id)
    {
        abort_unless(array_key_exists($type, ContentStats::TYPES), 404);
        [$stats, $filters] = $this->resolve($request);
        $key = $this->cacheKey($filters) . ":{$type}:{$id}";

        $data = Cache::remember($key, self::CACHE_SECONDS, function () use ($stats, $type, $id) {
            $detail = $stats->detail($type, $id);
            if (!$detail) {
                return null;
            }
            $mine = fn ($rows) => $rows->where('type', $type)->where('id', $id)->values();
            $row = $mine($stats->rows())->first();
            $before = $mine($stats->rows($stats->previousStart, $stats->previousEnd));

            return [
                ...$detail,
                'previousRows' => $before,
                'row' => $row,
                'daily' => $stats->daily(null, $detail['paths'], $type === 'activity' ? $id : null),
            ];
        });
        abort_if($data === null, 404);

        $kpis = $this->singleKpis($data['row'], $data['previousRows']->first());

        return view('admin.content-stats.show', ['type' => $type, 'id' => $id, 'filters' => $filters, 'kpis' => $kpis, ...$data]);
    }

    /** Tek içeriğin kartları: bu dönem + önceki dönem (yalnızca bu kayıt) */
    private function singleKpis(?object $now, ?object $before): array
    {
        $pick = fn (?object $r) => [
            'views' => (int) ($r->views ?? 0), 'visitors' => (int) ($r->visitors ?? 0), 'clicks' => (int) ($r->clicks ?? 0),
            'ctr' => (float) ($r->rate ?? 0), 'duration' => $r->duration ?? null, 'scroll' => $r->scroll ?? null,
        ];
        [$a, $b] = [$pick($now), $pick($before)];

        return collect($a)->map(fn ($v, $k) => [
            'value' => $v, 'previous' => $b[$k],
            'change' => $b[$k] > 0 && $v !== null ? round(($v - $b[$k]) / $b[$k] * 100, 1) : null,
        ])->all();
    }

    /** @return array{0: ContentStats, 1: array} */
    private function resolve(Request $request): array
    {
        $date = fn ($v) => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $v) ? CarbonImmutable::createFromFormat('Y-m-d', $v)->startOfDay() : null;
        [$from, $to] = [$date($request->query('from')), $date($request->query('to'))];
        $custom = $from && $to;
        $range = array_key_exists((int) $request->query('range'), self::RANGES) ? (int) $request->query('range') : 30;
        if ($custom) {
            [$from, $to] = $from->greaterThan($to) ? [$to, $from] : [$from, $to];
            $from = $from->lessThan($to->subDays(366)) ? $to->subDays(366) : $from;
            [$start, $end] = [$from->startOfDay(), $to->endOfDay()];
        } else {
            $end = CarbonImmutable::now()->endOfDay();
            $start = $end->subDays($range - 1)->startOfDay();
        }
        $device = in_array($request->query('device'), ['desktop', 'mobile', 'tablet'], true) ? $request->query('device') : null;

        return [new ContentStats($start, $end, $device), [
            'range' => $custom ? null : $range, 'custom' => (bool) $custom, 'device' => $device,
            'from' => $start->toDateString(), 'to' => $end->toDateString(), 'start' => $start, 'end' => $end,
        ]];
    }

    private function cacheKey(array $f): string
    {
        return 'content-stats:' . Cache::get('analytics:version', 0) . ":{$f['from']}:{$f['to']}:" . ($f['device'] ?? '-') . ':' . app()->getLocale();
    }
}
