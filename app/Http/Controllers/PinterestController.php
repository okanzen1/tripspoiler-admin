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

        // tekrar pin sırası (2., 3.… pin): her kayıt kaç kez gitti, sıradaki pini en erken ne zaman; en yakını önce
        $repins = collect();
        if (Pinterest::perItem() > 1) {
            foreach (['blog' => __('Blog'), 'attraction' => __('Yer'), 'activity' => __('Aktivite')] as $type => $kind) {
                if (($type === 'activity' && !Pinterest::activitiesEnabled()) || ($type === 'attraction' && !Pinterest::attractionsEnabled())) {
                    continue;
                }
                foreach (Pinterest::repinQuery($type, false)->limit(150)->get() as $item) {
                    if (($left = Pinterest::remaining($item)) > 0) {
                        $repins->push(['item' => $item, 'type' => $type, 'kind' => $kind, 'count' => (int) $item->pinterest_sent_count,
                            'left' => $left, 'next' => Pinterest::nextAllowedAt($item), 'last' => \Illuminate\Support\Carbon::parse($item->pinterest_last_at)]);
                    }
                }
            }
            $repins = $repins->sortBy(fn ($r) => [$r['next']->timestamp, $r['count']])->take(150)->values();
        }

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
            'perItem' => Pinterest::perItem(),
            'perItemMax' => Pinterest::PER_ITEM_MAX,
            'dailyMax' => Pinterest::DAILY_MAX,
            'dailyDefault' => Pinterest::DAILY_DEFAULT,
            'minGap' => Pinterest::MIN_GAP_DAYS,
            'singleGap' => Pinterest::SINGLE_IMAGE_GAP_DAYS,
            'countryBoards' => Pinterest::countryBoards(),
            'repins' => $repins,
            'repinDue' => $repins->filter(fn ($r) => !$r['next']->isFuture())->count(),
            'sentPins' => PinterestPin::sent()->count(),
            'sentPinsBy' => PinterestPin::sent()->selectRaw("CASE WHEN activity_id IS NOT NULL THEN 'activity' WHEN attraction_id IS NOT NULL THEN 'attraction' ELSE 'blog' END AS k, COUNT(*) AS n")->groupBy('k')->pluck('n', 'k'),
            'pausedUntil' => Pinterest::pausedUntil(),
            'pauseReason' => Pinterest::pauseReason(),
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
            'daily' => ['required', 'integer', 'between:1,' . Pinterest::DAILY_MAX],
            'per_item' => ['nullable', 'integer', 'between:1,' . Pinterest::PER_ITEM_MAX],
            'country_boards' => ['boolean'],
            'enabled' => ['boolean'],
            'activities' => ['boolean'],
            'attractions' => ['boolean'],
        ]);
        Setting::put('pinterest_activities', $request->boolean('activities') ? '1' : '0');
        // formda yoksa (eski form) yer ayarı değişmez
        if ($request->has('attractions')) {
            Setting::put('pinterest_attractions', $request->boolean('attractions') ? '1' : '0');
        }
        // formda yoksa (eski form) kayıt başı pin sayısı ve ülke panosu ayarı değişmez
        if (filled($data['per_item'] ?? null)) {
            Setting::put('pinterest_per_item', (string) $data['per_item']);
        }
        if ($request->has('country_boards')) {
            Setting::put('pinterest_country_boards', $request->boolean('country_boards') ? '1' : '0');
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

    /** Blog düzenleme sayfasından / panelden elle gönder: sıradaki pini (aynı kurallar: resim, 14 gün aralık, kayıt başı sınır) */
    public function send(Blog $blog)
    {
        return $this->sendNow($blog, __('Blog Pinterest\'e gönderildi.'));
    }

    /** Aktiviteyi sırayı beklemeden gönder (aynı kurallar) */
    public function sendActivity(\App\Models\Activity $activity)
    {
        return $this->sendNow($activity, __('Aktivite Pinterest\'e gönderildi.'));
    }

    /** Yer sayfasını sırayı beklemeden gönder (aynı kurallar) */
    public function sendAttraction(\App\Models\Attraction $attraction)
    {
        return $this->sendNow($attraction, __('Yer Pinterest\'e gönderildi.'));
    }

    /** Pinterest uyarısıyla duran sırayı hemen devam ettirir */
    public function resume()
    {
        Pinterest::resume();

        return back()->with('success', __('Pinterest sırası yeniden başladı.'));
    }

    private function sendNow(Blog|\App\Models\Activity|\App\Models\Attraction $item, string $success)
    {
        if (!Pinterest::connected()) {
            return back()->with('error', __('Önce Yönetim › Pinterest\'ten bağlan.'));
        }
        // kurala uymuyorsa (resim yok, çok erken, hak dolu) Pinterest'e gitmez, kayıt da tutulmaz
        $pin = $this->pinterest->sendItem($item, manual: true);
        if (!$pin->exists && Pinterest::isTrialError((string) $pin->error)) {
            return back()->with('error', __('Pinterest uygulaman hâlâ "Trial" erişimde; gerçek pin açılamıyor. Pinterest\'te "Erişimi yükseltin" ile Standard erişim iste. Otomatik gönderim onay gelene kadar durduruldu.'));
        }
        if ($pin->pin_id) {
            Setting::put('pinterest_trial_blocked', null);
        }

        return back()->with($pin->pin_id ? 'success' : 'error', $pin->pin_id
            ? $success . ($pin->round > 1 ? ' ' . __('(:n. pin: yeni resim ve yeni başlıkla)', ['n' => $pin->round]) : '')
            : __('Gönderilemedi: :error', ['error' => $pin->error]));
    }
}
