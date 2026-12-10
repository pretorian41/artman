<?php

declare(strict_types=1);

namespace Artman\SocialPublishing\Subject;

final readonly class SubjectImage
{
    public function __construct(
        /** Stable identifier (stored in the publication). */
        public string $id,
        public string $filename,
        public int $width,
        public int $height,
        /** Public HTTPS URL of the optimized JPEG version; null — the photo is still being processed. */
        public ?string $url,
        /** Thumbnail for the admin form. */
        public ?string $thumbnailUrl = null,
        public ?string $altText = null,
    ) {
    }

    public function ratio(): float
    {
        return $this->width / max(1, $this->height);
    }
}
