<?php

declare(strict_types=1);

namespace Artman\SocialPublishing\Integration;

final readonly class PublishImage
{
    public function __construct(
        /** Public HTTPS URL of the optimized JPEG version. */
        public string $url,
        public ?string $altText,
    ) {
    }
}
