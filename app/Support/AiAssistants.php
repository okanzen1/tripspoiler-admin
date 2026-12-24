<?php

namespace App\Support;

use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Database\Eloquent\Builder;

/**
 * Yapay zekâ asistanları: siteyi okuyan tarayıcıları (ai_crawler_hits.bot) ve ziyaretçi gönderen asistanları
 * (visits.referrer_host / utm_source) panelde anlaşılır adla gösterir.
 * Site kaynak adlarını tek biçime çevirerek yazar (tripspoiler/app/Support/Tracker.php AI_REFERRERS: chat.openai.com → chatgpt.com);
 * eski kayıtlar için farklı yazımlar da burada tanınır.
 */
class AiAssistants
{
    /** Kaynak (yönlendiren site ya da utm_source) → asistan adı */
    public const SOURCES = [
        'chatgpt.com' => 'ChatGPT',
        'chat.openai.com' => 'ChatGPT',
        'com.openai.chatgpt' => 'ChatGPT',
        'chatgpt' => 'ChatGPT',
        'perplexity.ai' => 'Perplexity',
        'perplexity' => 'Perplexity',
        'gemini.google.com' => 'Gemini',
        'bard.google.com' => 'Gemini',
        'gemini' => 'Gemini',
        'copilot.microsoft.com' => 'Copilot',
        'copilot.cloud.microsoft' => 'Copilot',
        'copilot.com' => 'Copilot',
        'copilot' => 'Copilot',
        'claude.ai' => 'Claude',
        'claude' => 'Claude',
        'deepseek.com' => 'DeepSeek',
        'chat.deepseek.com' => 'DeepSeek',
        'mistral.ai' => 'Mistral',
        'chat.mistral.ai' => 'Mistral',
        'grok.com' => 'Grok',
        'meta.ai' => 'Meta AI',
        'you.com' => 'You.com',
        'phind.com' => 'Phind',
        'kagi.com' => 'Kagi',
    ];

    /** Asistanın rengi (rozet ve çubuk): sınıflar tam yazılı ki Tailwind derlemede bulsun */
    public const TONES = [
        'ChatGPT' => 'bg-emerald-500',
        'Perplexity' => 'bg-cyan-500',
        'Gemini' => 'bg-blue-500',
        'Copilot' => 'bg-sky-500',
        'Claude' => 'bg-orange-500',
        'DeepSeek' => 'bg-indigo-500',
        'Mistral' => 'bg-amber-500',
        'Grok' => 'bg-slate-700',
        'Meta AI' => 'bg-blue-600',
    ];

    /**
     * Tarayıcı → [şirket, tür]. Tür: train = eğitim verisi toplar, search = asistanın arama dizini (cevapta kaynak
     * gösterir), user = biri asistana sorunca sayfayı o an okur (en değerli: gerçek bir soru var).
     */
    public const BOTS = [
        'GPTBot' => ['OpenAI', 'train'],
        'OAI-SearchBot' => ['OpenAI', 'search'],
        'ChatGPT-User' => ['OpenAI', 'user'],
        'ChatGPT' => ['OpenAI', 'user'],
        'ClaudeBot' => ['Anthropic', 'train'],
        'Claude-SearchBot' => ['Anthropic', 'search'],
        'Claude-User' => ['Anthropic', 'user'],
        'Claude-Web' => ['Anthropic', 'user'],
        'Anthropic' => ['Anthropic', 'train'],
        'PerplexityBot' => ['Perplexity', 'search'],
        'Perplexity-User' => ['Perplexity', 'user'],
        'GoogleOther' => ['Google', 'train'],
        'Google-CloudVertexBot' => ['Google', 'user'],
        'Google-Extended' => ['Google', 'train'],
        'Applebot' => ['Apple', 'search'],
        'Applebot-Extended' => ['Apple', 'train'],
        'Bingbot' => ['Microsoft (Copilot)', 'search'],
        'Bytespider' => ['ByteDance', 'train'],
        'CCBot' => ['Common Crawl', 'train'],
        'Amazonbot' => ['Amazon', 'search'],
        'Meta-ExternalAgent' => ['Meta', 'train'],
        'Meta-ExternalFetcher' => ['Meta', 'user'],
        'FacebookBot' => ['Meta', 'train'],
        'DuckAssistBot' => ['DuckDuckGo', 'user'],
        'MistralAI-User' => ['Mistral', 'user'],
        'Cohere' => ['Cohere', 'train'],
        'YouBot' => ['You.com', 'search'],
        'DeepSeekBot' => ['DeepSeek', 'train'],
        'AI2Bot' => ['Allen AI', 'train'],
        'Diffbot' => ['Diffbot', 'train'],
        'Timpibot' => ['Timpi', 'train'],
    ];

