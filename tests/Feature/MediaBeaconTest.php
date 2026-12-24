<?php

namespace Tests\Feature;

use App\Console\Commands\MediaBeacon;
use App\Models\Setting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/** media:beacon: resim klasörünün tam yolu siteye (ortak veritabanı) bildirilir; site önbelleği bunun için eskimez */
class MediaBeaconTest extends TestCase
{
    use RefreshDatabase;

    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = sys_get_temp_dir() . '/ts-beacon-' . uniqid();
        File::ensureDirectoryExists($this->dir . '/media/activities/2026');
        config(['filesystems.disks.media.root' => $this->dir . '/media']);
        app('filesystem')->forgetDisk('media');
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->dir);
        parent::tearDown();
    }

    public function test_writes_real_media_root_once_without_touching_site_cache(): void
    {
        $this->artisan('media:beacon')->assertSuccessful();

        $this->assertSame(realpath($this->dir . '/media'), Setting::get(MediaBeacon::SETTING));
        $this->assertNull(Setting::get('page_cache_version')); // sessiz ayar: sitenin hazır sayfaları eskimez

        $before = Setting::find(MediaBeacon::SETTING)->updated_at;
        $this->travel(2)->hours();
        $this->artisan('media:beacon')->assertSuccessful();
        $this->assertEquals($before, Setting::find(MediaBeacon::SETTING)->updated_at); // aynı yol: yeniden yazılmaz
    }
}
