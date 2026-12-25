<?php

namespace App\Http\Controllers;

use App\Models\Activity;
use App\Models\Blog;
use App\Models\ChannelPost;
use App\Services\Channels\Channels;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Yönetim › Bluesky / Mastodon / Telegram / Facebook sayfası / Threads / Blogger / Reddit…: bağlantı bilgileri, günlük sayılar,
 * sıradakiler, gönderilenler (sil), gönderilemeyenler (App\Services\Channels).
 */
class ChannelController extends Controller
{
    public function index(string $channel)
    {
        $ch = Channels::get($channel);

        return view('admin.channels.index', [
            'ch' => $ch,
            'redirectUri' => method_exists($ch, 'redirectUri') ? $ch->redirectUri() : null,
            'queueCount' => $ch->queue()->count(),
            'next' => $ch->queue()->limit(10)->get(),
            'activityQueueCount' => $ch->activityQueue()->count(),
            'nextActivities' => $ch->activityQueue()->with('city')->limit(10)->get(),
            'sentCount' => ChannelPost::where('channel', $channel)->sent()->count(),
            'sent' => ChannelPost::where('channel', $channel)->sent()->with(['blog', 'activity'])->latest('id')->limit(50)->get(),
            'failed' => ChannelPost::where('channel', $channel)->failed()->with(['blog', 'activity'])->latest('id')->limit(20)->get(),
        ]);
    }

    public function saveCredentials(Request $request, string $channel)
    {
        $ch = Channels::get($channel);
        $rules = [];
        foreach ($ch->fields() as $name => $field) {
            $rules[$name] = [($field[4] ?? false) || ($field[1] && filled($ch->secret($name))) ? 'nullable' : ($field[1] && $channel === 'facebook' && $name === 'user_token' ? 'nullable' : 'required'), 'string', 'max:1000'];
        }
        $request->validate($rules);
        try {
            $ch->saveCredentials($request->only(array_keys($ch->fields())));
        } catch (\Throwable $e) {
            return back()->withInput($request->except(array_keys(array_filter($ch->fields(), fn ($f) => $f[1]))))
                ->with('error', __('Bağlanılamadı: :error', ['error' => $e->getMessage()]));
        }

        return back()->with('success', $ch->usesOAuth()
            ? __('Kaydedildi. Şimdi ":name\'e bağlan" düğmesine bas.', ['name' => $ch->name()])
            : __(':name bağlandı (:account). Günde :blogs blog + :activities aktivite otomatik gidecek.', ['name' => $ch->name(), 'account' => $ch->account(), 'blogs' => $ch->daily(), 'activities' => $ch->dailyActivities()]));
    }

    public function connect(Request $request, string $channel)
    {
        $ch = Channels::get($channel);
        abort_unless($ch->usesOAuth() && $ch->hasCredentials(), 404);
        $state = Str::random(40);
        $request->session()->put('channel_state_'.$channel, $state);

        return redirect()->away($ch->authorizeUrl($state));
    }

    public function callback(Request $request, string $channel)
    {
        $ch = Channels::get($channel);
        abort_unless($ch->usesOAuth(), 404);
        $state = $request->session()->pull('channel_state_'.$channel);
        $back = redirect()->route('channels.index', $channel);
        if (! $state || ! hash_equals($state, (string) $request->query('state'))) {
            return $back->with('error', __('Bağlantı doğrulanamadı, tekrar dene.'));
        }
        // Misskey (MiAuth) kodu "session" adıyla döndürür
        if ($request->filled('session') && ! $request->filled('code')) {
            $request->query->set('code', (string) $request->query('session'));
        }
        if (! $request->filled('code')) {
            return $back->with('error', __('İzin verilmedi.'));
        }
        try {
            $ch->handleCallback(preg_replace('/#_$/', '', (string) $request->query('code')));
        } catch (\Throwable $e) {
            return $back->with('error', $e->getMessage());
        }

        return $back->with('success', __(':name bağlandı (:account). Günde :blogs blog + :activities aktivite otomatik gidecek.', ['name' => $ch->name(), 'account' => $ch->account(), 'blogs' => $ch->daily(), 'activities' => $ch->dailyActivities()]));
    }

    public function disconnect(string $channel)
    {
        $ch = Channels::get($channel);
        $ch->disconnect();

        return back()->with('success', __(':name bağlantısı kaldırıldı; otomatik gönderim durdu.', ['name' => $ch->name()]));
    }

    public function saveSettings(Request $request, string $channel)
    {
        $ch = Channels::get($channel);
        $rules = [
            'daily' => ['required', 'integer', 'between:0,'.$ch->maxDaily()],
            'daily_activities' => ['required', 'integer', 'between:0,'.$ch->maxDailyActivities()],
            'enabled' => ['boolean'],
        ];
        foreach ($ch->options() as $name => $option) {
            $rules['opt_'.$name] = ['nullable', \Illuminate\Validation\Rule::in(array_keys($option[1]))];
        }
        $data = $request->validate($rules);
        $ch->put('daily', (string) $data['daily']);
        $ch->put('daily_activities', (string) $data['daily_activities']);
        $ch->put('enabled', $request->boolean('enabled') ? '1' : '0');
        foreach (array_keys($ch->options()) as $name) {
            if (filled($data['opt_'.$name] ?? null)) {
                $ch->put('opt_'.$name, $data['opt_'.$name]);
            }
        }
        $ch->resume();

        return back()->with('success', $request->boolean('enabled')
            ? __('Kaydedildi. Günde :blogs blog + :activities aktivite gidecek.', ['blogs' => $data['daily'], 'activities' => $data['daily_activities']])
            : __('Kaydedildi. Otomatik gönderim kapalı.'));
    }

    public function sendBlog(string $channel, Blog $blog)
    {
        return $this->sendNow($channel, $blog);
    }

    public function sendActivity(string $channel, Activity $activity)
    {
        return $this->sendNow($channel, $activity);
    }

    private function sendNow(string $channel, Blog|Activity $item)
    {
        $ch = Channels::get($channel);
        if (! $ch->connected()) {
            return back()->with('error', __('Önce bağlan.'));
        }
        $post = $ch->send($item, manual: true);

        return back()->with($post->remote_id ? 'success' : 'error', $post->remote_id
            ? __(':name kanalına gönderildi.', ['name' => $ch->name()])
            : __('Gönderilemedi: :error', ['error' => $post->error]));
    }

    public function destroy(string $channel, ChannelPost $post)
    {
        abort_unless($post->channel === $channel, 404);
        try {
            Channels::get($channel)->delete($post);
        } catch (\Throwable $e) {
            return back()->with('error', __('Silinemedi: :error', ['error' => $e->getMessage()]));
        }

        return back()->with('success', __('Silindi; yeniden sıraya girdi.'));
    }

    public function retryFailed(string $channel)
    {
        $count = ChannelPost::where('channel', $channel)->failed()->count();
        ChannelPost::where('channel', $channel)->failed()->delete();

        return back()->with('success', __(':count kayıt tekrar sıraya alındı.', ['count' => $count]));
    }
}
