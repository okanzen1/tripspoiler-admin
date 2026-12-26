<?php

namespace App\Http\Controllers;

use App\Services\Analytics;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

class AnalyticsController extends Controller
{
    /** Hesaplar büyük tabloları taradığı için sonuç kısa süre saklanır */
    private const CACHE_SECONDS = 300;

    public function index(Request $request)
    {
        [$analytics, $filters] = $this->resolve($request);

        // Etiketler (tarih, ülke, cihaz adları) panel diline göre değiştiği için dil de anahtarda; sürüm: kayıt silinince artar
        $key = 'analytics:v4:' . Cache::get('analytics:version', 0) . ':' . $analytics->start->toDateString() . ':' . $analytics->end->toDateString()
            . ':' . ($filters['device'] ?? '-') . ':' . ($filters['country'] ?? '-') . ':' . app()->getLocale();
        $data = Cache::remember($key, self::CACHE_SECONDS, fn () => [
            'kpis' => $analytics->kpis(),
            'daily' => $analytics->daily(),
            'topPages' => $analytics->topPages(),
            'partners' => $analytics->partners(),
            'clickTypes' => $analytics->clickTypes(),
            'hotelClicks' => $analytics->hotelClicks(),
            'sources' => $analytics->sources(),
            'devices' => $analytics->devices(),
            'countries' => $analytics->countries(),
            'excluded' => \App\Services\VisitJudge::excluded($analytics->start, $analytics->end, $analytics->filters),
        ]);

        return view('admin.analytics.index', ['analytics' => $analytics, 'live' => Analytics::live($filters), 'filters' => $filters, ...$data]);
    }

    /** Canlı bölüm: sayfa 10 saniyede bir bunu (sayfayla aynı filtrelerle) çekip yerine koyar (önbelleksiz) */
    public function live(Request $request)
    {
        return view('admin.analytics._live', ['live' => Analytics::live($this->resolve($request)[1])]);
    }

    /** Tek ziyaretçi (IP): bütün oturumları, sayfaları ve partner tıklamaları */
    public function visitor(string $who)
    {
        $data = Analytics::visitor($who);
        abort_if($data['visits']->isEmpty() && $data['clicks']->isEmpty(), 404);

        return view('admin.analytics.visitor', ['who' => $who, ...$data]);
    }

    /** Tek kişinin tek sayfadaki ziyareti: ne kadar kaldı, nereye tıkladı (sırayla), nereye kadar indi, sonra nereye gitti */
    public function replay(\App\Models\Visit $visit)
    {
        return view('admin.analytics.replay', \App\Services\Engagement::visit($visit));
    }

    /**
     * Sıcaklık haritası ve sayfa karnesi: sayfa sayfa kalma süresi, kaydırma, tıklanan yerler ve öneriler.
     * Filtre: sayfa, cihaz (bilgisayar / telefon), dönem (7 / 30 / 90 gün).
     */
    public function heatmap(Request $request)
    {
        $days = in_array((int) $request->query('range'), [7, 30, 90], true) ? (int) $request->query('range') : 30;
        $device = array_key_exists((string) $request->query('device'), \App\Services\Engagement::DEVICES) ? $request->query('device') : 'desktop';
        $end = \Carbon\CarbonImmutable::now()->endOfDay();
        $engagement = new \App\Services\Engagement($end->subDays($days - 1)->startOfDay(), $end, $device);

        $key = 'engagement:' . Cache::get('analytics:version', 0) . ":{$days}:{$device}:" . app()->getLocale();
        [$options, $pages, $overview] = Cache::remember($key . ':v2', 120, function () use ($engagement) {
            $pages = $engagement->pages(30);

            return [$engagement->pageOptions(), $pages, $engagement->overview($pages)];
        });

        // seçili sayfa yoksa en çok gezilen sayfa açılır (az tıklamalı rastgele bir sayfa değil)
        $path = (string) $request->query('page', '');
        $path = $path !== '' && str_starts_with($path, '/') ? mb_substr($path, 0, 500) : ($pages->first()->path ?? $options->first()->path ?? null);
        $page = $path ? Cache::remember($key . ':' . sha1($path), 120, fn () => $engagement->page($path)) : null;

        return view('admin.analytics.heatmap', compact('days', 'device', 'options', 'pages', 'path', 'page', 'overview'));
    }

