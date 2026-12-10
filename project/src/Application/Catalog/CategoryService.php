<?php

declare(strict_types=1);

namespace App\Application\Catalog;

use App\Domain\Catalog\Entity\Category;
use App\Domain\Catalog\Repository\CategoryRepositoryInterface;

final readonly class CategoryService
{
    public function __construct(
        private CategoryRepositoryInterface $categories,
        private SlugGenerator $slugGenerator,
    ) {
    }

    public function save(Category $category): void
    {
        if ('' === $category->getSlug()) {
            $category->setSlug($this->slugGenerator->unique(
                $category->getName(),
                fn (string $slug): bool => $this->categories->slugExists($slug, $category->getId()),
                'category',
            ));
        }

        $this->categories->save($category);
    }
}
