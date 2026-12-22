<?php

namespace App\Support;

use App\Models\Activity;
use App\Models\Attraction;

/**
 * Bağlantısı eksik içerik (menüdeki mavi sayılar):
 * - kendine ait blogu olmayan aktiviteler (her ürünün bir blogu olmalı),
 * - hiçbir aktivitenin bağlı olmadığı yerler (sayfada bilet/ürün görünmez).
 */
class LinkTodo
{
    public static function activitiesWithoutBlog(): int
    {
        static $count = null;

        return $count ??= \Illuminate\Support\Facades\Cache::remember('menu-count:activitiesWithoutBlog', 60, fn () => Activity::doesntHave('blogs')->count());
    }

    public static function attractionsWithoutActivity(): int
    {
        static $count = null;

        return $count ??= \Illuminate\Support\Facades\Cache::remember('menu-count:attractionsWithoutActivity', 60, fn () => Attraction::doesntHave('activities')->count());
    }
}
