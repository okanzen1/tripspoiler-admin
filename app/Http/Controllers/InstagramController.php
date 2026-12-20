<?php

namespace App\Http\Controllers;

use App\Models\Setting;
use App\Services\Instagram;
use Illuminate\Http\Request;

/**
 * Yönetim › Instagram: Meta'dan alınan erişim anahtarı, sitede göster / gizle, "Şimdi yenile".
 * Sitedeki sosyal medya bölümü bağlıyken hesabın son paylaşımlarını gösterir (App\Services\Instagram).
 */
class InstagramController extends Controller
{
    public function __construct(private Instagram $instagram) {}

    public function index()
    {
        return view('admin.instagram.index', [
            'connected' => Instagram::connected(),
            'enabled' => Instagram::enabled(),
            'feed' => Instagram::feed(),
            'error' => Setting::get('instagram_error'),
            'syncedAt' => ($s = Setting::get('instagram_synced_at')) ? \Illuminate\Support\Carbon::parse($s) : null,
            'expiresAt' => ($t = (int) Setting::get('instagram_token_expires_at')) ? \Illuminate\Support\Carbon::createFromTimestamp($t) : null,
        ]);
    }

    /** Meta › "Generate access tokens" ile alınan anahtar (şifreli saklanır, bir daha gösterilmez) */
    public function saveToken(Request $request)
    {
        $data = $request->validate(['token' => ['required', 'string', 'min:20', 'max:2000']]);
        try {
            $this->instagram->useToken($data['token']);
        } catch (\Throwable $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', __('Instagram bağlandı; paylaşımlar sitede görünüyor ve saatte bir güncellenir.'));
    }

    public function disconnect()
    {
        $this->instagram->disconnect();

        return back()->with('success', __('Instagram bağlantısı kaldırıldı; sitede eski kartlar görünür.'));
    }

    public function sync()
    {
        try {
            $feed = $this->instagram->sync();
        } catch (\Throwable $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', __(':count paylaşım güncellendi.', ['count' => count($feed['items'])]));
    }

    public function toggle(Request $request)
    {
        $request->validate(['enabled' => ['boolean']]);
        Instagram::setEnabled($request->boolean('enabled'));

        return back()->with('success', $request->boolean('enabled') ? __('Instagram paylaşımları sitede görünüyor.') : __('Instagram paylaşımları sitede gizlendi.'));
    }
}
