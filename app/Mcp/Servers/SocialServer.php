<?php

namespace App\Mcp\Servers;

use App\Mcp\Social;
use Laravel\Mcp\Server;
use Laravel\Mcp\Server\Attributes\Instructions;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Version;

/**
 * ChatGPT (ve diğer uzak MCP istemcileri) için SOSYAL MEDYA bağlantısı: https://admin.tripspoiler.com/mcp/social
 * Yalnızca yazıları okur, paylaşım görseli hazırlar / yükler ve paylaşım kaydı tutar; site içeriğini değiştiremez.
 * Giriş: OAuth (panel admin hesabı), routes/ai.php.
 */
#[Name('TripSpoiler Social')]
#[Version('1.0.0')]
#[Instructions(<<<'TXT'
You help the owner of TripSpoiler (a travel guide site) post its articles on Instagram and TikTok through Metricool, about every two days.

Workflow for one post:
1. get_articles with not_shared_since_days (e.g. 60) to find articles that were not posted recently; pick one that fits (season, variety of destinations).
2. get_article for the details and the available images.
3. prepare_social_image (layout "titled" by default) with the article. It returns a public HTTPS .jpg URL (1080x1350) that Metricool can read directly. If the photo is too small, try another image of the article, or upload_social_image a better one and use that URL.
4. Schedule/publish the post in Metricool with that image URL and a caption that links to the article URL.
5. log_social_post with the article, platform, status, shared_at (planned time), image_url, caption (with hashtags) and the Metricool post id. Log each platform separately.
6. Keep statuses current: get_shared_articles marks posts whose planned time has passed with needs_status_check = true. Check those in Metricool and update the same record (same platform + metricool_post_id) to published (with published_at and post_url when known), failed (with error) or cancelled. A passed planned time alone never means published.

Rules: never post an article that get_shared_articles shows as shared on the same platform in the last 30 days unless the owner asks. Never invent prices, dates or facts; use only the article text. Do not use the rabbit logo; the images already carry the TripSpoiler wordmark. Ask the owner before publishing if anything is unclear.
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
