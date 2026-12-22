<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Geçici hız ölçümü: sadece site sahibi "X-TS-Prof: 1" başlığıyla isterse sayfanın süresini, veritabanı süresini
 * ve en yavaş sorguları cevap başlığına yazar. Başka kimse görmez, sayfaya hiçbir şey eklenmez.
 */
class ProfileRequest
{
    public function handle(Request $request, Closure $next)
    {
        if ($request->header('X-TS-Prof') !== '1') {
            return $next($request);
        }
        $start = microtime(true);
        DB::enableQueryLog();
        // Zaman çizelgesi: her görünüm parçası başlarken an kaydedilir; en büyük boşluklar yavaş yeri gösterir
        $marks = [['start', 0]];
        \Illuminate\Support\Facades\Event::listen('creating:*', function ($event) use (&$marks, $start) {
            $marks[] = [str_replace('creating: ', '', $event), (microtime(true) - $start) * 1000];
        });
        \Illuminate\Support\Facades\Event::listen(\Illuminate\Routing\Events\RouteMatched::class, function () use (&$marks, $start) {
            $marks[] = ['route-matched', (microtime(true) - $start) * 1000];
        });
        $response = $next($request);
        if (!\App\Http\Controllers\ImageCenterController::allowed()) {
            return $response;
        }
        $parts = [];
        if ($request->query('_prof') === 'parts') {
            foreach ([
                'translationTodo' => fn () => \App\Support\TranslationTodo::all()->count(),
                'contentTodo' => fn () => \App\Support\ContentTodo::items()->count(),
                'translationJobs' => fn () => count(\App\Support\TranslationJobs::active()),
            ] as $name => $fn) {
                $t = microtime(true);
                $n = $fn();
                $parts[$name] = round((microtime(true) - $t) * 1000) . 'ms n=' . $n;
            }
        }
        $marks[] = ['end', (microtime(true) - $start) * 1000];
        $gaps = [];
        for ($i = 1; $i < count($marks); $i++) {
            $gaps[] = [round($marks[$i][1] - $marks[$i - 1][1]), $marks[$i - 1][0] . ' → ' . $marks[$i][0]];
        }
        usort($gaps, fn ($a, $b) => $b[0] <=> $a[0]);
        $gaps = array_map(fn ($g) => $g[0] . 'ms ' . $g[1], array_slice($gaps, 0, 8));
        $log = DB::getQueryLog();
        $db = array_sum(array_column($log, 'time'));
        usort($log, fn ($a, $b) => $b['time'] <=> $a['time']);
        $top = array_map(fn ($q) => round($q['time']) . 'ms ' . mb_substr(preg_replace('/\s+/', ' ', $q['query']), 0, 220), array_slice($log, 0, 8));
        $response->headers->set('X-TS-Prof', json_encode([
            'total' => round((microtime(true) - $start) * 1000),
            'db' => round($db),
            'queries' => count($log),
            'top' => $top,
            'parts' => $parts,
            'gaps' => $gaps,
            'mem' => round(memory_get_peak_usage() / 1048576) . 'MB',
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

        return $response;
    }
}
