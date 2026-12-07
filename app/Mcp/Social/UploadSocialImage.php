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

#[Name('upload_social_image')]
#[Description('Store an external image on the TripSpoiler server (from a public https URL, or base64 data). Only JPEG/PNG/WebP up to 15 MB and 40 megapixels; private/internal network addresses are refused. The image is re-encoded as JPEG (longest side max 2160 px, metadata removed) and gets a public, permanent HTTPS .jpg URL. Pass that URL to prepare_social_image to make a 1080x1350 post.')]
class UploadSocialImage extends SocialTool
{
    protected ?int $perMinute = 10;

    public function schema(JsonSchema $schema): array
    {
        return [
            'image_url' => $schema->string()->description('Public https URL of the image'),
            'image_base64' => $schema->string()->description('Alternative to image_url: the image file as base64 (data: URL prefix allowed)'),
            'article' => $schema->string()->description('Optional article id or slug this image belongs to'),
        ];
    }

    protected function run(Request $request): array
    {
        $data = $request->validate([
            'image_url' => ['nullable', 'string', 'max:2000'],
            'image_base64' => ['nullable', 'string', 'max:' . (int) ceil(SafeImageFetcher::MAX_BYTES * 4 / 3) + 100],
            'article' => ['nullable', 'string', 'max:255'],
        ]);
        if (empty($data['image_url']) === empty($data['image_base64'])) {
            throw new RuntimeException('Give exactly one of image_url or image_base64.');
        }
        $blog = !empty($data['article']) ? $this->article($data['article']) : null;

        $fetcher = app(SafeImageFetcher::class);
        if (!empty($data['image_url'])) {
            $source = $fetcher->fetch($data['image_url']);
        } else {
            $raw = preg_replace('/^data:image\/[a-z+]+;base64,/i', '', trim($data['image_base64']));
            $bytes = base64_decode(preg_replace('/\s+/', '', (string) $raw), true);
            if ($bytes === false) {
                throw new RuntimeException('image_base64 is not valid base64.');
            }
            $source = $fetcher->validate($bytes);
        }

        $normal = app(SocialImageMaker::class)->normalize($source['bytes']);
        $path = 'social/' . now()->format('Y/m') . '/' . Str::lower(Str::random(20)) . '.jpg';
        Storage::disk('media')->put($path, $normal['jpeg'], ['visibility' => 'public']);

        $image = SocialImage::create([
            'blog_id' => $blog?->id,
            'user_id' => $request->user()?->id,
            'kind' => 'uploaded',
            'path' => $path,
            'width' => $normal['width'],
            'height' => $normal['height'],
            'bytes' => strlen($normal['jpeg']),
            'source_url' => $data['image_url'] ?? null,
        ]);

        return $image->toSummary();
    }
}
