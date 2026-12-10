<?php

declare(strict_types=1);

namespace App\Application\Media;

use App\Domain\Catalog\Entity\ProjectImage;

/**
 * Which WebP variants an image gets and where they are stored.
 *
 * Sizes larger than the original are not upscaled: the first size reaching the original's long side becomes
 * a full-size WebP, larger ones are skipped. Files live next to the optimized JPEG (publicly served).
 */
final class ResponsiveVariants
{
    /**
     * @return array<int, string> long side (px) => relative storage path
     */
    public static function paths(ProjectImage $image): array
    {
        $key = pathinfo($image->getStoragePath(), \PATHINFO_FILENAME);
        $longSide = max($image->getWidth(), $image->getHeight());

        $paths = [];
        foreach (ImageProcessorInterface::RESPONSIVE_MAX_SIDES as $maxSide) {
            $paths[$maxSide] = \sprintf('%s/%s/%s-%d.webp', MediaStorageInterface::OPTIMIZED, substr($key, 0, 2), $key, $maxSide);
            if ($maxSide >= $longSide) {
                break;
            }
        }

        return $paths;
    }

    /**
     * Writes the variants of a processed image and stores their paths on the entity.
     */
    public static function generate(ProjectImage $image, ImageProcessorInterface $processor, MediaStorageInterface $storage): void
    {
        $paths = self::paths($image);
        $processor->writeResponsiveVariants(
            $storage->absolutePath($image->getStoragePath()),
            array_map($storage->absolutePath(...), $paths),
        );
        $image->setVariants($paths);
    }
}