    /** Tür → [ad, açıklama, rozet sınıfı] */
    public const KINDS = [
        'user' => ['Soru üzerine', 'Biri asistana soru sordu, asistan sayfayı o an okudu', 'bg-emerald-50 text-emerald-700 ring-emerald-200'],
        'search' => ['Arama dizini', 'Asistanın arama dizini: cevaplarda kaynak olarak gösterilir', 'bg-sky-50 text-sky-700 ring-sky-200'],
        'train' => ['Eğitim', 'Model eğitimi için okur: asistan markayı ve içeriği öğrenir', 'bg-violet-50 text-violet-700 ring-violet-200'],
    ];

    /** Kaynak yapay zekâ asistanıysa adı (ör. "chatgpt.com" → "ChatGPT"), değilse null */
    public static function label(?string $source): ?string
    {
        $key = preg_replace('/^www\./', '', strtolower(trim((string) $source)));
        if ($key === '') {
            return null;
        }

        return self::SOURCES[$key] ?? (str_ends_with($key, '.perplexity.ai') ? 'Perplexity' : null);
    }

    /** @return array{0: string, 1: string} [şirket, tür] */
    public static function bot(string $name): array
    {
        return self::BOTS[$name] ?? ['—', 'train'];
    }

    public static function tone(string $assistant): string
    {
        return self::TONES[$assistant] ?? 'bg-violet-500';
    }

    /** Sorguyu yapay zekâ asistanından gelen ziyaretlere daraltır (utm_source ya da yönlendiren site) */
    public static function scope(Builder|QueryBuilder $query): Builder|QueryBuilder
    {
        $sources = array_keys(self::SOURCES);

        return $query->where(fn ($w) => $w->whereIn('utm_source', $sources)->orWhereIn('referrer_host', $sources)
            ->orWhere('referrer_host', 'like', '%.perplexity.ai'));
    }

    /**
     * SQL: kaynak ifadesi asistansa adı (ör. 'ChatGPT'), değilse ifadenin kendisi. Kaynak listesinde aynı asistanın
     * farklı yazımları (chatgpt.com, chat.openai.com) tek satırda toplansın diye.
     *
     * @return array{0: string, 1: array<int, string>} [sql, bağlamalar]
     */
    public static function sqlLabel(string $expression): array
    {
        $sql = 'CASE';
        $bindings = [];
        foreach (collect(self::SOURCES)->groupBy(fn ($name) => $name, true) as $name => $sources) {
            $keys = array_keys($sources->all());
            $sql .= " WHEN {$expression} IN (" . implode(', ', array_fill(0, count($keys), '?')) . ') THEN ?';
            array_push($bindings, ...[...$keys, $name]);
        }
        $sql .= " WHEN {$expression} LIKE ? THEN ? ELSE {$expression} END";
        array_push($bindings, '%.perplexity.ai', 'Perplexity');

        return [$sql, $bindings];
    }

    /**
     * Ziyaretin asistanı: önce utm_source (ChatGPT linke "?utm_source=chatgpt.com" ekler), yoksa yönlendiren site.
     * Analitikteki kaynak listesi de aynı sırayla bakar.
     */
    public static function forVisit(object $visit): ?string
    {
        return self::label($visit->utm_source ?? null) ?? self::label($visit->referrer_host ?? null);
    }
}
