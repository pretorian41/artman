<?php

declare(strict_types=1);

namespace App\Infrastructure\Media;

use App\Application\Media\ImageProcessorInterface;

/**
 * Optimized: JPEG (widest compatibility, required by Instagram), long side ≤ 2048 px.
 * Thumbnail: WebP, long side ≤ 800 px. Responsive variants for the site: WebP, 1280 and 2048 px.
 * Metadata (EXIF, GPS) is stripped from derived files; the original is left unchanged.
 */
final readonly class ImagickImageProcessor implements ImageProcessorInterface
{
    private const int OPTIMIZED_QUALITY = 85;
    private const int THUMBNAIL_QUALITY = 80;
    private const int VARIANT_QUALITY = 80;

    public function process(string $sourceFile, string $optimizedFile, string $thumbnailFile): array
    {
        $image = $this->load($sourceFile);
        $width = $image->getImageWidth();
        $height = $image->getImageHeight();

        try {
            $this->writeOptimized(clone $image, $optimizedFile);
            $this->writeThumbnail(clone $image, $thumbnailFile);
        } finally {
            $image->clear();
        }

        return ['width' => $width, 'height' => $height];
    }

    public function writeResponsiveVariants(string $sourceFile, array $targets): void
    {
        $image = $this->load($sourceFile);
        try {
            foreach ($targets as $maxSide => $target) {
                $variant = clone $image;
                $this->fit($variant, $maxSide);
                $variant->stripImage();
                $variant->setImageFormat('webp');
                $variant->setImageCompressionQuality(self::VARIANT_QUALITY);
                $this->write($variant, $target);
            }
        } finally {
            $image->clear();
        }
    }

    /**
     * Reads the source with the first frame only, EXIF orientation applied and sRGB colors.
     */
    private function load(string $sourceFile): \Imagick
    {
        $image = new \Imagick();
        $image->setResourceLimit(\Imagick::RESOURCETYPE_MEMORY, 256 * 1024 * 1024);
        $image->readImage($sourceFile);

        // Animated WebP/multi-frame file: take the first frame.
        if ($image->getNumberImages() > 1) {
            $image->setIteratorIndex(0);
            $first = $image->getImage();
            $image->clear();
            $image = $first;
        }

        $this->applyExifOrientation($image);

        if (\Imagick::COLORSPACE_CMYK === $image->getImageColorspace()) {
            $image->transformImageColorspace(\Imagick::COLORSPACE_SRGB);
        }

        return $image;
    }

    private function writeOptimized(\Imagick $image, string $target): void
    {
        // JPEG has no transparency: transparent PNG/WebP are placed on a white background.
        $image->setImageBackgroundColor('white');
        $image->setImageAlphaChannel(\Imagick::ALPHACHANNEL_REMOVE);
        $image = $image->mergeImageLayers(\Imagick::LAYERMETHOD_FLATTEN);

        $this->fit($image, self::OPTIMIZED_MAX_SIDE);
        $image->stripImage();
        $image->setImageFormat('jpeg');
        $image->setImageCompressionQuality(self::OPTIMIZED_QUALITY);
        $image->setInterlaceScheme(\Imagick::INTERLACE_PLANE);

        $this->write($image, $target);
    }

    private function writeThumbnail(\Imagick $image, string $target): void
    {
        $this->fit($image, self::THUMBNAIL_MAX_SIDE);
        $image->stripImage();
        $image->setImageFormat('webp');
        $image->setImageCompressionQuality(self::THUMBNAIL_QUALITY);

        $this->write($image, $target);
    }

    private function fit(\Imagick $image, int $maxSide): void
    {
        if (max($image->getImageWidth(), $image->getImageHeight()) > $maxSide) {
            $image->resizeImage($maxSide, $maxSide, \Imagick::FILTER_LANCZOS, 1, true);
        }
    }

    private function applyExifOrientation(\Imagick $image): void
    {
        match ($image->getImageOrientation()) {
            \Imagick::ORIENTATION_TOPRIGHT => $image->flopImage(),
            \Imagick::ORIENTATION_BOTTOMRIGHT => $image->rotateImage('none', 180),
            \Imagick::ORIENTATION_BOTTOMLEFT => $image->flipImage(),
            \Imagick::ORIENTATION_LEFTTOP => $image->transposeImage(),
            \Imagick::ORIENTATION_RIGHTTOP => $image->rotateImage('none', 90),
            \Imagick::ORIENTATION_RIGHTBOTTOM => $image->transverseImage(),
            \Imagick::ORIENTATION_LEFTBOTTOM => $image->rotateImage('none', -90),
            default => null,
        };
        $image->setImageOrientation(\Imagick::ORIENTATION_TOPLEFT);
    }

    private function write(\Imagick $image, string $target): void
    {
        $directory = \dirname($target);
        if (!is_dir($directory) && !@mkdir($directory, 0o775, true) && !is_dir($directory)) {
            throw new \RuntimeException(\sprintf('Cannot create directory "%s".', $directory));
        }

        $tmp = $target.'.'.bin2hex(random_bytes(4)).'.tmp';
        try {
            $image->writeImage($image->getImageFormat().':'.$tmp);
            @chmod($tmp, 0o644);
            if (!rename($tmp, $target)) {
                throw new \RuntimeException(\sprintf('Cannot write "%s".', $target));
            }
        } finally {
            if (is_file($tmp)) {
                @unlink($tmp);
            }
            $image->clear();
        }
    }
}
