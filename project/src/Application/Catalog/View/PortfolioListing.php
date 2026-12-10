<?php

declare(strict_types=1);

namespace App\Application\Catalog\View;

/**
 * Portfolio page, optionally filtered by category or tag.
 */
final readonly class PortfolioListing
{
    /**
     * @param Paginated<ProjectCard> $projects
     */
    public function __construct(
        public Paginated $projects,
        public ?CategoryView $category = null,
        public ?TagView $tag = null,
    ) {
    }
}