    /**
     * Sayfanın üstündeki tek filtre çubuğu: dönem (bugün / son 7-30-90 gün ya da takvimden from–to), cihaz, ülke, arama.
     * Kartlar, grafik, tablolar ve ziyaretçi listesi aynı filtreyi kullanır.
     *
     * @return array{0: Analytics, 1: array{q: ?string, device: ?string, country: ?string, range: ?int, from: string, to: string, custom: bool}}
     */
    private function resolve(Request $request): array
    {
        $date = fn ($v) => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $v) ? \Carbon\CarbonImmutable::createFromFormat('Y-m-d', $v)->startOfDay() : null;
        [$from, $to] = [$date($request->query('from')), $date($request->query('to'))];
        if ($from && $to && abs($from->diffInDays($to)) > 366) {
            $from = $to->subDays(366);
        }
        $custom = $from && $to;
        $days = (int) $request->query('range', 1); // ilk açılışta bugün
        $days = array_key_exists($days, Analytics::RANGES) ? $days : 1;
        $device = in_array($request->query('device'), ['desktop', 'mobile', 'tablet'], true) ? $request->query('device') : null;
        $country = preg_match('/^[A-Z]{2}$/', (string) $request->query('country')) ? $request->query('country') : null;

        $analytics = new Analytics($days, $custom ? $from : null, $custom ? $to : null, ['device' => $device, 'country' => $country]);

        return [$analytics, [
            'q' => mb_substr(trim((string) $request->query('q')), 0, 100) ?: null,
            'device' => $device,
            'country' => $country,
            'range' => $custom ? null : $days,
            'from' => $analytics->start->toDateString(),
            'to' => $analytics->end->toDateString(),
            'custom' => (bool) $custom,
        ]];
    }

    /**
     * Sayılmayan IP'ler (sitede bu adreslerden gelen ziyaretler analitiğe yazılmaz): "Benim IP'mi ekle" ya da kaldır.
     */
    public function ignoreIp(\Illuminate\Http\Request $request)
    {
        $data = $request->validate(['ip' => ['required', 'ip'], 'remove' => ['boolean']]);
        $list = array_values(array_filter(array_map('trim', explode(',', (string) \App\Models\Setting::get('analytics_ignore_ips')))));
        $list = $request->boolean('remove') ? array_values(array_diff($list, [$data['ip']])) : array_values(array_unique([...$list, $data['ip']]));
        \App\Models\Setting::put('analytics_ignore_ips', $list ? implode(',', array_slice($list, -20)) : null);

        return back()->with('success', $request->boolean('remove')
            ? __(':ip yeniden sayılıyor.', ['ip' => $data['ip']])
            : __(':ip artık analitikte sayılmıyor.', ['ip' => $data['ip']]));
    }

    /** Ziyaretçi tablosu: bu kişiyi trafikten düşür (kayıtları 30 gün kenara alınır, IP'si istenmeyenlere eklenir) */
    public function dropVisitor(\Illuminate\Http\Request $request)
    {
        $data = $request->validate(['who' => ['required', 'string', 'max:128'], 'ip' => ['nullable', 'ip']]);
        $id = \App\Support\AnalyticsIps::dropVisitor($data['who'], $data['ip'] ?? null);
        $this->bumpAnalytics();
        if (!$id) {
            return back()->with('success', __('Bu ziyaretçinin kaydı kalmamış.'));
        }

        return back()->with('success', __('Ziyaretçi trafikten düşürüldü. 30 gün içinde geri alabilirsin (Analitik ayarları › Düşürülenler).'))
            ->with('undo', ['action' => route('analytics.restore-visitor', $id), 'label' => __('Geri al')]);
    }

    /** Düşürülen ziyaretçiyi geri al */
    public function restoreVisitor(int $dropped)
    {
        $ok = \App\Support\AnalyticsIps::restoreVisitor($dropped);
        $this->bumpAnalytics();

        return back()->with($ok ? 'success' : 'error', $ok ? __('Ziyaretçi geri alındı, yeniden sayılıyor.') : __('Bu kayıt bulunamadı (30 gün geçmiş olabilir).'));
    }

    /** analitik özetleri yeniden hesaplansın */
    private function bumpAnalytics(): void
    {
        \Illuminate\Support\Facades\Cache::forever('analytics:version', (int) \Illuminate\Support\Facades\Cache::get('analytics:version', 0) + 1);
    }
}
