<?php

namespace App\Support;

use App\Models\Setting;

/**
 * Sayfa bölümleri (anasayfa hariç): her sayfa için sıra ve aç/kapa (Setting "page_sections_{sayfa}").
 * Değer: {"order": ["reviews", …], "on": ["reviews", "partners", …]}. Site aynı anahtarı okur
 * (tripspoiler/app/Support/PageSections.php); sabitler iki tarafta aynı olmalı.
 */
class PageSections
{
    /** Sırası değiştirilebilen içerik bölümleri: [ad, açıklama, şehre özel mi] */
    public const CONTENT = [
        'popular' => ['Popüler aktiviteler', 'Seçili şehrin popüler işaretli aktiviteleri. Şehirde yoksa görünmez.', true],
        'blog' => ['Blog yazıları', 'Seçili şehrin en yeni 3 yazısı ve e-posta aboneliği. Şehirde yazı yoksa görünmez.', true],
        'city_entry' => ['Şehirler çağrısı', 'Büyük resimli kart. Seçili şehrin banner resmi ve "o şehri keşfet" düğmesiyle.', true],
        'faq' => ['Sık sorulan sorular', 'Bu sayfaya ve seçili şehre yazılmış sorular (SSS › Nerede görünecek). Soru yoksa görünmez.', true],
        'weather' => ['Hava durumu', 'Seçili şehrin bugünkü havası ve 7 günlük tahmini, gün doğumu/batımı, ne giyilir ve bu havada yapılacak aktiviteler.', true],
        'time' => ['Yerel saat', 'Seçili şehrin canlı saati, ziyaretçiyle saat farkı, gün doğumu/batımı ve aramak için uygun saatler.', true],
        'hotels' => ['Oteller', 'Şehrin otel siteleri kartları (Booking.com, Airbnb…) ve otel sayfasının bağlantısı. Şehri olmayan sayfada şehir şehir oteller. Oteller kapalıysa görünmez.', false],
        'reviews' => ['Yorumlar', 'Ziyaretçi yorumları ve puan özeti. Tüm şehirler için aynı.', false],
        'social' => ['Sosyal medya', 'Instagram ve TikTok bölümü.', false],
        'steps' => ['Nasıl çalışır', 'Adım adım anlatım kartları.', false],
        'intro' => ['TripSpoiler tanıtımı', 'Kısa tanıtım ve sitedeki sayılar.', false],
    ];

    /** Sayfanın ana içeriği de sıralamaya girer (her zaman açık, kapatılamaz): sayfa => [ad, açıklama] */
    public const MAIN = [
        'activities' => ['Aktivite listesi', 'Sayfanın asıl içeriği: filtreler, arama ve aktivite kartları. Kapatılamaz, yeri değiştirilebilir.'],
        'hotels' => ['Otel listesi', 'Sayfanın asıl içeriği: seçili şehrin otel kartları ve arama. Kapatılamaz, yeri değiştirilebilir.'],
        'reviews' => ['Yorum listesi', 'Puan özeti, yıldız süzgeci ve yorumlar. Kapatılamaz, yeri değiştirilebilir.'],
        'post' => ['Yazı içeriği', 'Yazının kendisi ve içindeki aktiviteler. Kapatılamaz, yeri değiştirilebilir.'],
        'shop' => ['Ürün listesi', 'Sayfanın asıl içeriği: "satış yapmıyoruz" kutusu, kategori düğmeleri ve ürün kartları. Kapatılamaz, yeri değiştirilebilir.'],
        'activity' => ['Aktivite içeriği', 'Galeri, bilgiler, açıklama ve "Uygunluğu kontrol et" kutusu. Kapatılamaz, yeri değiştirilebilir.'],
    ];

    /** Yeri sabit, sadece aç/kapa */
    public const FIXED = [
        'announcements' => ['Duyuru şeridi', 'Sayfanın en üstündeki kayan yazı.'],
        'partners' => ['Partner logoları', 'Footer\'ın üstündeki kayan logolar.'],
    ];

