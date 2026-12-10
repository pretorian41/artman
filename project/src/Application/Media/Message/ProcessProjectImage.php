<?php

declare(strict_types=1);

namespace App\Application\Media\Message;

/**
 * Generate the optimized version and thumbnail of an image (asynchronously, async transport).
 */
final readonly class ProcessProjectImage
{
    public function __construct(
        public string $imageId,
    ) {
    }
}
