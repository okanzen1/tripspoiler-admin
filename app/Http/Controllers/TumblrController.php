<?php

namespace App\Http\Controllers;

use App\Models\Blog;
use App\Models\Setting;
use App\Models\TumblrPost;
use App\Services\Tumblr;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Yönetim › Tumblr: uygulama bilgileri, "Tumblr'a bağlan", günlük sayılar; gönderilen / sıradaki / gönderilemeyen bloglar ve aktiviteler.
 */
class TumblrController extends Controller
{
    public function __construct(private Tumblr $tumblr) {}

    public function index()
    {
        return view('admin.tumblr.index', [
            'hasApp' => Tumblr::hasApp(),
            'clientId' => Tumblr::clientId(),
            'connected' => Tumblr::connected(),
            'account' => Setting::get('tumblr_account'),
            'blog' => Tumblr::blogName(),
            'blogs' => Tumblr::blogs(),
            'enabled' => Tumblr::enabled(),
            'daily' => Tumblr::daily(),
            'redirectUri' => Tumblr::redirectUri(),
            'dailyActivities' => Tumblr::dailyActivities(),
            'sentToday' => Tumblr::sentToday(),
            'queueCount' => Tumblr::queue()->count(),
            'next' => Tumblr::queue()->limit(10)->get(),
            'activityQueueCount' => Tumblr::activityQueue()->count(),
            'nextActivities' => Tumblr::activityQueue()->with('city')->limit(10)->get(),
            'sentCount' => TumblrPost::sent()->count(),
            'sent' => TumblrPost::sent()->with(['blog', 'activity'])->latest('id')->limit(50)->get(),
            'failed' => TumblrPost::failed()->with(['blog', 'activity'])->latest('id')->limit(20)->get(),
        ]);
    }

    /** Uygulamanın OAuth Consumer Key / Secret Key'i (secret şifreli; boşsa eskisi kalır) */
    public function saveApp(Request $request)
    {
        $data = $request->validate([
            'client_id' => ['required', 'string', 'max:100', 'regex:/^[A-Za-z0-9]+$/'],
            'client_secret' => [Tumblr::clientSecret() ? 'nullable' : 'required', 'string', 'max:200'],
        ], ['client_id.regex' => __('Consumer Key yalnızca harf ve rakamlardan oluşur.')]);
        Setting::put('tumblr_client_id', trim($data['client_id']));
        if (filled($data['client_secret'] ?? null)) {
            Setting::put('tumblr_client_secret', Crypt::encryptString(trim($data['client_secret'])));
        }

        return back()->with('success', __('Kaydedildi. Şimdi "Tumblr\'a bağlan" düğmesine bas.'));
    }

    public function connect(Request $request)
    {
        abort_unless(Tumblr::hasApp(), 404);
        $state = Str::random(40);
        $request->session()->put('tumblr_state', $state);

        return redirect()->away($this->tumblr->authorizeUrl($state));
    }

    public function callback(Request $request)
    {
        $state = $request->session()->pull('tumblr_state');
        if (! $state || ! hash_equals($state, (string) $request->query('state'))) {
            return redirect()->route('tumblr.index')->with('error', __('Bağlantı doğrulanamadı, tekrar dene.'));
        }
        if (! $request->filled('code')) {
            return redirect()->route('tumblr.index')->with('error', __('Tumblr izni verilmedi.'));
        }
        try {
            $this->tumblr->connect((string) $request->query('code'));
        } catch (\Throwable $e) {
            return redirect()->route('tumblr.index')->with('error', $e->getMessage());
        }

        return redirect()->route('tumblr.index')->with('success', __('Tumblr bağlandı. Günde :blogs blog + :activities aktivite otomatik gidecek.', ['blogs' => Tumblr::daily(), 'activities' => Tumblr::dailyActivities()]));
    }

    public function disconnect()
    {
        $this->tumblr->disconnect();

        return back()->with('success', __('Tumblr bağlantısı kaldırıldı; otomatik gönderim durdu.'));
    }

    public function saveSettings(Request $request)
    {
        $data = $request->validate([
            'blog' => ['nullable', 'string', Rule::in(Tumblr::blogs())],
            'daily' => ['required', 'integer', 'between:1,20'],
            'daily_activities' => ['required', 'integer', 'between:0,20'],
            'enabled' => ['boolean'],
        ]);
        if (filled($data['blog'] ?? null)) {
            Setting::put('tumblr_blog', $data['blog']);
        }
        Setting::put('tumblr_daily', (string) $data['daily']);
        Setting::put('tumblr_daily_activities', (string) $data['daily_activities']);
        Setting::put('tumblr_enabled', $request->boolean('enabled') ? '1' : '0');

        return back()->with('success', $request->boolean('enabled')
            ? __('Kaydedildi. Günde :blogs blog + :activities aktivite gidecek.', ['blogs' => $data['daily'], 'activities' => $data['daily_activities']])
            : __('Kaydedildi. Otomatik gönderim kapalı.'));
    }

    /** Sırayı beklemeden bir blogu hemen gönder */
    public function send(Blog $blog)
    {
        if (! Tumblr::connected()) {
            return back()->with('error', __('Önce Tumblr\'a bağlan.'));
        }
        $post = $this->tumblr->send($blog, manual: true);

        return back()->with($post->post_id ? 'success' : 'error', $post->post_id
            ? __('Blog Tumblr\'a gönderildi.')
            : __('Gönderilemedi: :error', ['error' => $post->error]));
    }

    /** Sırayı beklemeden bir aktiviteyi hemen gönder */
    public function sendActivity(\App\Models\Activity $activity)
    {
        if (! Tumblr::connected()) {
            return back()->with('error', __('Önce Tumblr\'a bağlan.'));
        }
        $post = $this->tumblr->sendActivity($activity, manual: true);

        return back()->with($post->post_id ? 'success' : 'error', $post->post_id
            ? __('Aktivite Tumblr\'a gönderildi.')
            : __('Gönderilemedi: :error', ['error' => $post->error]));
    }

    /** Gönderiyi Tumblr'dan sil (ör. deneme gönderisi); kayıt yeniden sıraya girer */
    public function destroy(TumblrPost $post)
    {
        try {
            $this->tumblr->delete($post);
        } catch (\Throwable $e) {
            return back()->with('error', __('Silinemedi: :error', ['error' => $e->getMessage()]));
        }

        return back()->with('success', __('Tumblr\'dan silindi; yeniden sıraya girdi.'));
    }

    /** Gönderilemeyenlerin hata kayıtlarını siler: hemen yeniden sıraya girerler */
    public function retryFailed()
    {
        $count = TumblrPost::failed()->distinct()->count('blog_id') + TumblrPost::failed()->distinct()->count('activity_id');
        TumblrPost::failed()->delete();

        return back()->with('success', __(':count kayıt tekrar sıraya alındı.', ['count' => $count]));
    }
}
