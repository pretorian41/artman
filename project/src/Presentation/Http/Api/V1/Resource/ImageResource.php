<?php

declare(strict_types=1);

namespace App\Presentation\Http\Api\V1\Resource;

final readonly class ImageResource
{
    public function __construct(
        public string $id,
        public string $url,
        public int $width,
        public int $height,
        public string $alt,
        public ThumbnailResource $thumbnail,
    ) {
    }
}
