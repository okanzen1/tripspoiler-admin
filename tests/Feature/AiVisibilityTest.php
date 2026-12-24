<?php

namespace Tests\Feature;

use App\Models\AffiliateClick;
use App\Models\User;
use App\Models\Visit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Analitik › Yapay zekâ: bot okumaları (ai_crawler_hits, site yazar), asistanlardan gelen ziyaretçiler ve partner
 * tıklamaları; kaynak listesinde asistan adı; günlük raporda dünün satırı.
 */
class AiVisibilityTest extends TestCase
{
    use RefreshDatabase;

    private function hit(string $bot, string $path, int $hits, $date): void
    {
        DB::table('ai_crawler_hits')->insert(['date' => $date->toDateString(), 'bot' => $bot, 'path' => $path, 'hits' => $hits, 'last_at' => now()]);
    }

    public function test_page_shows_bots_pages_and_referred_visitors(): void
    {
        $this->hit('GPTBot', '/en/blog/rome-in-3-days', 12, now());
        $this->hit('ChatGPT-User', '/en/blog/rome-in-3-days', 3, now());
        $this->hit('ClaudeBot', '/en/cities/paris', 5, now()->subDays(2));
        Visit::create(['visitor_id' => 'v1', 'session_id' => 's1', 'path' => '/en/activities/colosseum', 'page_type' => 'activity',
            'referrer_host' => 'chatgpt.com', 'utm_source' => 'chatgpt.com', 'country' => 'DE', 'device' => 'mobile', 'created_at' => now()]);
        Visit::create(['visitor_id' => 'v2', 'session_id' => 's2', 'path' => '/en', 'page_type' => 'home',
            'referrer_host' => 'perplexity.ai', 'device' => 'mobile', 'created_at' => now()]);
        AffiliateClick::create(['visitor_id' => 'v1', 'session_id' => 's1', 'partner' => 'getyourguide', 'path' => '/en/activities/colosseum',
            'target_url' => 'https://partner.example/x', 'created_at' => now()]);

        $this->actingAs(User::factory()->create())->get(route('ai-visibility.index'))
            ->assertOk()
            ->assertSee('GPTBot')->assertSee('ClaudeBot')->assertSee('Soru üzerine')
            ->assertSee('/en/blog/rome-in-3-days')
            ->assertSee('ChatGPT')->assertSee('Perplexity')
            ->assertSee('data-live="ai-cards"', false);
    }

    public function test_sources_list_names_ai_assistants(): void
    {
        foreach (['chatgpt.com', 'chat.openai.com'] as $i => $host) {
            Visit::create(['visitor_id' => "v{$i}", 'session_id' => "s{$i}", 'path' => '/en', 'page_type' => 'home',
                'referrer_host' => $host, 'device' => 'mobile', 'created_at' => now()]);
        }

        $sources = (new \App\Services\Analytics(7))->sources();
        $this->assertSame(['ChatGPT'], $sources->pluck('label')->all());
        $this->assertSame(2, $sources->first()->total);
    }

    public function test_daily_report_shows_yesterdays_ai_line(): void
    {
        $this->hit('PerplexityBot', '/en/cities/rome', 9, now()->subDay());

        $this->actingAs(User::factory()->admin()->create())->get(route('reports.daily'))
            ->assertOk()->assertSee('Yapay zekâ')->assertSee('bot okuması');
    }
}
