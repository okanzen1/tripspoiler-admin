<?php

namespace Tests\Feature;

use App\Models\Announcement;
use App\Models\Setting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SiteCacheTest extends TestCase
{
    use RefreshDatabase;

    public function test_content_change_refreshes_site_page_cache_but_quiet_settings_do_not(): void
    {
        Setting::put('pinterest_enabled', '1');
        $this->assertNull(Setting::get('page_cache_version')); // sessiz ayar: site önbelleği tazelenmez

        Announcement::create(['text' => ['en' => 'Hello'], 'active' => true]);
        $this->assertNotNull(Setting::get('page_cache_version')); // testte konsol: hemen yazılır
    }

    public function test_draft_posts_do_not_refresh_site_until_published(): void
    {
        $blog = \App\Models\Blog::create(['title' => ['en' => 'Rome tips'], 'slug' => 'rome-tips', 'active' => false]);
        $blog->update(['slug' => 'rome-tips-2']);
        $this->assertNull(Setting::get('page_cache_version')); // taslak: sitede görünmez

        $blog->update(['active' => true]);
        $this->assertNotNull(Setting::get('page_cache_version')); // yayına girdi

        Setting::put('page_cache_version', 'eski');
        $blog->fresh()->update(['active' => false]);
        $this->assertNotSame('eski', Setting::get('page_cache_version')); // yayından kalktı

        Setting::put('page_cache_version', 'eski');
        $blog->fresh()->delete();
        $this->assertSame('eski', Setting::get('page_cache_version')); // taslak silindi
    }
}
