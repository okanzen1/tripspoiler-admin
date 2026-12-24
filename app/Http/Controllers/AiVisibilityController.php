<?php

namespace App\Http\Controllers;

use App\Services\AiVisibility;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/**
 * Analitik › Yapay zekâ: yapay zekâ tarayıcılarının okuduğu sayfalar ve asistanlardan gelen ziyaretçiler (App\Services\AiVisibility).
 * Sayfa açıkken sayılar kendiliğinden yenilenir (data-live, resources/js/live-refresh.js).
 */
class AiVisibilityController extends Controller
{
    public function index(Request $request)
    {
        $days = (int) $request->query('range', 7);
        $days = array_key_exists($days, AiVisibility::RANGES) ? $days : 7;
        $ai = new AiVisibility($days);

        $key = 'ai-visibility:' . Cache::get('analytics:version', 0) . ":{$days}:" . $ai->end->toDateString();
        $data = Cache::remember($key, 60, fn () => [
            'totals' => $ai->totals(),
            'bots' => $ai->bots(),
            'daily' => $ai->daily(),
            'pages' => $ai->topPages(),
            'referrals' => $ai->referrals(),
        ]);

        return view('admin.ai-visibility.index', ['ai' => $ai, 'days' => $days, 'ready' => AiVisibility::ready(), ...$data]);
    }
}
