<?php

declare(strict_types=1);

namespace App\Application\Catalog\View;

final readonly class CategoryView
{
    public function __construct(
        public string $slug,
        public string $name,
        public ?string $description = null,
        public ?int $projectCount = null,
        /** SEO overrides for the current language; null — generated from the name and description. */
        public ?string $seoTitle = null,
        public ?string $seoDescription = null,
    ) {
    }
}
