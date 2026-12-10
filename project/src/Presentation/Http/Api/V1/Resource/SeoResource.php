<?php

declare(strict_types=1);

namespace App\Presentation\Http\Api\V1\Resource;

/**
 * Ready-made SEO metadata so the SPA renders the same tags as Twig.
 */
final readonly class SeoResource
{
    public function __construct(
        public string $title,
        public ?string $description,
        public string $canonicalUrl,
        public ?string $imageUrl,
        /** false — the page must not be indexed (robots: noindex). */
        public bool $indexable,
    ) {
    }
}
