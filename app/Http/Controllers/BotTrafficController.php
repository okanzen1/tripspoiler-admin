<?php

namespace App\Http\Controllers;

use App\Services\BotTrafficStats;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/**
 * Analitik › Robotlar: Googlebot, GPTBot, facebookexternalhit… hangi sayfaları okuyor (App\Services\BotTrafficStats).
 * Bu sayılar trafiğe eklenmez. Sayfa açıkken sayılar kendiliğinden yenilenir (data-live, resources/js/live-refresh.js).
 */
class BotTrafficController extends Controller
{
    public function index(Request $request)
    {
        $days = (int) $request->query('range', 7);
        $days = array_key_exists($days, BotTrafficStats::RANGES) ? $days : 7;
        $stats = new BotTrafficStats($days);
        $ready = BotTrafficStats::ready();

        $key = 'bot-traffic:' . now()->format('YmdHi') . ":{$days}";
        $data = Cache::remember($key, 60, fn () => [
            'totals' => BotTrafficStats::familyTotals(),
            'bots' => $stats->bots(),
            'pages' => $stats->topPages(),
            'timeline' => BotTrafficStats::timeline(),
        ]);

        return view('admin.bot-traffic.index', ['stats' => $stats, 'days' => $days, 'ready' => $ready, ...$data]);
    }
}
