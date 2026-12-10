<?php

declare(strict_types=1);

namespace App\Application\Catalog\View;

/**
 * A processed image with public URLs of its derived versions.
 */
final readonly class ImageView
{
    public function __construct(
        public string $id,
        public string $url,
        public int $width,
        public int $height,
        public string $thumbnailUrl,
        public int $thumbnailWidth,
        public int $thumbnailHeight,
        public string $alt,
        /** @var list<array{url: string, width: int}> WebP variants, smallest first */
        public array $variants = [],
    ) {
    }

    /**
     * For <img srcset>: the WebP thumbnail and WebP variants with their actual widths. Images without variants
     * (processed earlier) fall back to the thumbnail + the optimized JPEG.
     */
    public function srcset(): string
    {
        $candidates = [$this->thumbnailWidth => $this->thumbnailUrl];
        $larger = [] !== $this->variants ? $this->variants : [['url' => $this->url, 'width' => $this->width]];
        foreach ($larger as $variant) {
            $candidates[$variant['width']] ??= $variant['url'];
        }
        ksort($candidates);

        return implode(', ', array_map(static fn (int $width, string $url): string => \sprintf('%s %dw', $url, $width), array_keys($candidates), $candidates));
    }
}
