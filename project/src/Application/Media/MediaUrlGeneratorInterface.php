<?php

declare(strict_types=1);

namespace App\Application\Media;

interface MediaUrlGeneratorInterface
{
    /**
     * Absolute public URL of a derived image (optimized/ or thumbnails/).
     * These URLs are used by both the site and Instagram/Pinterest.
     *
     * @throws \InvalidArgumentException for originals — they are never published
     */
    public function publicUrl(string $path): string;
}
