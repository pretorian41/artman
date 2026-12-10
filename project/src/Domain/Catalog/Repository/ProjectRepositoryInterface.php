<?php

declare(strict_types=1);

namespace App\Domain\Catalog\Repository;

use App\Domain\Catalog\Entity\Category;
use App\Domain\Catalog\Entity\Project;
use App\Domain\Catalog\Entity\Tag;
use Symfony\Component\Uid\Uuid;

interface ProjectRepositoryInterface
{
    public function findById(Uuid $id): ?Project;

    public function slugExists(string $slug, ?Uuid $exceptId = null): bool;

    /**
     * @return array<string, int> number of projects per ProjectStatus value
     */
    public function countByStatus(): array;

    // ---- Public part (only Project::isListedPublicly()) ---------------------

    /**
     * Projects for the portfolio, most recently published first.
     *
     * @return array{items: list<Project>, total: int}
     */
    public function findListedPublicly(?Category $category, ?Tag $tag, int $offset, int $limit): array;

    /**
     * Featured projects; if there are fewer than $limit, topped up with the latest ones.
     *
     * @return list<Project>
     */
    public function findFeaturedPublicly(int $limit): array;

    /**
     * @return list<Project> all public projects (for the sitemap)
     */
    public function findAllListedPublicly(): array;

    /**
     * A published project reachable by direct link: PUBLIC or SOCIAL_ONLY
     * (social network posts link to SOCIAL_ONLY, but it is absent from lists).
     */
    public function findViewableBySlug(string $slug): ?Project;

    /**
     * Drafts per year of the work date; key 0 — drafts without a date.
     *
     * @return array<int, int> year => count, newest year first, 0 last
     */
    public function countDraftsByWorkYear(): array;

    /**
     * Drafts of one work year (0 — without a date), newest work date first, with their photos.
     *
     * @return list<Project>
     */
    public function findDraftsByWorkYear(int $year, int $offset, int $limit): array;

    public function save(Project $project): void;

    public function remove(Project $project): void;
}
