<?php

declare(strict_types=1);

namespace App\Application\Catalog\View;

final readonly class TagView
{
    public function __construct(
        public string $slug,
        public string $name,
        public ?int $projectCount = null,
        public ?string $description = null,
        /** SEO overrides for the current language; null — generated from the name and description. */
        public ?string $seoTitle = null,
        public ?string $seoDescription = null,
    ) {
    }

    /** A tag page without its own text is a thin duplicate of the portfolio grid: noindex, not in the sitemap. */
    public function isIndexable(): bool
    {
        return null !== $this->description;
    }
}
