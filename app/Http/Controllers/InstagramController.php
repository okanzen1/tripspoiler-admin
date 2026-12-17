<?php

namespace App\Http\Controllers;

use App\Models\Setting;
use App\Services\Instagram;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;

/**
 * Yönetim › Instagram: Meta uygulama bilgileri, "Instagram'a bağlan", sitede göster / gizle, "Şimdi yenile".
 * Sitedeki sosyal medya bölümü bağlıyken hesabın son paylaşımlarını gösterir (App\Services\Instagram).
 */
class InstagramController extends Controller
{
    public function __construct(private Instagram $instagram) {}

    public function index()
    {
        return view('admin.instagram.index', [
            'hasApp' => Instagram::hasApp(),
            'appId' => Instagram::appId(),
            'connected' => Instagram::connected(),
            'enabled' => Instagram::enabled(),
            'feed' => Instagram::feed(),
            'error' => Setting::get('instagram_error'),
            'syncedAt' => ($s = Setting::get('instagram_synced_at')) ? \Illuminate\Support\Carbon::parse($s) : null,
            'expiresAt' => ($t = (int) Setting::get('instagram_token_expires_at')) ? \Illuminate\Support\Carbon::createFromTimestamp($t) : null,
            'redirectUri' => Instagram::redirectUri(),
        ]);
    }

    /** Meta uygulamasındaki "Instagram uygulama kimliği" ve "gizli anahtarı" (gizli anahtar şifreli; boşsa eskisi kalır) */
    public function saveApp(Request $request)
    {
        $data = $request->validate([
            'app_id' => ['required', 'string', 'max:64', 'regex:/^\d+$/'],
            'app_secret' => [Instagram::appSecret() ? 'nullable' : 'required', 'string', 'max:200'],
        ], ['app_id.regex' => __('Uygulama kimliği yalnızca rakamlardan oluşur.')]);
        Setting::put('instagram_app_id', $data['app_id']);
        if (filled($data['app_secret'] ?? null)) {
            Setting::put('instagram_app_secret', Crypt::encryptString(trim($data['app_secret'])));
        }

        return back()->with('success', __('Kaydedildi. Şimdi "Instagram\'a bağlan" düğmesine bas.'));
    }

    public function connect(Request $request)
    {
        abort_unless(Instagram::hasApp(), 404);
        $state = Str::random(40);
        $request->session()->put('instagram_state', $state);

        return redirect()->away($this->instagram->authorizeUrl($state));
    }

    public function callback(Request $request)
    {
        $state = $request->session()->pull('instagram_state');
        if (!$state || !hash_equals($state, (string) $request->query('state'))) {
            return redirect()->route('instagram.index')->with('error', __('Bağlantı doğrulanamadı, tekrar dene.'));
        }
        if (!$request->filled('code')) {
            return redirect()->route('instagram.index')->with('error', __('Instagram izni verilmedi.'));
        }

        try {
            $this->instagram->connect((string) $request->query('code'));
        } catch (\Throwable $e) {
            return redirect()->route('instagram.index')->with('error', $e->getMessage());
        }

        return redirect()->route('instagram.index')->with('success', __('Instagram bağlandı; paylaşımlar sitede görünüyor ve saatte bir güncellenir.'));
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
