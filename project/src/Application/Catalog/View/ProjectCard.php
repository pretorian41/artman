<?php

declare(strict_types=1);

namespace App\Application\Catalog\View;

/**
 * A project in lists (portfolio, home page, categories, tags).
 */
final readonly class ProjectCard
{
    public function __construct(
        public string $id,
        public string $slug,
        public string $title,
        public ?CategoryView $category,
        public ?ImageView $cover,
        public \DateTimeImmutable $publishedAt,
        public \DateTimeImmutable $updatedAt,
        public bool $isFeatured,
    ) {
    }
}
