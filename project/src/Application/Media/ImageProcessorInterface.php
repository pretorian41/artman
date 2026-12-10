<?php

declare(strict_types=1);

namespace App\Application\Media;

interface ImageProcessorInterface
{
    /** Long side of the optimized version (JPEG), px. */
    public const int OPTIMIZED_MAX_SIDE = 2048;

    /** Long side of the thumbnail (WebP), px. */
    public const int THUMBNAIL_MAX_SIDE = 800;

    /** Long sides of the WebP variants for <img srcset> on the site (between the thumbnail and the full size). */
    public const array RESPONSIVE_MAX_SIDES = [1280, 2048];

    /**
     * Reads the image (absolute paths), applies EXIF orientation, strips metadata
     * and writes the optimized version (JPEG) and the thumbnail (WebP).
     *
     * @return array{width: int, height: int} dimensions of the original after orientation
     */
    public function process(string $sourceFile, string $optimizedFile, string $thumbnailFile): array;

    /**
     * Writes WebP versions for responsive images: long side ≤ key (px) → target file (absolute path).
     *
     * @param array<int, string> $targets
     */
    public function writeResponsiveVariants(string $sourceFile, array $targets): void;
}
