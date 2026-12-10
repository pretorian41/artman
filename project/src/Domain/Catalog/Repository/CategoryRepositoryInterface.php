<?php

declare(strict_types=1);

namespace App\Domain\Catalog\Repository;

use App\Domain\Catalog\Entity\Category;
use Symfony\Component\Uid\Uuid;

interface CategoryRepositoryInterface
{
    public function slugExists(string $slug, ?Uuid $exceptId = null): bool;

    public function findActiveBySlug(string $slug): ?Category;

    /**
     * Active categories in position order with counts of public projects (only those that have projects).
     *
     * @return list<array{category: Category, projects: int}>
     */
    public function findActiveWithPublicProjectCounts(): array;

    public function save(Category $category): void;
}
