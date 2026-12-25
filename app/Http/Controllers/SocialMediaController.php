<?php

namespace App\Http\Controllers;

use App\Models\SocialPost;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Yönetim › Social Media: ChatGPT bağlantısının (/mcp/social, log_social_post) kaydettiği Instagram / TikTok paylaşımları.
 * Görseller kayıttaki adreslerinden (image_url) doğrudan gösterilir; indirilmez, kopyalanmaz, silinmez.
 * Saati gelen planlı kayıtları panel kendisi paylaşır ve durumu yazar (SocialPublisher); gerekirse elle güncellenir (update), "Şimdi paylaş" (publishNow).
 * Aynı yazının Instagram ve TikTok kayıtları tek kartta toplanır. Liste ve takvim görünümü; tarih / platform / durum filtresi.
 */
class SocialMediaController extends Controller
{
    /** Durum filtresi: kayıttaki durumlar + "planlanan saat geçti, durum bildirilmedi" */
    public const STATUS_FILTERS = ['scheduled', 'overdue', 'published', 'failed', 'cancelled'];

    private const GROUPS_PER_PAGE = 12;

    public function index(Request $request)
    {
        $filters = $request->validate([
            'view' => ['nullable', 'in:list,calendar'],
            'platform' => ['nullable', 'in:' . implode(',', SocialPost::PLATFORMS)],
            'status' => ['nullable', 'in:' . implode(',', self::STATUS_FILTERS)],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
            'month' => ['nullable', 'date_format:Y-m'],
        ]);
        $view = $filters['view'] ?? 'list';
        $tz = config('app.timezone');

        $query = SocialPost::query()->with('blog:id,title,slug')
            ->when($filters['platform'] ?? null, fn ($q, $p) => $q->where('platform', $p))
            ->when($filters['status'] ?? null, fn ($q, $s) => $s === 'overdue' ? $q->overdue() : $q->where('status', $s));

        if ($view === 'calendar') {
            $month = isset($filters['month'])
                ? Carbon::createFromFormat('!Y-m', $filters['month'], $tz)
                : (isset($filters['from']) ? Carbon::parse($filters['from'], $tz)->startOfMonth() : now($tz)->startOfMonth());
            $posts = $this->between($query, $month->copy()->startOfMonth(), $month->copy()->endOfMonth())->get();

            $data = ['month' => $month, 'days' => $this->calendar($month, $posts)];
        } else {
            $from = isset($filters['from']) ? Carbon::parse($filters['from'], $tz)->startOfDay() : null;
            $to = isset($filters['to']) ? Carbon::parse($filters['to'], $tz)->endOfDay() : null;
            // başlangıç seçildiyse o günden ileri doğru (en yakın tarih üstte); yoksa en yeni üstte
            $ascending = $from !== null;
            $posts = $this->between($query, $from, $to, $ascending)->limit(2000)->get();

            $groups = self::group($posts, $ascending);
            if (! $ascending) {
                // tarih seçilmediyse: bugünden ileriye doğru (bugün üstte), geçmiş paylaşımlar altta en yeniden eskiye
                $today = now($tz)->startOfDay();
                [$upcoming, $past] = $groups->partition(fn ($g) => $g['date'] && $g['date']->gte($today));
                $groups = $upcoming->sortBy(fn ($g) => $g['upcoming']->timestamp)->values()->concat($past->values());
            }
            $page = LengthAwarePaginator::resolveCurrentPage();
            $data = ['groups' => new LengthAwarePaginator($groups->forPage($page, self::GROUPS_PER_PAGE)->values(), $groups->count(),
                self::GROUPS_PER_PAGE, $page, ['path' => $request->url(), 'query' => $request->query()])];
        }

        return view('admin.social-media.index', $data + [
            'view' => $view,
            'filters' => $filters,
            'stats' => self::stats(),
            'connections' => [
                'instagram' => ['connected' => \App\Services\Instagram::connected(), 'url' => route('instagram.index')],
                'tiktok' => ['connected' => \App\Services\Social\SocialPublisher::connected('tiktok'), 'paused' => \App\Services\Social\SocialPublisher::paused('tiktok'), 'url' => route('tiktok.index')],
            ],
            'resultCount' => $posts->count(),
        ]);
    }

    /** Elle durum güncelleme: durum, gerçekleşen yayın zamanı, gönderi linki, hata notu. Görsel ve planlanan zaman değişmez. */
    public function update(Request $request, SocialPost $post)
    {
        $data = $request->validate([
            'status' => ['required', 'in:' . implode(',', SocialPost::STATUSES)],
            'published_at' => ['nullable', 'date'],
            'post_url' => ['nullable', 'url:https', 'max:1000'],
            'error' => ['nullable', 'string', 'max:2000'],
        ]);

        $published = $data['status'] === 'published';
        $post->status = $data['status'];
        // gerçekleşen zaman yalnızca yayınlandıysa; boş bırakılırsa eski değer (yoksa planlanan zaman) kalır
        $post->published_at = $published
            ? (filled($data['published_at'] ?? null) ? Carbon::parse($data['published_at'], config('app.timezone')) : ($post->published_at ?? $post->shared_at))
            : null;
        $post->post_url = $data['post_url'] ?? null;
        $post->error = $data['status'] === 'failed' ? ($data['error'] ?? null) : null;
        $post->save();

        // güncellenen yazının satırı açık gelsin
        return back()->with('success', __('Paylaşım durumu güncellendi.'))->with('social_open', $post->blog_id ? 'blog-' . $post->blog_id : 'post-' . $post->id);
    }

