@extends('layouts.admin')

@section('title', 'Yönetim')

@section('header')
    <x-admin.page-header :title="__('Yönetim')" :description="__('Sayfalar, bölümler, ülkeler, şehirler, partnerler, mağazalar, kullanıcılar ve yetkiler.')">
        <x-slot:icon>
            <path d="M12 15a3 3 0 1 0 0-6 3 3 0 0 0 0 6Z" />
            <path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 1 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 1 1-4 0v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 1 1-2.83-2.83l.06-.06A1.65 1.65 0 0 0 4.68 15a1.65 1.65 0 0 0-1.51-1H3a2 2 0 1 1 0-4h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 1 1 2.83-2.83l.06.06A1.65 1.65 0 0 0 9 4.68a1.65 1.65 0 0 0 1-1.51V3a2 2 0 1 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 1 1 2.83 2.83l-.06.06A1.65 1.65 0 0 0 19.32 9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 1 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1Z" />
        </x-slot:icon>
    </x-admin.page-header>
@endsection

@section('content')
    <x-admin.todo-list :types="['page', 'hero', 'section', 'step', 'feature']" />
    <x-admin.content-todo :types="['page']" />
    @php
        $missingBanners = \App\Support\MissingImages::cityBanners();
    @endphp
    <x-admin.badge-note :count="array_sum($missingBanners)" :text="__('Menüdeki kırmızı sayı: :n şehrin sayfa üst resmi (banner) yok, şimdilik genel resim görünüyor.', ['n' => array_sum($missingBanners)])"
        :href="($k = array_key_first($missingBanners)) ? route('pages.hero-text', \App\Models\Page::where('key', $k)->first()) . '#sehirler' : null" :link="__('Resim ekle')" />
    @php
        $cards = [
            [
                'key' => 'site-settings',
                'title' => 'Bölümler',
                'description' => 'Anasayfadaki bölümler: blog, yorumlar, nasıl çalışır, özellik kartları, duyuru şeridi.',
                'url' => route('site-settings.index'),
                'todo' => \App\Support\TranslationTodo::under(route('site-settings.index'), route('section-texts.index'), route('steps.index'), route('features.index'), route('blog-section.index')),
                'stat' => __(':count bölüm', ['count' => 8]),
                'color' => \App\Support\SectionColor::forRoute('site-settings'),
                'icon' => '<rect x="3" y="4" width="18" height="7" rx="1.5" /><rect x="3" y="14" width="8" height="6" rx="1.5" /><rect x="14" y="14" width="7" height="6" rx="1.5" />',
            ],
            [
                'key' => 'site-guide',
                'title' => 'Site kılavuzu',
                'description' => 'Sitenin sağındaki yuvarlak düğmeler: aç, kapat, sırala, yenisini ekle.',
                'url' => route('site-guide.index'),
                'todo' => \App\Support\TranslationTodo::under(route('site-guide.index')),
                'stat' => \App\Support\SiteGuide::config()['active'] ? __('Açık') : __('Kapalı'),
                'color' => \App\Support\SectionColor::forRoute('site-guide'),
                'icon' => '<circle cx="12" cy="4.5" r="2.5" /><circle cx="12" cy="12" r="2.5" /><circle cx="12" cy="19.5" r="2.5" /><path d="M12 7v2.5M12 14.5V17" />',
            ],
            [
                'key' => 'locations',
                'title' => 'Ülkeler ve şehirler',
                'description' => 'Sitede görünecek ülke ve şehirleri aç, kapat; yeni şehir ekle.',
                'url' => route('locations.index'),
                'stat' => __(':countries ülke · :cities şehir yayında', ['countries' => $activeCountryCount, 'cities' => $activeCityCount]),
                'color' => \App\Support\SectionColor::forRoute('locations'),
                'icon' => '<circle cx="12" cy="12" r="9" /><path d="M3 12h18M12 3a14 14 0 0 1 0 18M12 3a14 14 0 0 0 0 18" />',
            ],
            [
                'key' => 'pages',
                'title' => 'Sayfalar',
                'description' => 'Sabit sayfaların SEO başlığı ve açıklaması.',
                'url' => route('pages.index'),
                'todo' => \App\Support\TranslationTodo::under(route('pages.index')),
                'missing' => array_sum(\App\Support\MissingImages::cityBanners()),
                'stat' => $pagesMissingSeo ? __(':count eksik', ['count' => $pagesMissingSeo]) : __('Tamam'),
                'warn' => (bool) $pagesMissingSeo,
                'color' => \App\Support\SectionColor::forRoute('pages'),
                'icon' => '<path d="M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V8Z" /><path d="M14 3v5h5" />',
            ],
            [
                'key' => 'partners',
                'title' => 'Partnerler',
                'description' => 'Aktivite, otel ve araç kiralama partnerleri: adresleri, logoları, tıklamaları.',
                'url' => route('partners.index'),
                'stat' => __(':count aktif', ['count' => $activePartnerCount]),
                'color' => \App\Support\SectionColor::forRoute('partners'),
                'icon' => '<path d="M10 13a5 5 0 0 0 7.5.5l3-3a5 5 0 0 0-7-7l-1.7 1.7" /><path d="M14 11a5 5 0 0 0-7.5-.5l-3 3a5 5 0 0 0 7 7l1.7-1.7" />',
            ],
            [
                'key' => 'shop-sellers',
                'title' => 'Mağazalar',
                'description' => 'Ürünlerin sahibi olan mağazalar: ad, kısa tanıtım ve taleplerin gittiği e-posta.',
                'url' => route('shop-sellers.index'),
                'todo' => \App\Support\TranslationTodo::under(route('shop-sellers.index')),
                'stat' => __(':count aktif', ['count' => $activeSellerCount]),
                'color' => \App\Support\SectionColor::forRoute('shop-sellers'),
                'icon' => '<path d="M3 9l1.5-5h15L21 9M4 9v11h16V9M3 9h18M9 20v-6h6v6" />',
            ],
            [
                'key' => 'users',
                'title' => 'Kullanıcılar',
                'description' => 'Admin ve editör ekle, düzenle, sil.',
                'url' => route('users.index'),
                'stat' => __(':count kullanıcı', ['count' => $userCount]),
                'color' => \App\Support\SectionColor::forRoute('users'),
                'icon' => '<circle cx="9" cy="8" r="3.5" /><path d="M2.5 20c.8-3.4 3.4-5.5 6.5-5.5s5.7 2.1 6.5 5.5M16 4.6a3.5 3.5 0 0 1 0 6.8M18 14.8c1.9.8 3.1 2.6 3.5 5.2" />',
            ],
            [
                'key' => 'pinterest',
                'brand' => 'pinterest',
                'account' => \App\Models\Setting::get('pinterest_account') ? 'https://www.pinterest.com/'.\App\Models\Setting::get('pinterest_account').'/' : null,
                'title' => 'Pinterest',
                'description' => 'Yayındaki blogları sırayla Pinterest\'e pin olarak gönder.',
                'url' => route('pinterest.index'),
                'stat' => \App\Services\Pinterest::connected()
                    ? (\App\Services\Pinterest::enabled() ? __('Açık · günde :count', ['count' => \App\Services\Pinterest::daily()]) : __('Kapalı'))
                    : __('Bağlı değil'),
                'warn' => !\App\Services\Pinterest::connected() || !\App\Services\Pinterest::enabled(),
                'color' => 'rose',
                'icon' => '<circle cx="12" cy="12" r="9" /><path d="M10.5 8.5c3-1.5 6 0 5.5 3s-3 4-4.5 3M11.5 10l-2.5 11" />',
            ],
            [
                'key' => 'instagram',
                'brand' => 'instagram',
                'account' => 'https://www.instagram.com/tripspoilerofficial/',
                'title' => 'Instagram',
                'description' => 'Sitedeki sosyal medya bölümünde hesabın son paylaşımları, takipçi ve beğeni sayıları.',
                'url' => route('instagram.index'),
                'stat' => \App\Services\Instagram::connected()
                    ? (\App\Services\Instagram::enabled() ? __('Sitede görünüyor') : __('Gizli'))
                    : __('Bağlı değil'),
                'warn' => !\App\Services\Instagram::connected() || filled(\App\Models\Setting::get('instagram_error')),
                'color' => 'pink',
                'icon' => '<rect x="3" y="3" width="18" height="18" rx="5" /><circle cx="12" cy="12" r="4" /><path d="M17.5 6.5h.01" />',
            ],
            [
                'key' => 'tiktok',
                'brand' => 'tiktok',
                // TikTok yalnızca görünen adı verir (kullanıcı adı değil); hesap adresi sitedeki listeyle aynı
                'account' => \App\Services\Social\SocialPublisher::connected('tiktok') ? 'https://www.tiktok.com/@tripspoilerofficial' : null,
                'title' => 'TikTok',
                'description' => 'TikTok hesabını bağla; planlı TikTok paylaşımları saatinde kendiliğinden gider.',
                'url' => route('tiktok.index'),
                'stat' => \App\Services\Social\SocialPublisher::connected('tiktok') ? (\App\Services\Buffer::account() ?: \App\Services\TikTok::account() ?: __('Bağlı')) : __('Bağlı değil'),
                'warn' => !\App\Services\Social\SocialPublisher::connected('tiktok'),
                'color' => \App\Support\SectionColor::forRoute('tiktok'),
                'icon' => '<path d="M14 3v11.5a3.5 3.5 0 1 1-3.5-3.5" /><path d="M14 3c.4 2.6 2.2 4.4 5 4.6" />',
            ],
            [
                'key' => 'tumblr',
                'brand' => 'tumblr',
                'account' => \App\Services\Tumblr::blogName() ? 'https://www.tumblr.com/'.\App\Services\Tumblr::blogName() : null,
                'title' => 'Tumblr',
                'description' => 'Yayındaki blogları ve aktiviteleri sırayla, etiketleriyle Tumblr blogumuza gönder.',
                'url' => route('tumblr.index'),
                'stat' => \App\Services\Tumblr::connected()
                    ? (\App\Services\Tumblr::failing() ? __('Hata veriyor') : (\App\Services\Tumblr::enabled() ? __('Açık · günde :count', ['count' => \App\Services\Tumblr::daily() + \App\Services\Tumblr::dailyActivities()]) : __('Kapalı')))
                    : __('Bağlı değil'),
                'warn' => !\App\Services\Tumblr::connected() || !\App\Services\Tumblr::enabled() || \App\Services\Tumblr::failing(),
                'color' => \App\Support\SectionColor::forRoute('tumblr'),
                'icon' => '<path d="M14 3v4h4v3h-4v6c0 1.5.8 2 2 2h2v3h-3c-3 0-5-1.5-5-5v-6H7V7c2 0 3.5-1.5 4-4z" />',
            ],
            (function () {
                $ch = \App\Services\Channels\Channels::get('bluesky');

                return [
                    'key' => 'channel-bluesky',
                    'brand' => 'bluesky',
                    'account' => $ch->accountUrl(),
                    'title' => $ch->name(),
                    'description' => 'Bluesky hesabına blog ve aktiviteleri resimli bağlantı kartıyla otomatik gönder.',
                    'url' => route('channels.index', 'bluesky'),
                    'stat' => ! $ch->connected() ? __('Bağlı değil') : ($ch->failing() ? __('Hata veriyor') : ($ch->enabled() ? __('Açık · günde :count', ['count' => $ch->daily() + $ch->dailyActivities()]) : __('Kapalı'))),
                    'warn' => ! $ch->connected() || ! $ch->enabled() || $ch->failing(),
                    'color' => \App\Support\SectionColor::forRoute('channels'),
                    'icon' => $ch->icon(),
                ];
            })(),
            (function () {
                $ch = \App\Services\Channels\Channels::get('mastodon');

                return [
                    'key' => 'channel-mastodon',
                    'brand' => 'mastodon',
                    'account' => $ch->accountUrl(),
                    'title' => $ch->name(),
                    'description' => 'Mastodon hesabına blog ve aktiviteleri resim ve etiketlerle otomatik gönder.',
                    'url' => route('channels.index', 'mastodon'),
                    'stat' => ! $ch->connected() ? __('Bağlı değil') : ($ch->failing() ? __('Hata veriyor') : ($ch->enabled() ? __('Açık · günde :count', ['count' => $ch->daily() + $ch->dailyActivities()]) : __('Kapalı'))),
                    'warn' => ! $ch->connected() || ! $ch->enabled() || $ch->failing(),
                    'color' => \App\Support\SectionColor::forRoute('channels'),
                    'icon' => $ch->icon(),
                ];
            })(),
            (function () {
                $ch = \App\Services\Channels\Channels::get('telegram');

                return [
                    'key' => 'channel-telegram',
                    'brand' => 'telegram',
                    'account' => $ch->accountUrl(),
                    'title' => $ch->name(),
                    'description' => 'Telegram kanalına blog ve aktiviteleri resim ve "oku" düğmesiyle otomatik gönder.',
                    'url' => route('channels.index', 'telegram'),
                    'stat' => ! $ch->connected() ? __('Bağlı değil') : ($ch->failing() ? __('Hata veriyor') : ($ch->enabled() ? __('Açık · günde :count', ['count' => $ch->daily() + $ch->dailyActivities()]) : __('Kapalı'))),
                    'warn' => ! $ch->connected() || ! $ch->enabled() || $ch->failing(),
                    'color' => \App\Support\SectionColor::forRoute('channels'),
                    'icon' => $ch->icon(),
                ];
            })(),
            (function () {
                $ch = \App\Services\Channels\Channels::get('facebook');

                return [
                    'key' => 'channel-facebook',
                    'brand' => 'facebook',
                    'account' => $ch->accountUrl(),
                    'title' => $ch->name(),
                    'description' => 'Facebook sayfasına blog ve aktiviteleri bağlantı kartıyla otomatik gönder.',
                    'url' => route('channels.index', 'facebook'),
                    'stat' => ! $ch->connected() ? __('Bağlı değil') : ($ch->failing() ? __('Hata veriyor') : ($ch->enabled() ? __('Açık · günde :count', ['count' => $ch->daily() + $ch->dailyActivities()]) : __('Kapalı'))),
                    'warn' => ! $ch->connected() || ! $ch->enabled() || $ch->failing(),
                    'color' => \App\Support\SectionColor::forRoute('channels'),
                    'icon' => $ch->icon(),
                ];
            })(),
            (function () {
                $ch = \App\Services\Channels\Channels::get('threads');

                return [
                    'key' => 'channel-threads',
                    'brand' => 'threads',
                    'account' => $ch->accountUrl(),
                    'title' => $ch->name(),
                    'description' => 'Threads hesabına blog ve aktiviteleri resim ve bağlantıyla otomatik gönder.',
                    'url' => route('channels.index', 'threads'),
                    'stat' => ! $ch->connected() ? __('Bağlı değil') : ($ch->failing() ? __('Hata veriyor') : ($ch->enabled() ? __('Açık · günde :count', ['count' => $ch->daily() + $ch->dailyActivities()]) : __('Kapalı'))),
                    'warn' => ! $ch->connected() || ! $ch->enabled() || $ch->failing(),
                    'color' => \App\Support\SectionColor::forRoute('channels'),
                    'icon' => $ch->icon(),
                ];
            })(),
            (function () {
                $ch = \App\Services\Channels\Channels::get('blogger');

                return [
                    'key' => 'channel-blogger',
                    'brand' => 'blogger',
                    'account' => $ch->accountUrl(),
                    'title' => $ch->name(),
                    'description' => 'Blogger blogumuza blog ve aktiviteleri resim, kısa açıklama ve linkle otomatik gönder.',
                    'url' => route('channels.index', 'blogger'),
                    'stat' => ! $ch->connected() ? __('Bağlı değil') : ($ch->failing() ? __('Hata veriyor') : ($ch->enabled() ? __('Açık · günde :count', ['count' => $ch->daily() + $ch->dailyActivities()]) : __('Kapalı'))),
                    'warn' => ! $ch->connected() || ! $ch->enabled() || $ch->failing(),
                    'color' => \App\Support\SectionColor::forRoute('channels'),
                    'icon' => $ch->icon(),
                ];
            })(),
            (function () {
                $ch = \App\Services\Channels\Channels::get('nostr');

                return [
                    'key' => 'channel-nostr',
                    'brand' => 'nostr',
                    'account' => $ch->accountUrl(),
                    'title' => $ch->name(),
                    'description' => 'Nostr ağına (Primal, Damus…) blog ve aktiviteleri resim, link ve etiketlerle otomatik gönder. Hesap açmaya gerek yok.',
                    'url' => route('channels.index', 'nostr'),
                    'stat' => ! $ch->connected() ? __('Bağlı değil') : ($ch->failing() ? __('Hata veriyor') : ($ch->enabled() ? __('Açık · günde :count', ['count' => $ch->daily() + $ch->dailyActivities()]) : __('Kapalı'))),
                    'warn' => ! $ch->connected() || ! $ch->enabled() || $ch->failing(),
                    'color' => \App\Support\SectionColor::forRoute('channels'),
                    'icon' => $ch->icon(),
                ];
            })(),
            (function () {
                $ch = \App\Services\Channels\Channels::get('pixelfed');

                return [
                    'key' => 'channel-pixelfed',
                    'brand' => 'pixelfed',
                    'account' => $ch->accountUrl(),
                    'title' => $ch->name(),
                    'description' => 'Pixelfed\'e (fotoğraf odaklı açık ağ) blog ve aktiviteleri resim, açıklama, link ve etiketlerle otomatik gönder.',
                    'url' => route('channels.index', 'pixelfed'),
                    'stat' => ! $ch->connected() ? __('Bağlı değil') : ($ch->failing() ? __('Hata veriyor') : ($ch->enabled() ? __('Açık · günde :count', ['count' => $ch->daily() + $ch->dailyActivities()]) : __('Kapalı'))),
                    'warn' => ! $ch->connected() || ! $ch->enabled() || $ch->failing(),
                    'color' => \App\Support\SectionColor::forRoute('channels'),
                    'icon' => $ch->icon(),
                ];
            })(),
            (function () {
                $ch = \App\Services\Channels\Channels::get('misskey');

                return [
                    'key' => 'channel-misskey',
                    'brand' => 'misskey',
                    'account' => $ch->accountUrl(),
                    'title' => $ch->name(),
                    'description' => 'Misskey\'e (Japonya) blog ve aktiviteleri Japonca, resim ve linkle otomatik gönder.',
                    'url' => route('channels.index', 'misskey'),
                    'stat' => ! $ch->connected() ? __('Bağlı değil') : ($ch->failing() ? __('Hata veriyor') : ($ch->enabled() ? __('Açık · günde :count', ['count' => $ch->daily() + $ch->dailyActivities()]) : __('Kapalı'))),
                    'warn' => ! $ch->connected() || ! $ch->enabled() || $ch->failing(),
                    'color' => \App\Support\SectionColor::forRoute('channels'),
                    'icon' => $ch->icon(),
                ];
            })(),
            (function () {
                $ch = \App\Services\Channels\Channels::get('wordpress');

                return [
                    'key' => 'channel-wordpress',
                    'brand' => 'wordpress',
                    'account' => $ch->accountUrl(),
                    'title' => $ch->name(),
                    'description' => "WordPress.com blogumuza blog ve aktiviteleri resim, ilk paragraflar ve linkle otomatik gönder.",
                    'url' => route('channels.index', 'wordpress'),
                    'stat' => ! $ch->connected() ? __('Bağlı değil') : ($ch->failing() ? __('Hata veriyor') : ($ch->enabled() ? __('Açık · günde :count', ['count' => $ch->daily() + $ch->dailyActivities()]) : __('Kapalı'))),
                    'warn' => ! $ch->connected() || ! $ch->enabled() || $ch->failing(),
                    'color' => \App\Support\SectionColor::forRoute('channels'),
                    'icon' => $ch->icon(),
                ];
            })(),
            (function () {
                $ch = \App\Services\Channels\Channels::get('plurk');

                return [
                    'key' => 'channel-plurk',
                    'brand' => 'plurk',
                    'account' => $ch->accountUrl(),
                    'title' => $ch->name(),
                    'description' => 'Plurk\'a (Tayvan) blog ve aktiviteleri Çince, resim ve linkle otomatik gönder.',
                    'url' => route('channels.index', 'plurk'),
                    'stat' => ! $ch->connected() ? __('Bağlı değil') : ($ch->failing() ? __('Hata veriyor') : ($ch->enabled() ? __('Açık · günde :count', ['count' => $ch->daily() + $ch->dailyActivities()]) : __('Kapalı'))),
                    'warn' => ! $ch->connected() || ! $ch->enabled() || $ch->failing(),
                    'color' => \App\Support\SectionColor::forRoute('channels'),
                    'icon' => $ch->icon(),
                ];
            })(),
            (function () {
                $ch = \App\Services\Channels\Channels::get('livedoor');

                return [
                    'key' => 'channel-livedoor',
                    'brand' => 'livedoor',
                    'account' => $ch->accountUrl(),
                    'title' => $ch->name(),
                    'description' => 'livedoor Blog\'a (Japonya) blog ve aktiviteleri Japonca, resim, ilk paragraflar ve linkle otomatik gönder.',
                    'url' => route('channels.index', 'livedoor'),
                    'stat' => ! $ch->connected() ? __('Bağlı değil') : ($ch->failing() ? __('Hata veriyor') : ($ch->enabled() ? __('Açık · günde :count', ['count' => $ch->daily() + $ch->dailyActivities()]) : __('Kapalı'))),
                    'warn' => ! $ch->connected() || ! $ch->enabled() || $ch->failing(),
                    'color' => \App\Support\SectionColor::forRoute('channels'),
                    'icon' => $ch->icon(),
                ];
            })(),
            [
                'key' => 'social-media',
                'title' => 'Social Media',
                'description' => 'ChatGPT\'nin planladığı Instagram ve TikTok paylaşımları; saati gelince panel paylaşır. Görseller, açıklamalar, takvim.',
                'url' => route('social-media.index'),
                'stat' => \Illuminate\Support\Facades\Schema::hasTable('social_posts')
                    ? __(':published yayında · :scheduled planlandı', ['published' => \App\Models\SocialPost::where('status', 'published')->count(), 'scheduled' => \App\Models\SocialPost::where('status', 'scheduled')->count()])
                    : __('Henüz kayıt yok'),
                'color' => \App\Support\SectionColor::forRoute('social-media'),
                'icon' => '<rect x="3" y="4.5" width="14" height="14" rx="2.5" /><path d="M3 9h14M7 3v3M13 3v3" /><path d="m21.5 13.5-7.5 3 3 1.2 1.2 3z" />',
            ],
            [
                'key' => 'indexnow',
                'title' => 'IndexNow',
                'description' => 'Yeni ve değişen sayfalar Bing, Yandex gibi arama motorlarına anında bildirilir.',
                'url' => route('indexnow.index'),
                'stat' => ($last = \App\Services\IndexNow::last()) && !$last['error']
                    ? __('Son: :date', ['date' => \Illuminate\Support\Carbon::createFromTimestamp($last['at'], config('app.timezone'))->format('d.m H:i')])
                    : (($last['error'] ?? null) ? __('Hata var') : __('Henüz gönderilmedi')),
                'warn' => (bool) ($last['error'] ?? false),
                'color' => 'sky',
                'icon' => '<path d="M13 2 4 14h7l-1 8 9-12h-7Z" />',
            ],
            [
                'key' => 'holidays',
                'title' => 'Tatil Takvimi',
                'description' => 'Sitedeki ülke ülke resmi tatil ve uzun hafta sonu sayfaları; bilgi haftada bir kendiliğinden güncellenir.',
                'url' => route('holidays.index'),
                'stat' => \Illuminate\Support\Facades\Schema::hasTable('public_holidays')
                    ? (($hl = \App\Services\Holidays::last()) && !$hl['error']
                        ? __(':count ülke · :date', ['count' => $hl['countries'], 'date' => \Illuminate\Support\Carbon::createFromTimestamp($hl['at'], config('app.timezone'))->format('d.m')])
                        : (($hl['error'] ?? null) ? __('Hata var') : __('Henüz güncellenmedi')))
                    : __('Kurulum bekliyor'),
                'warn' => (bool) (\Illuminate\Support\Facades\Schema::hasTable('public_holidays') ? (\App\Services\Holidays::last()['error'] ?? false) : false),
                'color' => 'sky',
                'icon' => '<rect x="3" y="4.5" width="18" height="16" rx="2.5" /><path d="M3 9.5h18M8 3v3M16 3v3" />',
            ],
            [
                'key' => 'roles',
                'title' => 'Roller',
                'description' => 'Hangi rolün nelere erişebildiğini gör.',
                'url' => route('roles.index'),
                'stat' => __(':count rol', ['count' => $roleCount]),
                'color' => \App\Support\SectionColor::forRoute('roles'),
                'icon' => '<path d="M12 3 4 6v6c0 4.5 3.4 8.3 8 9 4.6-.7 8-4.5 8-9V6l-8-3Z" /><path d="m9 12 2 2 4-4" />',
            ],
            [
                'key' => 'translations',
                'title' => 'Diller ve çeviri',
                'description' => 'Sitenin dilleri ve tek tuşla ücretsiz çeviri.',
                'url' => route('translations.index'),
                'todo' => \App\Support\TranslationTodo::total(),
                'stat' => __(':count dil', ['count' => $activeLanguageCount]),
                'color' => \App\Support\SectionColor::forRoute('translations'),
                'icon' => '<path d="m5 8 6 6M4 14l6-6 2-3M2 5h12M7 2h1M22 22l-5-10-5 10M14 18h6" />',
            ],
            [
                'key' => 'redirects',
                'title' => 'Yönlendirmeler',
                'description' => 'Eski adresleri yenilerine yönlendir; Google 404 görmesin.',
                'url' => route('redirects.index'),
                'stat' => __(':count yönlendirme', ['count' => $redirectCount]),
                'color' => \App\Support\SectionColor::forRoute('redirects'),
                'icon' => '<path d="M4 7h11l-3-3M20 17H9l3 3" />',
            ],
            [
                'key' => 'analytics-settings',
                'title' => 'Analitik ayarları',
                'description' => 'Sayılmayan ve istenmeyen IP\'ler; bu IP\'lerin eski kayıtlarını analitikten sil.',
                'url' => route('analytics-settings.index'),
                'stat' => __(':count IP sayılmıyor', ['count' => count(\App\Support\AnalyticsIps::all())]),
                'color' => \App\Support\SectionColor::forRoute('analytics-settings'),
                'icon' => '<path d="M4 20V10M10 20V4M16 20v-7M22 20H2" /><circle cx="18" cy="6" r="3" /><path d="m16 4 4 4" />',
            ],
            [
                'key' => 'activity-logs',
                'title' => 'İşlem kaydı',
                'description' => 'Panelde kim, ne zaman, neyi değiştirdi; girişler ve başarısız denemeler.',
                'url' => route('activity-logs.index'),
                'stat' => __('Bugün :count işlem', ['count' => \App\Models\ActivityLog::where('created_at', '>=', today())->count()]),
                'color' => \App\Support\SectionColor::forRoute('activity-logs'),
                'icon' => '<path d="M12 8v4l3 2" /><circle cx="12" cy="12" r="9" />',
            ],
            [
                'key' => 'media-trash',
                'title' => 'Silinen resimler',
                'description' => 'Değiştirilen ve silinen resimler 30 gün burada bekler; tek tıkla geri alınır.',
                'url' => route('media-trash.index'),
                'stat' => __(':count resim', ['count' => count(\App\Support\MediaTrash::items())]),
                'color' => \App\Support\SectionColor::forRoute('media-trash'),
                'icon' => '<path d="M4 7h16M9 7V4h6v3M6 7l1 13h10l1-13" /><path d="M10 11v6M14 11v6" />',
            ],
            [
                'key' => 'daily-report',
                'title' => 'Günlük rapor',
                'description' => 'Her gün dünün karnesi: otomatik görevler çalıştı mı, sosyal medyaya ne gitti, ekip panelde ne yaptı.',
                'url' => route('reports.daily'),
                'stat' => __('Dün: :date', ['date' => now()->subDay()->translatedFormat('j F')]),
                'color' => \App\Support\SectionColor::forRoute('reports'),
                'icon' => '<path d="M9 4h6a1 1 0 0 1 1 1v1H8V5a1 1 0 0 1 1-1Z" /><path d="M8 5H6a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V7a2 2 0 0 0-2-2h-2" /><path d="m8.5 12.5 2 2 4-4M8.5 17h7" />',
            ],
            [
                'key' => 'queue',
                'title' => 'Arka plan işleri',
                'description' => 'Çeviriler ve sıradaki işler: ne sürüyor, ne bekliyor, ne başarısız oldu.',
                'url' => route('queue.index'),
                'stat' => ($failedJobs = \Illuminate\Support\Facades\DB::table('failed_jobs')->count()) ? __(':count başarısız', ['count' => $failedJobs]) : __(':count sırada', ['count' => \Illuminate\Support\Facades\DB::table('jobs')->count()]),
                'warn' => (bool) $failedJobs,
                'color' => \App\Support\SectionColor::forRoute('queue'),
                'icon' => '<path d="M4 6h16M4 12h10M4 18h7" /><circle cx="18" cy="16" r="3" /><path d="M18 14.5V16l1 1" />',
            ],
        ];
        if (\App\Http\Controllers\ImageCenterController::allowed()) {
            $cards[] =
            [
                    'key' => 'chatgpt-script',
                    'title' => 'Resim üretim merkezi',
                    'description' => 'ChatGPT, Gemini ve Flow ile resim üretimi: sıra, ne kadar üretti, takılan ve hata verenler, betiği kur / güncelle.',
                    'url' => route('image-center.index'),
                    'stat' => \App\Http\Controllers\ImageCenterController::stat(),
                    'color' => 'emerald',
                    'icon' => '<path d="M12 3l1.9 4.6L18.5 9.5l-4.6 1.9L12 16l-1.9-4.6L5.5 9.5l4.6-1.9z" /><path d="M19 15l.8 2.2L22 18l-2.2.8L19 21l-.8-2.2L16 18l2.2-.8z" />',
                ];
        }
        // Kutular: anahtar → içindeki bölümler. Hiçbir kutuda olmayan yeni bölüm "Diğer"e düşer.
        $boxes = [
            'management_reports_order' => ['description' => __('Patron gözüyle: dün ne iş yapıldı, otomatik görevler ve sosyal medya paylaşımları yolunda mı.'), 'title' => __('Raporlar'), 'color' => 'amber', 'icon' => '<path d="M4 20V10M10 20V4M16 20v-7M22 20H2" />', 'keys' => ['daily-report']],
            'management_site_order' => ['description' => __('Sitenin sayfaları ve genel ayarları burada: ana sayfa görünümü, sayfa başlıkları ve resimleri, sitenin genel bilgileri.'), 'title' => __('Site düzeni'), 'color' => 'fuchsia', 'icon' => '<rect x="3" y="4" width="18" height="7" rx="1.5" /><rect x="3" y="14" width="8" height="6" rx="1.5" /><rect x="14" y="14" width="7" height="6" rx="1.5" />', 'keys' => ['pages', 'site-settings', 'site-guide']],
            'management_places_order' => ['description' => __('Sitedeki şehir ve ülkeleri açıp kapatırsın; aktivitelerin bağlandığı partner firmaları (GetYourGuide, Megapass…), otel partnerlerini, linklerini ve ürünlerin mağazalarını düzenlersin.'), 'title' => __('Şehirler, partnerler, mağazalar'), 'color' => 'cyan', 'icon' => '<circle cx="12" cy="12" r="9" /><path d="M3 12h18M12 3a14 14 0 0 1 0 18M12 3a14 14 0 0 0 0 18" />', 'keys' => ['locations', 'partners', 'shop-sellers']],
            'management_seo_order' => ['description' => __('Google\'da görünmek ve diğer diller için: çeviriler, eski adreslerin yeni sayfaya yönlendirilmesi, Google/Bing\'e yeni sayfa bildirimi.'), 'title' => __('SEO ve diller'), 'color' => 'purple', 'icon' => '<path d="m5 8 6 6M4 14l6-6 2-3M2 5h12M7 2h1M22 22l-5-10-5 10M14 18h6" />', 'keys' => ['translations', 'redirects', 'indexnow', 'holidays']],
            'management_social_order' => ['description' => __('Blog ve aktivitelerin sosyal medyaya otomatik gönderilmesi: hesapları bağlarsın, sırayı ve günlük paylaşım sayısını görürsün.'), 'title' => __('Sosyal medya'), 'color' => 'pink', 'icon' => '<circle cx="18" cy="5" r="2.5" /><circle cx="6" cy="12" r="2.5" /><circle cx="18" cy="19" r="2.5" /><path d="m8.2 10.8 7.6-4.5M8.2 13.2l7.6 4.5" />', 'keys' => ['pinterest', 'tumblr', 'channel-bluesky', 'channel-mastodon', 'channel-telegram', 'channel-facebook', 'channel-threads', 'channel-blogger', 'channel-nostr', 'channel-pixelfed', 'channel-misskey', 'channel-wordpress', 'channel-plurk', 'channel-livedoor', 'instagram', 'tiktok', 'social-media']],
            'management_image_order' => ['description' => __('Resimlerle ilgili işler: ChatGPT/Gemini/Flow ile resim üretimi ve silinen resimlerin çöp kutusu.'), 'title' => __('Resim işlemleri'), 'color' => 'emerald', 'icon' => '<path d="M12 3l1.9 4.6L18.5 9.5l-4.6 1.9L12 16l-1.9-4.6L5.5 9.5l4.6-1.9z" /><path d="M19 15l.8 2.2L22 18l-2.2.8L19 21l-.8-2.2L16 18l2.2-.8z" />', 'keys' => ['chatgpt-script', 'media-trash']],
            'management_users_order' => ['description' => __('Panele kimin girebileceği ve ne yapabileceği: kullanıcılar, yetkiler ve kimin neyi değiştirdiğinin kaydı.'), 'title' => __('Kullanıcılar ve güvenlik'), 'color' => 'indigo', 'icon' => '<path d="M12 3 4 6v6c0 4.5 3.4 8.3 8 9 4.6-.7 8-4.5 8-9V6l-8-3Z" /><path d="m9 12 2 2 4-4" />', 'keys' => ['users', 'roles', 'activity-logs']],
            'management_system_order' => ['description' => __('Arka planda çalışan işler: ziyaretçi sayma ayarları ve sıradaki/takılan otomatik görevler.'), 'title' => __('Sistem'), 'color' => 'orange', 'icon' => '<path d="M4 6h16M4 12h10M4 18h7" /><circle cx="18" cy="16" r="3" /><path d="M18 14.5V16l1 1" />', 'keys' => ['analytics-settings', 'queue']],
        ];
        $boxed = array_merge(...array_column($boxes, 'keys'));
        $groups = [];
        foreach ($boxes as $boxKey => $box) {
            $groups[] = ['key' => $boxKey, 'title' => $box['title'], 'description' => $box['description'], 'color' => $box['color'], 'icon' => $box['icon'], 'cards' => \App\Http\Controllers\ManagementController::sorted(array_values(array_filter($cards, fn ($c) => in_array($c['key'], $box['keys']))), $boxKey)];
        }
        $groups[] = ['key' => 'management_order', 'title' => __('Diğer'), 'description' => __('Henüz bir kategoriye konmamış diğer ayarlar.'), 'color' => 'brand', 'icon' => '<circle cx="5" cy="12" r="1.5" /><circle cx="12" cy="12" r="1.5" /><circle cx="19" cy="12" r="1.5" />', 'cards' => \App\Http\Controllers\ManagementController::sorted(array_values(array_filter($cards, fn ($c) => !in_array($c['key'], $boxed))), 'management_order')];
        $groups = array_values(array_filter($groups, fn ($g) => $g['cards']));
    @endphp

    {{-- ARAMA + İPUCU --}}
    <div class="mb-4 space-y-2">
        <div class="relative w-full">
            <svg class="pointer-events-none absolute left-3.5 top-1/2 size-4 -translate-y-1/2 text-slate-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" stroke-linecap="round"><circle cx="11" cy="11" r="7" /><path d="M20 20l-3.5-3.5" /></svg>
            <input type="search" data-card-search="{{ implode(' ', array_column($groups, 'key')) }}" placeholder="{{ __('Yönetimde ara… (ör. şehir, çeviri, sosyal medya, resim)') }}" autocomplete="off"
                class="block w-full rounded-xl border border-slate-200 bg-white py-2.5 pl-10 pr-3.5 text-sm outline-none transition placeholder:text-slate-400 focus:border-brand-900 focus:ring-4 focus:ring-brand-900/10">
        </div>
        <p class="inline-flex items-center gap-1.5 px-1 text-xs text-slate-500">
            <svg class="size-4 text-slate-400" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><circle cx="9" cy="6" r="1.5"/><circle cx="15" cy="6" r="1.5"/><circle cx="9" cy="12" r="1.5"/><circle cx="15" cy="12" r="1.5"/><circle cx="9" cy="18" r="1.5"/><circle cx="15" cy="18" r="1.5"/></svg>
            {{ __('Sırayı değiştirmek için satırı soldaki tutamaçtan tutup sürükle.') }}
            @foreach ($groups as $group)
                <span class="hidden font-semibold text-emerald-700" data-order-saved="{{ $group['key'] }}">✓ {{ __('Sıra kaydedildi') }}</span>
            @endforeach
        </p>
    </div>

    {{-- ETİKETLER: tıklanan kategori tek başına kalır; "Tümü" hepsini gösterir. Seçim tarayıcıda hatırlanır. --}}
    @php
        $tags = array_merge(
            [['key' => '', 'title' => __('Tümü'), 'color' => 'brand', 'count' => count($cards), 'icon' => '<rect x="3" y="3" width="7" height="7" rx="1.5" /><rect x="14" y="3" width="7" height="7" rx="1.5" /><rect x="3" y="14" width="7" height="7" rx="1.5" /><rect x="14" y="14" width="7" height="7" rx="1.5" />']],
            array_map(fn ($g) => $g + ['count' => count($g['cards'])], $groups),
        );
    @endphp
    <div class="mb-6 flex flex-wrap gap-2" data-box-filter>
        @foreach ($tags as $tag)
            <button type="button" data-box-tag="{{ $tag['key'] }}"
                data-on="{{ \App\Support\SectionColor::classes($tag['color'], 'solid') }} shadow-md ring-0"
                data-off="{{ \App\Support\SectionColor::classes($tag['color'], 'soft') }} ring-1 ring-inset ring-current/15 hover:shadow-sm"
                class="inline-flex flex-1 items-center justify-center gap-2 whitespace-nowrap rounded-xl px-4 py-2.5 text-sm font-semibold transition">
                <svg class="size-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">{!! $tag['icon'] !!}</svg>
                {{ $tag['title'] }}
                <span class="rounded-full bg-current/15 px-1.5 text-xs leading-5">{{ $tag['count'] }}</span>
            </button>
        @endforeach
    </div>

    @foreach ($groups as $group)
    <section class="mb-6" data-box="{{ $group['key'] }}" data-card-section="{{ $group['key'] }}">
    <h2 class="mb-2 flex items-center gap-2 px-1 text-xs font-bold uppercase tracking-wide {{ \App\Support\SectionColor::classes($group['color'], 'text') }}">
        <span class="grid size-6 place-items-center rounded-lg {{ \App\Support\SectionColor::classes($group['color'], 'solid') }}">
            <svg class="size-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">{!! $group['icon'] !!}</svg>
        </span>
        {{ $group['title'] }}
    </h2>
    {{-- kategorinin kısa açıklaması: burada ne var, ne işe yarar --}}
    @if ($group['description'] ?? '')
        <p class="-mt-0.5 mb-2.5 px-1 text-sm font-medium text-slate-700">{{ $group['description'] }}</p>
    @endif
    {{-- hesap düğmesi olan kutuda (Sosyal medya) durum yazıları ve düğmeler alt alta aynı hizada durur --}}
    @php($hasAccounts = collect($group['cards'])->contains(fn ($c) => filled($c['account'] ?? null)))
    <x-admin.card class="overflow-hidden">
    <div class="divide-y divide-slate-200/70" data-sortable-grid data-sortable-list data-order-key="{{ $group['key'] }}" data-order-url="{{ route('cards.order') }}">
        @foreach ($group['cards'] as $card)
            <a href="{{ $card['url'] }}" target="_blank" rel="noopener"
                class="group flex items-center gap-3 px-3 py-3.5 transition hover:bg-slate-50 focus-visible:bg-slate-50 focus-visible:outline-none sm:gap-4 sm:px-4" data-card="{{ $card['key'] }}"
                data-search="{{ mb_strtolower($group['title'] . ' ' . __($card['title']) . ' ' . __($card['description'])) }}">
                {{-- sürükleme tutamacı --}}
                <span data-drag-handle draggable="true" title="{{ __('Sürükleyerek sırala') }}" aria-label="{{ __('Sürükleyerek sırala') }}"
                    class="grid h-10 w-6 shrink-0 cursor-grab place-items-center rounded-lg text-slate-300 transition hover:bg-slate-100 hover:text-slate-500 active:cursor-grabbing">
                    <svg class="size-4" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><circle cx="9" cy="6" r="1.5"/><circle cx="15" cy="6" r="1.5"/><circle cx="9" cy="12" r="1.5"/><circle cx="15" cy="12" r="1.5"/><circle cx="9" cy="18" r="1.5"/><circle cx="15" cy="18" r="1.5"/></svg>
                </span>
                @if (\App\Support\BrandIcons::has($card['brand'] ?? ''))
                    {{-- sosyal medya: markanın gerçek logosu ve rengi --}}
                    <span class="grid size-10 shrink-0 place-items-center rounded-xl text-white shadow-sm" style="background: {{ \App\Support\BrandIcons::background($card['brand']) }}">{!! \App\Support\BrandIcons::svg($card['brand']) !!}</span>
                @else
                    <span class="grid size-10 shrink-0 place-items-center rounded-xl shadow-sm {{ \App\Support\SectionColor::classes($card['color'], 'solid') }}">
                        <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">{!! $card['icon'] !!}</svg>
                    </span>
                @endif
                <span class="min-w-0 flex-1">
                    <span class="block font-semibold text-slate-900">{{ __($card['title']) }}</span>
                    <span class="block truncate text-sm text-slate-500">{{ __($card['description']) }}</span>
                </span>
                <span class="hidden shrink-0 flex-wrap gap-1.5 sm:flex {{ $hasAccounts ? 'w-48 justify-start' : 'justify-end' }}">
                    {{-- mor: bu bölümde çevirisi unutulan kayıt sayısı --}}
                    @if ($card['todo'] ?? 0)
                        <span class="inline-flex items-center gap-1 rounded-full bg-purple-500 px-2.5 py-1 text-xs font-semibold text-white" title="{{ __(':count kaydın çevirisi eksik', ['count' => $card['todo']]) }}">
                            <svg class="size-3" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m5 8 6 6M4 14l6-6 2-3M2 5h12M22 22l-5-10-5 10M14 18h6" /></svg>{{ __(':count çeviri eksik', ['count' => $card['todo']]) }}
                        </span>
                    @endif
                    @if ($card['missing'] ?? 0)
                        <span class="rounded-full bg-rose-500 px-2.5 py-1 text-xs font-semibold text-white">{{ __(':count resim eksik', ['count' => $card['missing']]) }}</span>
                    @endif
                    {{-- durum: yeşil = her şey yolunda; kırmızı sadece uyarıda (eksik, kapalı, hata) --}}
                    <span class="rounded-full px-2.5 py-1 text-xs font-semibold {{ ($card['warn'] ?? false) ? 'bg-rose-50 text-rose-700' : 'bg-emerald-50 text-emerald-700' }}">{{ $card['stat'] }}</span>
                </span>
                @if (\App\Services\Channels\Channel::safeUrl($card['account'] ?? null))
                    {{-- hesaba git: kart bağlantısının içinde olduğu için düğme yeni sekmede hesabı açar, kartı açmaz.
                         Markanın kendi renginde; üstüne gelince hafif kalkar, ok fırlar --}}
                    @php($accountColor = \App\Support\BrandIcons::background($card['brand'] ?? ''))
                    <span role="link" tabindex="0" title="{{ __('Hesaba git') }}"
                        onclick="event.preventDefault(); event.stopPropagation(); window.open(@js($card['account']), '_blank', 'noopener')"
                        onkeydown="if (event.key === 'Enter') { event.preventDefault(); event.stopPropagation(); window.open(@js($card['account']), '_blank', 'noopener'); }"
                        style="background: {{ $accountColor }}"
                        class="group/acc relative inline-flex w-32 shrink-0 items-center justify-center gap-1.5 overflow-hidden rounded-xl px-3 py-2 text-xs font-bold text-white shadow-md ring-1 ring-inset ring-white/20 transition duration-200 hover:-translate-y-0.5 hover:shadow-lg hover:brightness-110 active:translate-y-0">
                        <span class="pointer-events-none absolute inset-0 bg-gradient-to-b from-white/25 to-transparent"></span>
                        <span class="relative">{{ __('Hesaba git') }}</span>
                        <span class="relative grid size-5 place-items-center rounded-full bg-white/25 transition duration-200 group-hover/acc:translate-x-0.5 group-hover/acc:-translate-y-0.5 group-hover/acc:bg-white/35">
                            <svg class="size-3" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M7 17 17 7M8 7h9v9" /></svg>
                        </span>
                    </span>
                @elseif ($hasAccounts)
                    {{-- düğmesi olmayan satırda boşluk: diğer satırlarla hizalı kalsın --}}
                    <span class="hidden w-32 shrink-0 sm:block" aria-hidden="true"></span>
                @endif
                <svg class="size-4 shrink-0 text-slate-300 transition group-hover:translate-x-0.5 group-hover:text-slate-500" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m9 6 6 6-6 6" /></svg>
            </a>
        @endforeach
    </div>
    </x-admin.card>
    </section>
    @endforeach
    <p class="hidden py-12 text-center text-sm text-slate-500" data-card-empty="{{ $groups[0]['key'] }}">{{ __('Aramana uyan bölüm yok.') }}</p>

    @push('scripts')
        <script>
            (() => {
                const bar = document.querySelector('[data-box-filter]');
                if (!bar) return;
                const list = (tag, name) => (tag.dataset[name] ?? '').split(/\s+/).filter(Boolean);
                const store = 'management_box_filter';
                const pick = (key) => {
                    if (key && !document.querySelector(`[data-box="${key}"]`)) key = '';
                    bar.querySelectorAll('[data-box-tag]').forEach((tag) => {
                        const active = tag.dataset.boxTag === key;
                        tag.classList.remove(...list(tag, 'on'), ...list(tag, 'off'));
                        tag.classList.add(...list(tag, active ? 'on' : 'off'));
                        tag.setAttribute('aria-pressed', active);
                    });
                    // Arama kutusu bölümleri .hidden ile gizler; etiket ayrı (style) gizler, ikisi çakışmaz
                    document.querySelectorAll('[data-box]').forEach((box) => { box.style.display = key && box.dataset.box !== key ? 'none' : ''; });
                    try { localStorage.setItem(store, key); } catch (e) {}
                };
                bar.addEventListener('click', (e) => { const tag = e.target.closest('[data-box-tag]'); if (tag) pick(tag.dataset.boxTag); });
                // Arama her şeyde arasın: yazmaya başlayınca "Tümü"ne dön
                document.querySelector('[data-card-search]')?.addEventListener('input', (e) => { if (e.target.value) pick(''); });
                let saved = '';
                try { saved = localStorage.getItem(store) ?? ''; } catch (e) {}
                pick(saved);
            })();
        </script>
    @endpush
@endsection
