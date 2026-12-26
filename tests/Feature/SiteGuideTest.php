<?php

namespace Tests\Feature;

use App\Models\SectionText;
use App\Models\Setting;
use App\Models\User;
use App\Services\Translation\ModelTranslator;
use App\Support\SiteGuide;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Yönetim › Site düzeni › Site kılavuzu */
class SiteGuideTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->admin()->create());
    }

    private function form(array $data = []): array
    {
        return [...['name' => 'Holidays', 'link' => '/holidays', 'icon' => 'calendar', 'color' => 'sky', 'active' => 1], ...$data];
    }

    public function test_page_and_management_card(): void
    {
        $this->get(route('management.index'))->assertOk()->assertSee('Site kılavuzu')->assertSee(route('site-guide.index'));
        $this->get(route('site-guide.index'))->assertOk()->assertSee('Gezini planla')->assertSee('Dil seçimi')->assertSee('Aktiviteler');
        $this->assertNull(Setting::get(SiteGuide::SETTING)); // açmak ayar yazmaz
        $this->assertSame(array_keys(SiteGuide::BUILT_IN), SiteGuide::config()['order']);
    }

    public function test_editor_cannot_open(): void
    {
        $this->actingAs(User::factory()->create())->get(route('site-guide.index'))->assertRedirect();
        $this->patchJson(route('site-guide.toggle-all'))->assertStatus(403);
        $this->assertTrue(SiteGuide::config()['active']);
    }

    public function test_switches_and_site_cache(): void
    {
        $this->patchJson(route('site-guide.toggle-all'))->assertOk()->assertJson(['active' => false]);
        $this->assertNotNull(Setting::get('page_cache_version')); // sitedeki hazır sayfalar tazelenir
        $this->patchJson(route('site-guide.toggle-all'))->assertJson(['active' => true]);
        $this->patchJson(route('site-guide.toggle', 'weather'))->assertJson(['active' => false]);
        $this->assertSame(['weather'], SiteGuide::config()['off']);
        $this->patchJson(route('site-guide.toggle', 'weather'))->assertJson(['active' => true]);
        $this->assertSame([], SiteGuide::config()['off']);
        $this->patchJson(route('site-guide.toggle', 'yok'))->assertNotFound();
    }

    public function test_order_keeps_every_button(): void
    {
        $this->patchJson(route('site-guide.order'), ['key' => 'side_dock', 'order' => ['activities', 'yok', 'home']])->assertOk();
        $order = SiteGuide::config()['order'];
        $this->assertSame(['activities', 'home'], array_slice($order, 0, 2));
        $this->assertCount(count(SiteGuide::BUILT_IN), $order);
    }

    public function test_add_edit_delete_button(): void
    {
        $this->post(route('site-guide.store'), $this->form())->assertSessionHasNoErrors()->assertRedirect();
        $key = array_key_first(SiteGuide::config()['custom']);
        $this->assertSame(['link' => '/holidays', 'icon' => 'calendar', 'color' => 'sky'], SiteGuide::config()['custom'][$key]);
        $this->assertSame($key, last(SiteGuide::config()['order']));
        $text = SectionText::where('key', "dock_$key")->first();
        $this->assertSame('Holidays', $text->getTranslation('title', 'en'));
        $this->assertSame(route('site-guide.edit', $key), ModelTranslator::owner('section', $text)['url']);
        $this->get(route('site-guide.edit', $key))->assertOk()->assertSee('Holidays');
        $this->get(route('site-guide.index'))->assertOk()->assertSee('/holidays');

        // çeviri korunur, pasif kaydedilir
        $text->setTranslation('title', 'tr', 'Tatiller')->save();
        $this->put(route('site-guide.update', $key), $this->form(['name' => 'Days off', 'active' => 0]))->assertRedirect(route('site-guide.index'));
        $this->assertSame(['en' => 'Days off', 'tr' => 'Tatiller'], $text->fresh()->getTranslations('title'));
        $this->assertSame([$key], SiteGuide::config()['off']);

        $this->delete(route('site-guide.destroy', 'home'))->assertNotFound(); // hazır düğme silinmez
        $this->delete(route('site-guide.destroy', $key))->assertRedirect(route('site-guide.index'));
        $this->assertSame([], SiteGuide::config()['custom']);
        $this->assertNotContains($key, SiteGuide::config()['order']);
        $this->assertNull($text->fresh());
    }

    public function test_links_are_checked(): void
    {
        foreach (['javascript:alert(1)', 'JaVaScript:alert(1)', 'data:text/html,x', '//evil.com', '/\\evil.com', 'blog', 'https://', "/a b", 'ftp://x.com'] as $link) {
            $this->post(route('site-guide.store'), $this->form(['link' => $link]))->assertSessionHasErrors('link');
        }
        $this->post(route('site-guide.store'), $this->form(['icon' => 'yok', 'color' => 'yok', 'name' => '']))->assertSessionHasErrors(['icon', 'color', 'name']);
        $this->assertSame([], SiteGuide::config()['custom']);

        config(['site.url' => 'https://tripspoiler.com']);
        $this->assertSame('/blog?x=1', SiteGuide::normalizeLink('https://www.tripspoiler.com/en/blog?x=1'));
        $this->assertSame('/', SiteGuide::normalizeLink('https://tripspoiler.com/en'));
        $this->assertSame('/energy', SiteGuide::normalizeLink('/energy'));
        $this->assertSame('https://example.com/en/a', SiteGuide::normalizeLink('https://example.com/en/a'));
    }
}
