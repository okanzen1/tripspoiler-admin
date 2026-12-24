<?php

namespace App\Http\Controllers;

use App\Services\EmbedLinkChecker;
use App\Services\EmbedUsageStats;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Analitik › Gömülü araçlar: araçlarımızı sayfasına koyan siteler, sayfalar, görüntülemeler (App\Services\EmbedUsageStats)
 * ve "kaynak bağlantısı duruyor mu" kontrolü (App\Services\EmbedLinkChecker; dakikada en fazla bir kez, bütün panelde).
 */
class EmbedUsageController extends Controller
{
    public function index(Request $request)
    {
        $ready = EmbedUsageStats::ready();
        $host = $request->filled('site') ? strtolower((string) $request->query('site')) : null;

        return view('admin.embed-usage.index', [
            'ready' => $ready,
            'host' => $host,
            'totals' => $ready ? EmbedUsageStats::totals() : null,
            'sites' => $ready ? EmbedUsageStats::sites() : collect(),
            'pages' => $ready ? EmbedUsageStats::pages($host) : collect(),
            'newSites' => EmbedUsageStats::newSites(now()->subDays(EmbedUsageStats::NEW_DAYS)),
        ]);
    }

    public function check(Request $request)
    {
        $data = $request->validate(['host' => ['required', 'string', 'max:190']]);
        abort_unless(EmbedUsageStats::ready() && DB::table('embed_sites')->where('host', $data['host'])->exists(), 404);

        $result = null;
        $allowed = RateLimiter::attempt('embed-link-check', 1, function () use ($data, &$result) {
            $result = EmbedLinkChecker::check($data['host']);
        }, 60);
        if (!$allowed) {
            return back()->with('error', __('Kontrol dakikada bir yapılabilir (siteleri yormamak için). :s sn sonra tekrar dene.', ['s' => RateLimiter::availableIn('embed-link-check')]));
        }

        return back()->with($result['status'] === 'error' ? 'error' : 'success', match ($result['status']) {
            'found' => __(':host: kaynak bağlantısı duruyor.', ['host' => $data['host']]),
            'missing' => __(':host: kaynak bağlantısı bulunamadı.', ['host' => $data['host']]),
            default => __(':host: :note', ['host' => $data['host'], 'note' => $result['note']]),
        });
    }
}