    /** Ayar yapılmamışsa açık olan içerik bölümleri (sitedeki varsayılanla aynı) */
    public const DEFAULTS = [
        'activities' => ['weather', 'hotels', 'reviews', 'social'],
        'hotels' => ['popular', 'blog', 'faq', 'reviews', 'social'],
        'activity' => ['weather', 'hotels', 'reviews', 'faq'],
        'post' => ['weather', 'hotels', 'reviews', 'faq'],
        'blog' => ['popular', 'weather', 'hotels', 'reviews', 'social'],
        'cities' => ['popular', 'hotels', 'weather', 'time', 'blog', 'reviews'],
        'reviews' => ['social'],
        'about' => [],
        'contact' => [],
        'privacy' => [],
        'rates' => ['faq'],
        'campaigns' => ['faq', 'reviews'],
        'weather' => ['hotels', 'faq'],
        'time' => ['hotels', 'faq'],
        'plan' => ['hotels', 'faq', 'reviews'],
        'shop' => ['faq', 'reviews'],
    ];

    /**
     * Aktivite detayında bölümler şehre göre değil, o aktiviteye göre dolar: ad ve açıklamalar farklı.
     */
    public const OVERRIDES = [
        'post' => [
            'popular' => ['Popüler aktiviteler', 'Yazının şehrindeki popüler aktiviteler. Yazının şehri yoksa görünmez.', false],
            'city_entry' => ['Şehirler çağrısı', 'Büyük resimli kart; yazının şehrine göre.', false],
            'faq' => ['Sık sorulan sorular', 'Bu yazıya yazılmış sorular (SSS › Bir blog yazısı). Soru yoksa görünmez.', false],
            'reviews' => ['Yorumlar', 'Ziyaretçi yorumları ve puan özeti.', false],
        ],
        'activity' => [
            'popular' => ['Benzer aktiviteler', 'Aynı şehirdeki diğer aktiviteler (bu aktivite hariç).', false],
            'blog' => ['Blog yazıları', 'Bu aktiviteye bağlanan yazılar; yoksa şehrin yazıları. Yazı yoksa görünmez.', false],
            'city_entry' => ['Şehirler çağrısı', 'Büyük resimli kart; aktivitenin şehrine göre.', false],
            'faq' => ['Sık sorulan sorular', 'Bu aktiviteye yazılmış sorular (SSS › Bir aktivitenin sayfası). Soru yoksa görünmez.', false],
            'reviews' => ['Yorumlar', 'Bu aktiviteye yapılan yorumlar ve puan özeti.', false],
        ],
    ];

    /**
     * Sayfaya göre bölüm adları ve açıklamaları.
     *
     * @return array<string, array{0: string, 1: string, 2: bool}>
     */
    /** Şehirle ilgisi olmayan sayfalar: şehre bağlı bölümler (popüler, blog, şehirler çağrısı) yok, SSS sadece sayfanın */
    public const NO_CITY = ['contact', 'about', 'privacy', 'reviews', 'rates', 'campaigns', 'weather', 'time', 'plan', 'shop'];

    /** Şehre göre değişen sayfalar: SSS bunlarda hem genel hem şehir şehir yazılır (SSS formu ve listesi) */
    public const CITY_PAGES = ['activities', 'hotels', 'cities', 'blog'];

    public const CITY_ONLY = ['popular', 'blog', 'city_entry', 'weather', 'time'];

    public static function labels(string $page): array
    {
        $labels = array_replace(self::CONTENT, self::OVERRIDES[$page] ?? [], self::guideLabels($page));

        // Yorumlar sayfasında "Yorumlar" bölümü tekrar olur
        if ($page === 'reviews') {
            unset($labels['reviews']);
        }
        // Oteller sayfasının kendisi oteller
        if ($page === 'hotels') {
            unset($labels['hotels']);
        }
        // Blog yazısının altında zaten "Diğer rehberler" var
        if ($page === 'post') {
            unset($labels['blog']);
        }

        // sayfanın kendi "Nasıl çalışır"ı varsa anasayfadaki kartlarla karışmasın
        if (isset(self::EXTRA[$page]['about_how'])) {
            $labels['steps'] = [__('Nasıl çalışır (anasayfadaki kartlar)'), __('Anasayfadaki adım adım anlatım kartlarının aynısı.'), false];
        }

        if (in_array($page, self::NO_CITY, true)) {
            $labels = array_diff_key($labels, array_flip(self::CITY_ONLY));
            $labels['faq'] = ['Sık sorulan sorular', 'Bu sayfaya yazılmış sorular (SSS › Nerede görünecek › Bir sayfa). Soru yoksa görünmez.', false];
        }

        return $labels;
    }

