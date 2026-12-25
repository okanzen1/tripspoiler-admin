<?php

namespace App\Http\Controllers;

use App\Models\Activity;
use App\Models\Attraction;
use App\Models\Blog;
use App\Models\CityGuideSection;
use App\Models\HotelChoice;
use App\Models\PartnerLink;
use App\Services\ImageUploader;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Yönetim › Resim üretim merkezi: ChatGPT, Gemini, Flow ve AI Mode hangi gün ne kadar resim üretti, takıldı mı, hata verdi mi;
 * iki sıra (tarayıcıdaki sıra, resources/js/image-center.js), son işler (küçük resim + kayda bağlantı), betiği kur / güncelle.
 */
class ImageCenterController extends Controller
{
    public const ENGINES = ['chatgpt' => 'ChatGPT', 'gemini' => 'Gemini', 'flow' => 'Flow', 'aimode' => 'AI Mode'];

    public function index(Request $request)
    {
        abort_unless(self::allowed(), 403);
        $ready = Schema::hasTable('image_generation_logs');
        $day = rescue(fn () => Carbon::createFromFormat('Y-m-d', (string) $request->query('gun'))->startOfDay(), null, false) ?? now()->startOfDay();
        if ($day->isFuture()) {
            $day = now()->startOfDay();
        }

        $counts = fn ($from, $to) => $ready
            ? DB::table('image_generation_logs')->whereBetween('created_at', [$from, $to])
                ->selectRaw('engine, status, count(*) as total')->groupBy('engine', 'status')->get()
                ->groupBy('engine')->map(fn ($rows) => $rows->pluck('total', 'status'))
            : collect();

        // Son 14 gün şeridi: gün başına ChatGPT / Gemini kaydedilen ve sorunlu (hata + takılma + sınır) sayısı
        $days = collect();
        if ($ready) {
            $rows = DB::table('image_generation_logs')->where('created_at', '>=', now()->subDays(13)->startOfDay())
                ->selectRaw('DATE(created_at) as day, engine, status, count(*) as total')->groupBy('day', 'engine', 'status')->get();
            foreach (range(13, 0) as $back) {
                $date = now()->subDays($back)->toDateString();
                $mine = $rows->where('day', $date);
                $days->push([
                    'date' => $date,
                    'chatgpt' => (int) $mine->where('engine', 'chatgpt')->where('status', 'saved')->sum('total'),
                    'gemini' => (int) $mine->where('engine', 'gemini')->where('status', 'saved')->sum('total'),
                    'flow' => (int) $mine->where('engine', 'flow')->where('status', 'saved')->sum('total'),
                    'aimode' => (int) $mine->where('engine', 'aimode')->where('status', 'saved')->sum('total'),
                    'problems' => (int) $mine->where('status', '!=', 'saved')->sum('total'),
                ]);
            }
        }

        $logs = $ready
            ? DB::table('image_generation_logs')->whereBetween('created_at', [$day, $day->copy()->endOfDay()])->orderByDesc('id')->limit(500)->get()
            : collect();

        return view('admin.image-center.index', [
            'engines' => self::ENGINES,
            'day' => $day,
            'isToday' => $day->isToday(),
            'today' => $counts($day, $day->copy()->endOfDay()),
            'week' => $counts($day->copy()->subDays(6), $day->copy()->endOfDay()),
            'days' => $days,
            'logs' => $logs,
            'targets' => $this->targets($logs),
            'version' => preg_match('/@version\s+([\d.]+)/', (string) @file_get_contents(public_path('tripspoiler-chatgpt.user.js')), $m) ? $m[1] : null,
        ]);
    }

    /**
     * Her kaydın şu anki resmi ve düzenleme sayfası: "type:id" → [thumb, edit].
     * Toplu çekilir (satır başına sorgu yok); silinmiş kayıtlar boş kalır.
     */
    private function targets($logs): array
    {
        $out = [];
        foreach ($logs->groupBy('type') as $type => $rows) {
            $ids = $rows->pluck('model_id')->unique()->all();
            $models = match ($type) {
                'blog' => Blog::whereIn('id', $ids)->get(),
                'section' => CityGuideSection::with('city')->whereIn('id', $ids)->get(),
                'attraction' => Attraction::whereIn('id', $ids)->get(),
                'activity' => Activity::with(['images' => fn ($q) => $q->reorder()->latest('id')])->whereIn('id', $ids)->get(),
                'partner_link' => PartnerLink::with('city')->whereIn('id', $ids)->get(),
                'hotel' => HotelChoice::with('city')->whereIn('id', $ids)->get(),
                default => collect(),
            };
            foreach ($models as $model) {
                // küçük kopya (1280 px) hem küçük resim hem büyütme için yeter
                $thumb = match (true) {
                    $model instanceof Activity => $model->images->first()?->url('sm'),
                    $model instanceof PartnerLink, $model instanceof HotelChoice => $model->imageUrl('sm'),
                    $model instanceof Blog => ImageUploader::url($model->cover_path, 'sm'),
                    default => ImageUploader::url($model->image_path, 'sm'),
                };
                $edit = rescue(fn () => match (true) {
                    $model instanceof Blog => route('blogs.edit', $model),
                    $model instanceof Attraction => route('attractions.edit', $model),
                    $model instanceof Activity => route('activities.edit', $model),
                    $model instanceof CityGuideSection => route('city-guides.show', $model->city_id),
                    $model instanceof PartnerLink => route('partner-links.index'),
                    $model instanceof HotelChoice => $model->city_id ? route('hotels.show', $model->city_id) : route('hotels.general'),
                    default => null,
                }, null, false);
                // Sitede göründüğü sayfa (İngilizce): rehber alanı ve partner linki şehir sayfasında görünür
                $path = fn (string $kind, ?string $slug) => $slug ? config('site.url') . strtr(config("site.paths.{$kind}"), ['{locale}' => 'en', '{slug}' => $slug]) : null;
                $site = rescue(fn () => match (true) {
                    $model instanceof Blog => $path('blog', $model->slug),
                    $model instanceof Activity => $path('activity', $model->slug),
                    $model instanceof Attraction => $path('attraction', $model->slug),
                    $model instanceof CityGuideSection => $path('city', $model->city?->slug),
                    $model instanceof PartnerLink => $model->city ? $path('city', $model->city->slug) : config('site.url') . '/en/activities',
                    $model instanceof HotelChoice => $model->city ? \App\Support\HotelFirms::siteUrl($model->city) : config('site.url') . '/en/hotels',
                    default => null,
                }, null, false);
                $out[$type . ':' . $model->getKey()] = ['thumb' => $thumb, 'edit' => $edit, 'site' => $site];
            }
        }

        return $out;
    }

    /** Resim üretimi sadece site sahibinin hesabında (1 numaralı kullanıcı; .env IMAGE_OWNER_ID ile değişir) */
    public static function allowed(): bool
    {
        return (int) auth()->id() === (int) env('IMAGE_OWNER_ID', 1);
    }

    /** Yönetim kartındaki kısa durum: bugün kaç resim */
    public static function stat(): string
    {
        if (!Schema::hasTable('image_generation_logs')) {
            return __('Resim üretimi');
        }
        $saved = DB::table('image_generation_logs')->where('created_at', '>=', now()->startOfDay())->where('status', 'saved')->count();

        return __('Bugün :n resim', ['n' => $saved]);
    }
}