    /** "Şimdi paylaş": planlı paylaşımı saatini beklemeden Instagram / TikTok'a gönderir */
    public function publishNow(SocialPost $post, \App\Services\Social\SocialPublisher $publisher)
    {
        $open = $post->blog_id ? 'blog-' . $post->blog_id : 'post-' . $post->id;
        try {
            $result = $publisher->publishNow($post);
        } catch (\Throwable $e) {
            return back()->with('error', $e->getMessage())->with('social_open', $open);
        }
        $post->refresh();
        $message = match ($result) {
            'published' => __(':platform\'da yayınlandı.', ['platform' => \App\Services\Social\SocialPublisher::label($post->platform)]),
            'failed' => __('Gönderilemedi: :error', ['error' => $post->error]),
            default => $post->error
                ? __('Gönderilemedi, :min dakika sonra tekrar denenecek: :error', ['min' => \App\Services\Social\SocialPublisher::RETRY_MINUTES, 'error' => $post->error])
                : ($post->platform === 'tiktok' && str_starts_with((string) $post->external_id, 'publish:')
                    ? __('TikTok gönderiyi işliyor; birkaç dakika içinde yayına girer.')
                    : __('Bu paylaşım şu an zaten gönderiliyor; birkaç dakika sonra sayfayı yenile.')),
        };

        return back()->with($result === 'published' || ($result === 'waiting' && !$post->error) ? 'success' : 'error', $message)->with('social_open', $open);
    }

    /** Sayılar (filtreden bağımsız) */
    public static function stats(): array
    {
        $byStatus = SocialPost::query()->selectRaw('status, COUNT(*) as n')->groupBy('status')->pluck('n', 'status');

        return [
            'total' => (int) $byStatus->sum(),
            'published' => (int) ($byStatus['published'] ?? 0),
            'scheduled' => (int) ($byStatus['scheduled'] ?? 0),
            'failed' => (int) ($byStatus['failed'] ?? 0),
            'cancelled' => (int) ($byStatus['cancelled'] ?? 0),
            'overdue' => SocialPost::overdue()->count(),
        ];
    }

    /** Tarih aralığı planlanan zamana göre (planı olmayan kayıtta kayıt zamanı) */
    private function between($query, ?Carbon $from, ?Carbon $to, bool $ascending = false)
    {
        $date = 'COALESCE(shared_at, created_at)';

        return $query
            ->when($from, fn ($q) => $q->whereRaw("{$date} >= ?", [$from->format('Y-m-d H:i:s')]))
            ->when($to, fn ($q) => $q->whereRaw("{$date} <= ?", [$to->format('Y-m-d H:i:s')]))
            ->orderByRaw("{$date} " . ($ascending ? 'ASC' : 'DESC'))->orderBy('id', $ascending ? 'asc' : 'desc');
    }

    /**
     * Aynı yazının kayıtları tek grupta (Instagram + TikTok); yazısı silinmiş kayıt tek başına.
     *
     * @return Collection<int, array{key: string, blog: ?\App\Models\Blog, posts: Collection, images: list<string>, date: ?Carbon}>
     */
    public static function group(Collection $posts, bool $ascending = false): Collection
    {
        return $posts->groupBy(fn (SocialPost $p) => $p->blog_id ? 'blog-' . $p->blog_id : 'post-' . $p->id)
            ->map(function (Collection $items, string $key) use ($ascending) {
                // önce Instagram, sonra TikTok; ana görsel ilk kaydınki
                $items = $items->sortBy(fn (SocialPost $p) => [array_search($p->platform, SocialPost::PLATFORMS), -($p->shared_at?->timestamp ?? 0)])->values();

                return [
                    'key' => $key,
                    'blog' => $items->first()->blog,
                    'posts' => $items,
                    'images' => $items->pluck('image_url')->filter()->unique()->values()->all(),
                    'date' => $items->map(fn (SocialPost $p) => $p->shared_at ?? $p->created_at)->filter()->{$ascending ? 'min' : 'max'}(),
                    // bugünden sonraki en yakın paylaşım (yoksa null)
                    'upcoming' => $items->map(fn (SocialPost $p) => $p->shared_at ?? $p->created_at)->filter(fn ($d) => $d->gte(now()->startOfDay()))->min(),
                ];
            })
            ->sortBy(fn ($g) => $g['date']?->timestamp ?? 0, SORT_REGULAR, ! $ascending)
            ->values();
    }

    /**
     * Ay takvimi: pazartesiden başlayan haftalar; her gün o günün kayıtları yazıya göre gruplu.
     *
     * @return list<array{date: Carbon, inMonth: bool, groups: Collection}>
     */
    private function calendar(Carbon $month, Collection $posts): array
    {
        $tz = config('app.timezone');
        $byDay = $posts->groupBy(fn (SocialPost $p) => ($p->shared_at ?? $p->created_at)->copy()->setTimezone($tz)->format('Y-m-d'));
        $start = $month->copy()->startOfMonth()->startOfWeek(Carbon::MONDAY);
        $end = $month->copy()->endOfMonth()->endOfWeek(Carbon::SUNDAY);

        $days = [];
        for ($day = $start->copy(); $day <= $end; $day->addDay()) {
            $days[] = [
                'date' => $day->copy(),
                'inMonth' => $day->month === $month->month,
                'groups' => self::group(($byDay[$day->format('Y-m-d')] ?? collect())->values())
                    ->sortBy(fn ($g) => $g['posts']->min(fn ($p) => $p->shared_at?->timestamp ?? 0))->values(),
            ];
        }

        return $days;
    }
}
