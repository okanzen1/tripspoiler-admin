<?php

namespace App\Http\Controllers;

use App\Models\Blog;
use App\Models\PinterestPin;
use App\Models\Setting;
use App\Services\Pinterest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;

/**
 * Yönetim › Pinterest: uygulama bilgileri, "Pinterest'e bağlan", pano ve günlük sayı; gönderilen / sıradaki /
 * gönderilemeyen bloglar. Blog düzenleme sayfasındaki "Pinterest'e gönder" düğmesi de buraya gelir.
 */
class PinterestController extends Controller
{
    public function __construct(private Pinterest $pinterest) {}

    public function index(Request $request)
    {
        // seçilen gün: geçmiş/bugün = o gün gidenler; ileri gün = sıranın o gün göndereceği tahmini liste
        $day = null;
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $request->query('gun'))) {
            try {
                $day = \Illuminate\Support\Carbon::createFromFormat('Y-m-d', $request->query('gun'))->startOfDay();
            } catch (\Throwable) {
                $day = null;
            }
        }
        $dayPins = $day && !$day->isFuture()
            ? PinterestPin::with(['blog', 'activity.cover', 'attraction'])->whereDate('created_at', $day)->orderBy('created_at')->get()
            : collect();
        $planBefore = 0;
        $dayPlan = $day && Pinterest::enabled() && Pinterest::connected() ? Pinterest::plan($day, $planBefore) : [];

        $boards = [];
        $boardsError = null;
        if (Pinterest::connected()) {
            try {
                $boards = $this->pinterest->boards();
            } catch (\Throwable $e) {
                $boardsError = $e->getMessage();
            }
        }

        $published = Blog::where('active', true)->where(fn ($q) => $q->whereNull('published_at')->orWhere('published_at', '<=', now()));
        // gönderilemeyenler: hiç başarılı gönderimi olmayan, en az bir hatası olan bloglar (son hata ve deneme sayısıyla)
        $failing = Blog::whereDoesntHave('pinterestPins', fn ($q) => $q->whereNotNull('pin_id'))->whereHas('pinterestPins')
            ->withCount('pinterestPins')->with(['pinterestPins' => fn ($q) => $q->limit(1)])->latest('updated_at')->limit(20)->get();

        return view('admin.pinterest.index', [
            'hasApp' => Pinterest::hasApp(),
            'appId' => Pinterest::appId(),
            'connected' => Pinterest::connected(),
            'account' => Setting::get('pinterest_account'),
            'boards' => $boards,
            'boardsError' => $boardsError,
            'boardId' => Pinterest::boardId(),
            'boardName' => collect($boards)->firstWhere('id', Pinterest::boardId())['name'] ?? Setting::get('pinterest_board_name'),
            'autoBoard' => Pinterest::BOARD_NAME,
            'boardMap' => Pinterest::boardMap(),
            'canCreateBoards' => Pinterest::canCreateBoards(),
            'enabled' => Pinterest::enabled(),
            'daily' => Pinterest::daily(),
            'redirectUri' => Pinterest::redirectUri(),
            'sentToday' => Pinterest::sentToday(),
            'queueCount' => Pinterest::queue()->count(),
            'next' => Pinterest::queue()->limit(150)->get(),
            'sentBlogs' => PinterestPin::sent()->distinct()->count('blog_id'),
            'activitiesEnabled' => Pinterest::activitiesEnabled(),
            'activityQueueCount' => Pinterest::activityQueue()->count(),
            'nextActivities' => Pinterest::activityQueue()->with(['cover', 'city'])->limit(150)->get(),
            'sentActivities' => PinterestPin::sent()->distinct()->count('activity_id'),
            'attractionsEnabled' => Pinterest::attractionsEnabled(),
            'attractionQueueCount' => Pinterest::attractionQueue()->count(),
            'nextAttractions' => Pinterest::attractionQueue()->with('city')->limit(150)->get(),
            'sentAttractions' => PinterestPin::sent()->distinct()->count('attraction_id'),
            'noCover' => (clone $published)->whereNull('cover_path')->whereDoesntHave('pinterestPins', fn ($q) => $q->whereNotNull('pin_id'))->count(),
            'sent' => PinterestPin::sent()->with(['blog', 'activity.cover', 'attraction'])->latest('id')->limit(300)->get(),
            'failing' => $failing,
            'day' => $day,
            'dayPins' => $dayPins,
            'dayPlan' => $dayPlan,
            'planBefore' => $planBefore,
            'maxTries' => Pinterest::MAX_TRIES,
            'trialBlocked' => Pinterest::trialBlocked(),
            'retryHours' => Pinterest::RETRY_HOURS,
        ]);
    }

    /** Pinterest geliştirici uygulamasının kimliği ve gizli anahtarı (gizli anahtar şifreli saklanır; boş bırakılırsa eskisi kalır) */
    public function saveApp(Request $request)
    {
        $data = $request->validate([
            'app_id' => ['required', 'string', 'max:64', 'regex:/^[A-Za-z0-9_-]+$/'],
            'app_secret' => [Pinterest::appSecret() ? 'nullable' : 'required', 'string', 'max:200'],
        ]);
        Setting::put('pinterest_app_id', $data['app_id']);
        if (filled($data['app_secret'] ?? null)) {
            Setting::put('pinterest_app_secret', Crypt::encryptString(trim($data['app_secret'])));
        }

        return back()->with('success', __('Pinterest uygulama bilgileri kaydedildi. Şimdi "Pinterest\'e bağlan" düğmesine bas.'));
    }

    public function connect(Request $request)
    {
        abort_unless(Pinterest::hasApp(), 404);
        $state = Str::random(40);
        $request->session()->put('pinterest_state', $state);

        return redirect()->away($this->pinterest->authorizeUrl($state));
    }

    public function callback(Request $request)
    {
        $state = $request->session()->pull('pinterest_state');
        if (!$state || !hash_equals($state, (string) $request->query('state'))) {
            return redirect()->route('pinterest.index')->with('error', __('Bağlantı doğrulanamadı, tekrar dene.'));
        }
        if (!$request->filled('code')) {
            return redirect()->route('pinterest.index')->with('error', __('Pinterest izni verilmedi.'));
        }

        try {
            $this->pinterest->connect((string) $request->query('code'));
        } catch (\Throwable $e) {
            return redirect()->route('pinterest.index')->with('error', $e->getMessage());
        }

        return redirect()->route('pinterest.index')->with('success', __('Pinterest bağlandı. Bloglar günde :count tane, her şehrin kendi panosuna otomatik gidecek.', ['count' => Pinterest::daily()]));
    }

    public function disconnect()
    {
        $this->pinterest->disconnect();
        Setting::put('pinterest_enabled', '0');

        return back()->with('success', __('Pinterest bağlantısı kaldırıldı; otomatik gönderim durdu.'));
    }

    /** Pano, günlük sayı ve otomatik gönderim açık/kapalı */
    public function saveSettings(Request $request)
    {
        $data = $request->validate([
            'board_id' => ['nullable', 'string', 'max:64', 'regex:/^\d+$/'],
            'daily' => ['required', 'integer', 'between:1,50'],
            'enabled' => ['boolean'],
            'activities' => ['boolean'],
            'attractions' => ['boolean'],
        ]);
        Setting::put('pinterest_activities', $request->boolean('activities') ? '1' : '0');
        // formda yoksa (eski form) yer ayarı değişmez
        if ($request->has('attractions')) {
            Setting::put('pinterest_attractions', $request->boolean('attractions') ? '1' : '0');
        }
        // boş: otomatik pano (TripSpoiler Travel Guides) ilk gönderimde açılır / bulunur
        Setting::put('pinterest_board_id', $data['board_id'] ?? null);
        try {
            $boardName = $data['board_id'] ? (collect($this->pinterest->boards())->firstWhere('id', $data['board_id'])['name'] ?? null) : null;
        } catch (\Throwable) {
            $boardName = null; // ad sadece gösterim için; Pinterest'e ulaşılamasa da ayar kaydedilir
        }
        Setting::put('pinterest_board_name', $boardName);
        Setting::put('pinterest_daily', (string) $data['daily']);
        Setting::put('pinterest_enabled', $request->boolean('enabled') ? '1' : '0');
        if ($request->boolean('enabled')) {
            Setting::put('pinterest_trial_blocked', null); // yeniden açıldı: Standard erişim geldiği varsayılır
        }

        return back()->with('success', $request->boolean('enabled')
            ? (Pinterest::activitiesEnabled() || Pinterest::attractionsEnabled()
                ? __('Kaydedildi. Yayındaki bloglar, yerler ve aktiviteler günde toplam :count tane sırayla gönderilecek (bloglar önce).', ['count' => $data['daily']])
                : __('Kaydedildi. Yayındaki bloglar günde :count tane sırayla gönderilecek.', ['count' => $data['daily']]))
            : __('Kaydedildi. Otomatik gönderim kapalı.'));
    }

    /** Gönderilemeyen blogların hata kayıtlarını siler: hepsi hemen yeniden sıraya girer */
    public function retryFailed()
    {
        $count = PinterestPin::failed()->distinct()->count('blog_id') + PinterestPin::failed()->distinct()->count('activity_id')
            + PinterestPin::failed()->distinct()->count('attraction_id');
        PinterestPin::failed()->delete();

        return back()->with('success', __(':count kayıt tekrar sıraya alındı.', ['count' => $count]));
    }

    /** Blog düzenleme sayfasından elle gönder: sadece hiç gönderilmemiş ve kapak resmi olan blog */
    public function send(Blog $blog)
    {
        if (!Pinterest::connected()) {
            return back()->with('error', __('Önce Yönetim › Pinterest\'ten bağlan.'));
        }
        if ($blog->pinterestPins()->whereNotNull('pin_id')->exists()) {
            return back()->with('error', __('Bu blog zaten Pinterest\'e gönderildi; aynı blog tekrar gönderilmez.'));
        }
        if (!$blog->cover_path) {
            return back()->with('error', __('Pinterest\'e gitmesi için kapak resmi gerekli.'));
        }
        $pin = $this->pinterest->send($blog, manual: true);
        if (!$pin->exists && Pinterest::isTrialError((string) $pin->error)) {
            return back()->with('error', __('Pinterest uygulaman hâlâ "Trial" erişimde; gerçek pin açılamıyor. Pinterest\'te "Erişimi yükseltin" ile Standard erişim iste. Otomatik gönderim onay gelene kadar durduruldu.'));
        }
        if ($pin->pin_id) {
            Setting::put('pinterest_trial_blocked', null);
        }

        return back()->with($pin->pin_id ? 'success' : 'error', $pin->pin_id
            ? __('Blog Pinterest\'e gönderildi.')
            : __('Gönderilemedi: :error', ['error' => $pin->error]));
    }

    /** Aktiviteyi sırayı beklemeden gönder: sadece hiç gönderilmemiş ve resmi olan */
    public function sendActivity(\App\Models\Activity $activity)
    {
        if (!Pinterest::connected()) {
            return back()->with('error', __('Önce Yönetim › Pinterest\'ten bağlan.'));
        }
        $pin = $this->pinterest->sendActivity($activity, manual: true);
        if (!$pin->exists && Pinterest::isTrialError((string) $pin->error)) {
            return back()->with('error', __('Pinterest uygulaman hâlâ "Trial" erişimde; gerçek pin açılamıyor. Pinterest\'te "Erişimi yükseltin" ile Standard erişim iste. Otomatik gönderim onay gelene kadar durduruldu.'));
        }
        if ($pin->pin_id) {
            Setting::put('pinterest_trial_blocked', null);
        }

        return back()->with($pin->pin_id ? 'success' : 'error', $pin->pin_id
            ? __('Aktivite Pinterest\'e gönderildi.')
            : __('Gönderilemedi: :error', ['error' => $pin->error]));
    }

    /** Yer sayfasını sırayı beklemeden gönder: sadece hiç gönderilmemiş ve resmi olan */
    public function sendAttraction(\App\Models\Attraction $attraction)
    {
        if (!Pinterest::connected()) {
            return back()->with('error', __('Önce Yönetim › Pinterest\'ten bağlan.'));
        }
        $pin = $this->pinterest->sendAttraction($attraction, manual: true);
        if (!$pin->exists && Pinterest::isTrialError((string) $pin->error)) {
            return back()->with('error', __('Pinterest uygulaman hâlâ "Trial" erişimde; gerçek pin açılamıyor. Pinterest\'te "Erişimi yükseltin" ile Standard erişim iste. Otomatik gönderim onay gelene kadar durduruldu.'));
        }
        if ($pin->pin_id) {
            Setting::put('pinterest_trial_blocked', null);
        }

        return back()->with($pin->pin_id ? 'success' : 'error', $pin->pin_id
            ? __('Yer Pinterest\'e gönderildi.')
            : __('Gönderilemedi: :error', ['error' => $pin->error]));
    }
}
