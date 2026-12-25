<?php

namespace App\Http\Controllers;

use App\Enums\ActivityType;
use App\Http\Requests\ActivityRequest;
use App\Models\Activity;
use App\Models\AffiliateClick;
use App\Models\City;
use App\Models\Country;
use App\Support\FaqSync;
use App\Support\ReviewSync;
use App\Models\Partner;
use App\Services\ImageUploader;
use App\Support\HtmlSanitizer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ActivityController extends Controller
{
    public function __construct(private ImageUploader $uploader) {}

    public function index(Request $request)
    {
        $search = trim((string) $request->get('search'));
        $status = in_array($request->get('status'), ['active', 'passive'], true) ? $request->get('status') : null;
        $cityId = $request->integer('city') ?: null;
        $partnerId = $request->integer('partner') ?: null;
        $type = ActivityType::tryFrom((string) $request->get('type'));
        $popular = in_array($request->get('popular'), ['yes', 'no'], true) ? $request->get('popular') : null;
        $image = in_array($request->get('image'), ['yes', 'no', 'partial'], true) ? $request->get('image') : null;
        $blog = in_array($request->get('blog'), ['yes', 'no'], true) ? $request->get('blog') : null;

        // Durum dışındaki filtreler; sekmelerdeki sayılar (Tümü/Yayında/Pasif) da bunlara göre sayılır
        $filtered = fn () => Activity::query()
            ->when($search, fn ($q) => $q->where(fn ($q) => $q->where('name->en', 'like', "%{$search}%")->orWhere('slug', 'like', "%{$search}%")))
            ->when($cityId, fn ($q) => $q->where('city_id', $cityId))
            ->when($partnerId, fn ($q) => $q->where('partner_id', $partnerId))
            ->when($type, fn ($q) => $q->where('type', $type))
            ->when($popular, fn ($q) => $q->where('is_popular', $popular === 'yes'))
            ->when($blog, fn ($q) => $blog === 'no' ? $q->doesntHave('blogs') : $q->has('blogs'))
            ->when($image, fn ($q) => match ($image) {
                'no' => $q->doesntHave('images'),
                'partial' => $q->has('images', '<', \App\Support\QuickCover::ACTIVITY_SLOTS)->has('images')->whereHas('partner', fn ($p) => $p->where('name', 'like', '%GetYourGuide%')),
                default => $q->has('images'),
            });

        $activities = $filtered()->with(['city.country', 'partner', 'cover'])->withCount(['images', 'blogs'])
            ->when($status, fn ($q) => $q->where('active', $status === 'active'))
            ->orderBy('city_id')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->paginate(25)
            ->withQueryString();

        $clicks = AffiliateClick::human()->whereIn('activity_id', $activities->pluck('id'))
            ->where('created_at', '>=', now()->subDays(30)->startOfDay())
            ->selectRaw('activity_id, COUNT(*) as total')->groupBy('activity_id')->pluck('total', 'activity_id');

        // Şehir içindeki sıra (sitede aktiviteler bu sırayla listelenir); filtre olsa da gerçek sıra numarası
        $positions = [];
        foreach (Activity::orderBy('city_id')->orderBy('sort_order')->orderBy('id')->get(['id', 'city_id'])->groupBy('city_id') as $group) {
            foreach ($group->values() as $i => $item) {
                $positions[$item->id] = $i + 1;
            }
        }

        // "Eksik resimleri ChatGPT'de üret": süzgece uyan bütün resimsiz aktiviteler, her birine 6 resim
        // (1. kapak, kalanlar farklı açılar; resources/js/ai-image.js). Resmi olanlara dokunulmaz.
        // Yarım kalanlar da (ör. 4 resimde ChatGPT sınırı doldu) kalan sıralarla tamamlanır; gerçek partner fotoğrafı olanlara dokunulmaz
        $slots = \App\Support\QuickCover::ACTIVITY_SLOTS;
        // Sadece tarif için gerekenler okunur (uzun açıklamalar bütün dillerde okununca sayfa 20+ sn sürüyordu)
        $imageJobs = $filtered()->select(['id', 'city_id', 'partner_id', 'sort_order', 'name', 'highlights'])
            ->with(['city:id,name', 'partner:id,name'])->withCount('images')->orderBy('city_id')->orderBy('sort_order')->get()
            ->filter(fn (Activity $activity) => $activity->images_count === 0 || ($activity->images_count < $slots && self::aiGallery($activity)))
            // Sıkıştırılmış: aktivite başına bir satır [id, başlık, tarif bilgisi, eksik sıralar]; tarayıcı işlere kendisi açar
            // (her resim için ayrı satır yazınca 1600 aktivitede sayfa 10+ MB oluyordu). resources/js/ai-image.js unpackJobs
            ->map(fn (Activity $activity) => self::packedJob($activity, range($activity->images_count + 1, $slots)))->values();
        $imageJobs = ['p' => url('chatgpt-resim/activity') . '/', 'j' => $imageJobs];

        return view('admin.activities.index', [
            'readyDraftCount' => self::readyDrafts()->count(),
            'imageJobs' => $imageJobs,
            'activities' => $activities,
            'positions' => $positions,
            'clicks' => $clicks,
            'search' => $search,
            'status' => $status,
            'cityId' => $cityId,
            'partnerId' => $partnerId,
            'type' => $type,
            'popular' => $popular,
            'image' => $image,
            'blog' => $blog,
            'filterPartners' => Partner::whereHas('activities')->orderBy('name')->pluck('name', 'id'),
            'filterCities' => City::with('country')->whereHas('activities')->orderBy('name')->get(),
            'activeCount' => Activity::active()->count(),
            'totalCount' => Activity::count(),
            'filteredActive' => $filtered()->where('active', true)->count(),
            'filteredTotal' => $filtered()->count(),
        ]);
    }

    /**
     * Taslakta olup resimleri hazır olanlar: GetYourGuide ürünlerinde 6 resmin hepsi, diğerlerinde en az 1 resim.
     * "Resmi tamamlananları yayına al" kartı bunları yayına alır (yayına almayı kullanıcı yapar, kendiliğinden olmaz).
     */
    public static function readyDrafts()
    {
        $slots = \App\Support\QuickCover::ACTIVITY_SLOTS;

        return Activity::where('active', false)->has('images')
            ->where(fn ($q) => $q->whereDoesntHave('partner', fn ($p) => $p->where('name', 'like', '%GetYourGuide%'))
                ->orWhereHas('images', null, '>=', $slots));
    }

    public function publishReady(Request $request)
    {
        $count = self::readyDrafts()->update(['active' => true]);

        return back()->with('success', __(':n aktivite yayına alındı.', ['n' => $count]));
    }

    /**
     * Resimleri tamamen ChatGPT'de üretilen aktiviteler: partnerin fotoğraflarını kullanamadığımız (GetYourGuide) ürünler.
     * Bunlarda 6'dan az resim "yarım kaldı" demektir; Megapass gibi gerçek fotoğraflı ürünlerde değil.
     */
    public static function aiGallery(Activity $activity): bool
    {
        return str_contains(strtolower((string) $activity->partner?->name), 'getyourguide');
    }

    /**
     * ChatGPT resim işleri: her sıra (slot) ayrı iş; 1 = kapak (blog kapağıyla aynı tarif), 2+ = galeri, farklı açı.
     *
     * @param  int[]  $slots
     */
    /** Toplu liste için tek satır: [id, başlık, tarif bilgisi, sıralar] (imageJobs ile aynı içerik, tekrarsız) */
    public static function packedJob(Activity $activity, array $slots): array
    {
        $job = self::imageJobs($activity, [1])[0];

        return [$activity->id, $job['title'], $job['context'], array_values($slots)];
    }

    public static function imageJobs(Activity $activity, array $slots): array
    {
        $title = $activity->getTranslation('name', 'en', false);
        // Galeri resimleri farklı duraklar göstersin diye öne çıkanların ilk 4 satırı da tarife eklenir
        $highlights = collect(preg_split('/\R/', (string) $activity->getTranslation('highlights', 'en', false)))
            ->map(fn ($line) => trim($line))->filter()->take(4)->implode('; ');
        $context = collect([$activity->city ? 'City: ' . $activity->city->name : '', $highlights ? 'Highlights: ' . $highlights : ''])->filter()->implode(' | ');

        return array_map(fn (int $slot) => [
            'key' => route('chatgpt-image.status', ['activity', $activity->id, 'slot' => $slot]),
            'title' => $title,
            'context' => $context,
            'variant' => $slot,
        ], $slots);
    }

    public function create()
    {
        return view('admin.activities.form', $this->formData(new Activity(['type' => 'product', 'active' => false])));
    }

    public function store(ActivityRequest $request)
    {
        $activity = DB::transaction(function () use ($request) {
            $activity = new Activity();
            $this->fill($activity, $request);
            $activity->sort_order = (int) Activity::where('city_id', $activity->city_id)->max('sort_order') + 1;
            $activity->save();
            $this->syncImages($activity, $request);
            $this->syncFaqs($activity, $request);
            ReviewSync::sync($activity, $request->validated('reviews') ?? []);

            return $activity;
        });

        // Eklenen kaydın sayfasında kal: hemen diğer dillere çevrilebilsin
        return redirect()->route('activities.edit', $activity)->with('success', __('":name" eklendi.', ['name' => $activity->name]) . ' ' . __('Şimdi yukarıdaki Çeviriler kutusundan diğer dillere çevirebilirsin.'));
    }

    public function edit(Activity $activity)
    {
        return view('admin.activities.form', $this->formData($activity->load(['images', 'faqs', 'reviews'])));
    }

    public function update(ActivityRequest $request, Activity $activity)
    {
        DB::transaction(function () use ($request, $activity) {
            $oldCity = $activity->city_id;
            $this->fill($activity, $request);

            // Şehir değişirse yeni şehrin sonuna eklenir
            // (formdan gelen şehir yazı "1", kayıttaki sayı 1: sayı olarak karşılaştır, yoksa her kayıtta en sona düşer)
            if ((int) $activity->city_id !== (int) $oldCity) {
                $activity->sort_order = (int) Activity::where('city_id', $activity->city_id)->max('sort_order') + 1;
            }

            $activity->save();
            $this->syncImages($activity, $request);
            $this->syncFaqs($activity, $request);
            ReviewSync::sync($activity, $request->validated('reviews') ?? []);
        });

        return redirect()->route('activities.edit', $activity)->with('success', __('Değişiklikler kaydedildi.'));
    }

    public function destroy(Activity $activity)
    {
        if ($activity->clicks()->exists()) {
            return back()->with('error', __('Bu aktivitenin tıklama geçmişi var; silmek yerine pasif yap.'));
        }

        // Görseller ActivityImage silinirken dosyalarıyla birlikte gider
        DB::transaction(function () use ($activity) {
            $activity->images->each->delete();
            $activity->delete();
        });

        return redirect()->route('activities.index')->with('success', __('":name" silindi.', ['name' => $activity->name]));
    }

    /**
     * Anasayfa ve şehir sayfasındaki "En popüler" bölümünde gösterilsin mi.
     */
    /**
     * Sürükle-bırak sırası (resources/js/sortable-cards.js): aynı şehirdeki aktivitelerin id'leri yeni sırayla.
     * Önce şehirdeki bütün aktiviteler 1, 2, 3… diye numaralanır (eski kayıtlarda aynı numara olabilir), sonra
     * listede görünenlerin numaraları yeni sıraya dağıtılır; filtre / sayfa yüzünden görünmeyenler yerinde kalır.
     */
    public function reorder(Request $request)
    {
        $ids = array_values(array_unique(array_map('intval', $request->validate([
            'order' => ['required', 'array', 'min:1', 'max:200'],
            'order.*' => ['integer'],
        ])['order'])));
        $moved = Activity::whereIn('id', $ids)->get(['id', 'city_id']);
        abort_if($moved->count() !== count($ids) || $moved->pluck('city_id')->unique()->count() !== 1, 422, __('Aktiviteler farklı şehirlerde.'));

        \Illuminate\Support\Facades\DB::transaction(function () use ($ids, $moved) {
            $all = Activity::where('city_id', $moved->first()->city_id)->orderBy('sort_order')->orderBy('id')->pluck('id')->values();
            $slots = $all->flip()->only($ids)->sort()->values(); // görünenlerin şehirdeki yerleri
            $order = $all->all();
            foreach ($ids as $i => $id) {
                $order[$slots[$i]] = $id;
            }
            foreach ($order as $position => $id) {
                Activity::whereKey($id)->update(['sort_order' => $position + 1]);
            }
        });

        return response()->json(['ok' => true]);
    }

    public function togglePopular(Request $request, Activity $activity)
    {
        $activity->update(['is_popular' => !$activity->is_popular]);
        $message = __($activity->is_popular ? '":name" popülerlere eklendi.' : '":name" popülerlerden çıkarıldı.', ['name' => $activity->name]);

        return $request->expectsJson()
            ? response()->json(['active' => $activity->is_popular, 'message' => $message])
            : back()->with('success', $message);
    }

    public function toggle(Request $request, Activity $activity)
    {
        $activity->update(['active' => !$activity->active]);
        $message = __($activity->active ? '":name" yayına alındı.' : '":name" yayından kaldırıldı.', ['name' => $activity->name]);

        return $request->expectsJson()
            ? response()->json(['active' => $activity->active, 'message' => $message])
            : back()->with('success', $message);
    }

    private function fill(Activity $activity, ActivityRequest $request): void
    {
        $data = $request->validated();
        $data['description'] = HtmlSanitizer::clean($data['description'] ?? null);

        $details = array_keys(Activity::DETAILS);
        foreach ($details as $field) {
            // satır başı tire/nokta ve boş satırlar temizlenir; HTML yok
            $lines = preg_split('/\R/u', strip_tags((string) ($data[$field] ?? '')));
            $data[$field] = implode("\n", array_filter(array_map(fn ($l) => trim(preg_replace('/^\s*(?:[-•*·]|\d+[.)])\s*/u', '', $l)), $lines), 'strlen')) ?: null;
        }

        $activity->fill(collect($data)->except(['name', 'description', 'meta_title', 'meta_description', 'images', 'remove_images', 'cover_image_id', 'faqs', 'reviews', ...$details])->all());

        // Çok dilli alanlar: sadece İngilizce yazılır, diğer diller korunur
        foreach (['name', 'description', 'meta_title', 'meta_description', ...$details] as $field) {
            filled($data[$field] ?? null)
                ? $activity->setTranslation($field, 'en', $data[$field])
                : $activity->forgetTranslation($field, 'en');
        }
    }

    /**
     * Görseller: işaretlenenler silinir, yeniler eklenir. Sıra formdaki sürükle-bırak sırasıdır
     * (image_order: "id:5" mevcut görsel, "new:0" bu kayıtta yüklenen ilk dosya); ilk görsel kapaktır (sort_order 0).
     */
    private function syncImages(Activity $activity, ActivityRequest $request): void
    {
        $activity->images()->whereIn('id', (array) $request->input('remove_images', []))->get()->each->delete();

        $newIds = [];
        foreach (array_values($request->file('images', [])) as $index => $file) {
            $newIds[$index] = $activity->images()->create([...$this->uploader->named(ImageUploader::nameFor($activity))->activity($file), 'sort_order' => 1000 + $index])->id;
        }

        // Formdaki sıra → görsel id'leri
        $position = collect((array) $request->input('image_order', []))
            ->map(function (string $token) use ($newIds) {
                [$kind, $number] = explode(':', $token);

                return $kind === 'new' ? ($newIds[(int) $number] ?? null) : (int) $number;
            })
            ->filter()->values()->flip();

        $images = $activity->images()->get();
        $cover = $images->firstWhere('id', (int) $request->input('cover_image_id'));

        $images->sortBy(fn ($image) => [$position[$image->id] ?? PHP_INT_MAX, $cover && $image->isNot($cover), $image->sort_order, $image->id])->values()
            ->each(fn ($image, $index) => $image->sort_order === $index || $image->update(['sort_order' => $index]));
    }

    /**
     * SSS'ler: formdaki sıra kaydedilir; formdan çıkarılanlar silinir. Soru/cevap İngilizce yazılır,
     * mevcut soruların diğer dil çevirileri ve yayın durumu korunur. Boş satırlar atlanır.
     */
    private function syncFaqs(Activity $activity, ActivityRequest $request): void
    {
        FaqSync::sync($activity->faqs(), $request->validated('faqs') ?? []);
    }

    private function formData(Activity $activity): array
    {
        // Şehir seçimi: aktif ülkelerin şehirleri (+ aktivitenin mevcut şehri)
        $cities = City::with('country')
            ->where(fn ($q) => $q->whereHas('country', fn ($q) => $q->where('active', true))->orWhere('id', $activity->city_id))
            ->orderByDesc('active')->orderBy('name')->get()
            ->groupBy(fn (City $city) => $city->country->flag . ' ' . $city->country->name_tr);

        return [
            'activity' => $activity,
            'cities' => $cities,
            'partners' => Partner::where(fn ($q) => $q->active()->selling('activity'))->orWhere('id', $activity->partner_id)->orderBy('name')->get(),
            'hasActiveCountry' => Country::active()->exists(),
        ];
    }
}
