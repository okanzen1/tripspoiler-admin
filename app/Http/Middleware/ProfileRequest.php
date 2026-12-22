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
            'mem' => round(memory_get_peak_usage() / 1048576) . 'MB',
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

        return $response;
    }
}
