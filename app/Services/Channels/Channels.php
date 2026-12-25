<?php

namespace App\Services\Channels;

/** Paylaşım kanallarının listesi (panel sırası) */
class Channels
{
    public const ALL = [
        'bluesky' => Bluesky::class,
        'mastodon' => Mastodon::class,
        'telegram' => Telegram::class,
        'facebook' => FacebookPage::class,
        'threads' => Threads::class,
        'blogger' => Blogger::class,
        'nostr' => Nostr::class,
        'pixelfed' => Pixelfed::class,
        'misskey' => Misskey::class,
        'wordpress' => WordPressCom::class,
        'plurk' => Plurk::class,
        'livedoor' => Livedoor::class,
        'reddit' => Reddit::class,
    ];

    /** @return array<string, Channel> */
    public static function all(): array
    {
        return array_map(fn ($class) => app($class), self::ALL);
    }

    public static function get(string $key): Channel
    {
        abort_unless(isset(self::ALL[$key]), 404);

        return app(self::ALL[$key]);
    }
}