    /**
     * Şehirler sayfasında şehir rehberi alanları da bölüm olarak sıralanır: anahtar "guide:{id}".
     * Yeni eklenen alan listeye kendiliğinden girer (açık, en sonda).
     *
     * @return array<string, array{0: string, 1: string, 2: bool}>
     */
    /**
     * Sayfaya özel içerik bölümleri (yazıları Sayfalar › sayfa › Sayfa içeriği'nde); yeni sayfada açık başlar.
     * Site de aynı anahtarları bilir (tripspoiler/app/Support/PageSections.php EXTRA).
     */
    public const EXTRA = [
        'about' => [
            'about_story' => ['Hikâyemiz', 'Başlık, iki paragraf ve alıntı. Yazıları: Sayfa içeriği.', false],
            'about_how' => ['Nasıl çalışır', 'Başlık ve üç adım kartı. Yazıları: Sayfa içeriği.', false],
            'about_values' => ['İlkelerimiz', 'Başlık ve dört ilke kartı. Yazıları: Sayfa içeriği.', false],
            'about_cta' => ['Kapanış', 'Kırmızı kutu ve iki düğme. Yazıları: Sayfa içeriği.', false],
        ],
        'privacy' => [
            'privacy_who' => ['Biz kimiz', 'Gizlilik sayfasındaki bölüm. Yazıları: Sayfa içeriği.', false],
            'privacy_collect' => ['Neleri topluyoruz', 'Gizlilik sayfasındaki bölüm. Yazıları: Sayfa içeriği.', false],
            'privacy_use' => ['Nasıl kullanıyoruz', 'Gizlilik sayfasındaki bölüm. Yazıları: Sayfa içeriği.', false],
            'privacy_cookies' => ['Çerezler', 'Gizlilik sayfasındaki bölüm. Yazıları: Sayfa içeriği.', false],
            'privacy_partners' => ['Partner bağlantıları', 'Gizlilik sayfasındaki bölüm. Yazıları: Sayfa içeriği.', false],
            'privacy_storage' => ['Saklama ve güvenlik', 'Gizlilik sayfasındaki bölüm. Yazıları: Sayfa içeriği.', false],
            'privacy_rights' => ['Haklar', 'Gizlilik sayfasındaki bölüm. Yazıları: Sayfa içeriği.', false],
            'privacy_changes' => ['Değişiklikler', 'Gizlilik sayfasındaki bölüm. Yazıları: Sayfa içeriği.', false],
        ],
    ];

    /**
     * Şehirler sayfasının kendi blokları: Kısa bilgiler ve Gezilecek yerler (+ pass karşılaştırması).
     * Eskiden kodda sabitti (banner'ın hemen altında); kayıtlı sırada yoksa yine en üstte, açık başlar.
     * Site de aynı anahtarları bilir (tripspoiler/app/Support/PageSections.php CITY_BLOCKS).
     */
    public const CITY_BLOCKS = [
        'city_facts' => ['Kısaca şehir (kısa bilgiler)', 'Şehir rehberindeki Kısa bilgiler tablosu: en iyi zaman, bütçe, ulaşım, para birimi… Bilgi girilmemişse görünmez.', true],
        'city_places' => ['Gezilecek yerler ve pass karşılaştırması', 'Yerler kartları ve hangi pass / kombonun hangi yeri kapsadığı tablosu (Yerler). Şehirde yer yoksa görünmez.', true],
    ];

    public static function guideLabels(string $page): array
    {
        if (isset(self::EXTRA[$page])) {
            return array_map(fn ($l) => [__($l[0]), __($l[1]), $l[2]], self::EXTRA[$page]);
        }
        if ($page !== 'cities') {
            return [];
        }

        return array_map(fn ($l) => [__($l[0]), __($l[1]), $l[2]], self::CITY_BLOCKS) + \App\Models\CityGuideTopic::orderBy('sort_order')->orderBy('id')->get()
            ->mapWithKeys(fn ($topic) => ['guide:' . $topic->id => [
                $topic->getTranslation('name', 'tr', false) ?: $topic->name,
                __('Şehir rehberi alanı: her şehir kendi yazısını yazar (Şehir rehberi). O şehirde yazılmamışsa ya da kapalıysa görünmez.'),
                true,
            ]])->all();
    }

    public static function supports(string $page): bool
    {
        return array_key_exists($page, self::DEFAULTS);
    }

