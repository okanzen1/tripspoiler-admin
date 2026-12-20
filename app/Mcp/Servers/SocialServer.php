<?php

namespace App\Mcp\Servers;

use App\Mcp\Social;
use Laravel\Mcp\Server;
use Laravel\Mcp\Server\Attributes\Instructions;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Version;

/**
 * ChatGPT (ve diğer uzak MCP istemcileri) için SOSYAL MEDYA bağlantısı: https://admin.tripspoiler.com/mcp/social
 * Yalnızca yazıları okur, paylaşım görseli hazırlar / yükler ve paylaşım planlar (panel saatinde kendisi paylaşır); site içeriğini değiştiremez.
 * Giriş: OAuth (panel admin hesabı), routes/ai.php.
 */
#[Name('TripSpoiler Social')]
#[Version('1.0.0')]
#[Instructions(<<<'TXT'
You help the owner of TripSpoiler (a travel guide site) post its articles on Instagram and TikTok, about every two days. TripSpoiler publishes the posts itself through its own Instagram and TikTok connection. Do not use Metricool.

Workflow for one post:
1. get_articles with not_shared_since_days (e.g. 60) to find articles that were not posted recently; pick one that fits (season, variety of destinations).
2. get_article for the details and the available images.
3. prepare_social_image (layout "titled" by default) with the article. It returns a public HTTPS .jpg URL (1080x1350). If the photo is too small, try another image of the article, or upload_social_image a better one and use that URL.
4. log_social_post with the article, platform, status "scheduled", shared_at (when to publish; leave out for right now), image_url and a caption that links to the article URL (with hashtags). Log each platform separately. TripSpoiler publishes it at that time (checked every minute) and records the result itself.
5. Later, get_shared_articles shows each post's result: published (with post_url) or failed (with error). To move or fix a planned post, or cancel it, call log_social_post again with its post_id.

Rules: never post an article that get_shared_articles shows as shared on the same platform in the last 30 days unless the owner asks. Never invent prices, dates or facts; use only the article text. Do not use the rabbit logo; the images already carry the TripSpoiler wordmark. Never mark a post published or failed yourself. Ask the owner before scheduling if anything is unclear.
TXT)]
class SocialServer extends Server
{
    protected array $tools = [
        Social\GetArticles::class,
        Social\GetArticle::class,
        Social\PrepareSocialImage::class,
        Social\UploadSocialImage::class,
        Social\GetSharedArticles::class,
        Social\LogSocialPost::class,
    ];
}
