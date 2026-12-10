<?php

declare(strict_types=1);

namespace App\Application\Media\Message;

/** Add WebP variants to an image processed before they existed (app:media:generate-variants). */
final readonly class GenerateImageVariants
{
    public function __construct(
        public string $imageId,
    ) {
    }
}