    /** @return array{order: list<string>, on: list<string>} */
    public static function config(string $page): array
    {
        $saved = json_decode((string) Setting::get("page_sections_{$page}"), true);
        $defaults = self::DEFAULTS[$page] ?? [];
        $guide = array_keys(self::guideLabels($page));
        $keys = array_values(array_diff([...array_keys(self::CONTENT), ...$guide], in_array($page, self::NO_CITY, true) ? self::CITY_ONLY : [], $page === 'reviews' ? ['reviews'] : [], $page === 'post' ? ['blog'] : [], $page === 'hotels' ? ['hotels'] : []));
        $main = isset(self::MAIN[$page]) ? ['main'] : [];

        $order = array_values(array_intersect($saved['order'] ?? [], [...$main, ...$keys]));
        // Ana içerik varsayılan olarak en üstte (sitedeki ile aynı); rehber alanları varsayılanda içerikten önce
        $order = array_values(array_unique([...(in_array('main', $order, true) ? [] : $main), ...$order, ...$guide, ...$defaults, ...$keys]));
        // Şehir blokları kayıtlı sırada yoksa eski yerlerinde (en üstte) başlar
        if ($page === 'cities') {
            $order = array_values(array_unique([...array_diff(array_keys(self::CITY_BLOCKS), $saved['order'] ?? []), ...$order]));
        }
        $order = self::placeHotels($page, $order, $saved['order'] ?? []);
        $on = is_array($saved['on'] ?? null) ? $saved['on'] : [...$defaults, ...array_keys(self::FIXED)];
        // Kaydedilmiş sırada hiç olmayan rehber alanı yenidir: açık başlar
        $on = [...$on, ...array_diff($guide, $saved['order'] ?? [])];
        // Sonradan eklenen bölüm (kayıtlı sırada yok) bu sayfanın varsayılanındaysa açık başlar (ör. şehirlerde hava durumu)
        if (is_array($saved['order'] ?? null)) {
            $on = [...$on, ...array_intersect($defaults, array_diff(array_keys(self::CONTENT), $saved['order']))];
        }

        return ['order' => $order, 'on' => array_values(array_unique($on))];
    }

    /**
     * Oteller alanı kayıtlı sırada yoksa (yeni bölüm): şehir rehberinde "Nerede kalınır"ın hemen altında, diğer
     * sayfalarda yorumların üstünde (ama ana içeriğin üstüne çıkmaz) başlar; diğer bölümlerin sırası değişmez. Hiç kayıt
     * yoksa varsayılan sıra geçerli. Panel ve site aynı kuralı kullanır.
     *
     * @param  list<string>  $order
     * @param  list<string>  $saved
     * @return list<string>
     */
    private static function placeHotels(string $page, array $order, array $saved): array
    {
        if (in_array('hotels', $saved, true) || !in_array('hotels', $order, true) || ($saved === [] && $page !== 'cities')) {
            return $order;
        }
        $order = array_values(array_diff($order, ['hotels']));
        $stay = $page === 'cities' ? array_search('guide:' . \App\Models\CityGuideTopic::where('key', 'stay')->value('id'), $order, true) : false;
        $reviews = array_search('reviews', $order, true);
        $main = array_search('main', $order, true);
        $at = max($reviews !== false ? $reviews : count($order), $main !== false ? $main + 1 : 0);
        array_splice($order, $stay !== false ? $stay + 1 : $at, 0, ['hotels']);

        return $order;
    }

    /**
     * @param  list<string>  $order
     * @param  list<string>  $on
     */
    public static function save(string $page, array $order, array $on): void
    {
        $content = [...array_keys(self::CONTENT), ...array_keys(self::guideLabels($page))];
        $main = isset(self::MAIN[$page]) ? ['main'] : [];
        Setting::put("page_sections_{$page}", json_encode([
            'order' => array_values(array_intersect($order, [...$main, ...$content])),
            'on' => array_values(array_intersect($on, [...$content, ...array_keys(self::FIXED)])),
        ]));
    }

    /**
     * Şehirler sayfasında açık rehber alanlarının sırası (topic id'leri).
     *
     * @return list<int>
     */
    public static function guideOrder(): array
    {
        $config = self::config('cities');

        return array_values(array_map(fn ($key) => (int) substr($key, 6), array_filter($config['order'], fn ($key) => str_starts_with($key, 'guide:'))));
    }

    /** Rehber alanı şehirler sayfasında açık mı */
    public static function guideOn(int $topicId): bool
    {
        return in_array('guide:' . $topicId, self::config('cities')['on'], true);
    }
}
