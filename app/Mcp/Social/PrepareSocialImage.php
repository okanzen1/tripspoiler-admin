<?php

namespace App\Mcp\Social;

use App\Models\SocialImage;
use App\Services\Social\SafeImageFetcher;
use App\Services\Social\SocialImageMaker;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Laravel\Mcp\Request;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use RuntimeException;

#[Name('prepare_social_image')]
#[Description('Create a 1080x1350 (4:5) Instagram/TikTok image from an article photo. The photo is never stretched; it is only cropped slightly when it is already close to 4:5, otherwise it is shown whole on a blurred background with safe margins. Layout "titled" (default) adds the headline and the TripSpoiler wordmark in a dark band; "clean" shows only the photo with a small TripSpoiler wordmark. Returns a public, permanent HTTPS .jpg URL that Instagram and TikTok can read without login; give it to log_social_post as image_url.')]
class PrepareSocialImage extends SocialTool
{
    protected ?int $perMinute = 10;

    public function schema(JsonSchema $schema): array
    {
        return [
            'article' => $schema->string()->description('Article id or slug. Its cover is used when image_url is empty; its title is the default headline.'),
            'image_url' => $schema->string()->description('https URL of the photo: one of the article images (get_article), an upload_social_image URL, or another public image'),
            'layout' => $schema->string()->enum(SocialImageMaker::LAYOUTS)->description('titled (default) or clean'),
            'headline' => $schema->string()->description('Text for the titled layout (max 160 characters). Default: the article title.'),
            'fit' => $schema->string()->enum(SocialImageMaker::FITS)->description('auto (default): crop at most 12% when close to 4:5, else show whole; contain: never crop; cover: fill, allowed up to 25% crop'),
            'focus_y' => $schema->integer()->description('Vertical focus 0-100 for cropping (0 top, 50 centre, 100 bottom). Default: the cover focus or 50.'),
        ];
    }

    protected function run(Request $request): array
    {
        $data = $request->validate([
            'article' => ['nullable', 'string', 'max:255'],
            'image_url' => ['nullable', 'string', 'max:2000'],
            'layout' => ['nullable', 'in:' . implode(',', SocialImageMaker::LAYOUTS)],
            'headline' => ['nullable', 'string', 'max:300'],
            'fit' => ['nullable', 'in:' . implode(',', SocialImageMaker::FITS)],
            'focus_y' => ['nullable', 'integer', 'min:0', 'max:100'],
        ]);

        $blog = !empty($data['article']) ? $this->article($data['article']) : null;
        $cover = $blog ? Articles::coverImage($blog) : null;
        $url = $data['image_url'] ?? $cover['url'] ?? null;
        if (!$url) {
            throw new RuntimeException('Give an article or an image_url.');
        }
        $layout = $data['layout'] ?? 'titled';
        $headline = $data['headline'] ?? ($blog ? (string) $blog->getTranslation('title', 'en', false) : null);
        $focus = $data['focus_y'] ?? ($cover && $url === $cover['url'] ? $cover['focus_y'] : 50);

        $source = app(SafeImageFetcher::class)->fetch($url);
        $result = app(SocialImageMaker::class)->make($source['bytes'], $layout, $headline, $data['fit'] ?? 'auto', (int) $focus);

        $path = 'social/' . now()->format('Y/m') . '/' . Str::lower(Str::random(20)) . '.jpg';
        Storage::disk('media')->put($path, $result['jpeg'], ['visibility' => 'public']);

        $image = SocialImage::create([
            'blog_id' => $blog?->id,
            'user_id' => $request->user()?->id,
            'kind' => 'generated',
            'layout' => $layout,
            'path' => $path,
            'width' => SocialImageMaker::WIDTH,
            'height' => SocialImageMaker::HEIGHT,
            'bytes' => strlen($result['jpeg']),
            'source_url' => $url,
        ]);

        return $image->toSummary() + [
            'fit_used' => $result['fit_used'],
            'crop_percent' => $result['crop_percent'],
            'upscale' => $result['upscale'],
            'notes' => $result['notes'],
        ];
    }
}
