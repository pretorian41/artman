<?php

declare(strict_types=1);

namespace App\Domain\Catalog\Repository;

use App\Domain\Catalog\Entity\Tag;
use Symfony\Component\Uid\Uuid;

interface TagRepositoryInterface
{
    /**
     * @param list<string> $slugs
     *
     * @return list<Tag>
     */
    public function findBySlugs(array $slugs): array;

    public function findBySlug(string $slug): ?Tag;

    /**
     * Tags used by at least one public project, with the number of such projects (by name).
     *
     * @return list<array{tag: Tag, projects: int}>
     */
    public function findUsedPubliclyWithCounts(): array;

    public function slugExists(string $slug, ?Uuid $exceptId = null): bool;

    public function save(Tag $tag): void;
}
