<?php

declare(strict_types=1);

namespace App\Presentation\Http\Api\V1\Resource;

final readonly class ThumbnailResource
{
    public function __construct(
        public string $url,
        public int $width,
        public int $height,
    ) {
    }
}
