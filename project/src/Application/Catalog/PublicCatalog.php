<?php

declare(strict_types=1);

namespace App\Application\Catalog;

use App\Application\Catalog\View\CategoryView;
use App\Application\Catalog\View\Paginated;
use App\Application\Catalog\View\PortfolioListing;
use App\Application\Catalog\View\ProjectCard;
use App\Application\Catalog\View\ProjectPage;
use App\Application\Catalog\View\TagView;
use App\Application\Locale\SupportedLocale;
use App\Domain\Catalog\Entity\Project;
use App\Domain\Catalog\Repository\CategoryRepositoryInterface;
use App\Domain\Catalog\Repository\ProjectRepositoryInterface;
use App\Domain\Catalog\Repository\TagRepositoryInterface;

/**
 * Read use cases of the public part. Shared by the Twig site and /api/v1.
 * Texts are returned in the $locale language, falling back to Ukrainian.
 */
final readonly class PublicCatalog
{
    public const int PAGE_SIZE = 12;
    public const int MAX_PAGE_SIZE = 48;

    public function __construct(
        private ProjectRepositoryInterface $projects,
        private CategoryRepositoryInterface $categories,
        private TagRepositoryInterface $tags,
        private CatalogViewFactory $views,
    ) {
    }

    /**
     * @return list<ProjectCard>
     */
    public function featured(SupportedLocale $locale, int $limit = 6): array
    {
        return $this->cards($this->projects->findFeaturedPublicly($limit), $locale);
    }

    /**
     * @return PortfolioListing|null null if the category/tag is not found (or the tag has no public projects)
     */
    public function portfolio(
        SupportedLocale $locale,
        int $page = 1,
        ?string $categorySlug = null,
        ?string $tagSlug = null,
        int $perPage = self::PAGE_SIZE,
    ): ?PortfolioListing {
        $page = max(1, $page);
        $perPage = max(1, min($perPage, self::MAX_PAGE_SIZE));

        $category = null;
        if (null !== $categorySlug) {
            $category = $this->categories->findActiveBySlug($categorySlug);
            if (null === $category) {
                return null;
            }
        }

        $tag = null;
        if (null !== $tagSlug) {
            $tag = $this->tags->findBySlug($tagSlug);
            if (null === $tag) {
                return null;
            }
        }

        $result = $this->projects->findListedPublicly($category, $tag, ($page - 1) * $perPage, $perPage);

        // A tag without any public project is an "empty" page that should not be indexed.
        if (null !== $tag && 0 === $result['total']) {
            return null;
        }

        return new PortfolioListing(
            projects: new Paginated($this->cards($result['items'], $locale), $page, $perPage, $result['total']),
            category: null === $category ? null : $this->views->category($category, $locale),
            tag: null === $tag ? null : $this->views->tag($tag, $locale),
        );
    }

    public function project(string $slug, SupportedLocale $locale): ?ProjectPage
    {
        $project = $this->projects->findViewableBySlug($slug);

        return null === $project ? null : $this->views->page($project, $locale);
    }

    /**
     * @return list<CategoryView> active categories that contain public projects
     */
    public function categories(SupportedLocale $locale): array
    {
        return array_map(
            fn (array $row): CategoryView => $this->views->category($row['category'], $locale, $row['projects']),
            $this->categories->findActiveWithPublicProjectCounts(),
        );
    }

    /**
     * @return list<TagView> tags of public projects with counts, in this language's alphabetical order
     */
    public function tags(SupportedLocale $locale): array
    {
        $tags = array_map(
            fn (array $row): TagView => $this->views->tag($row['tag'], $locale, $row['projects']),
            $this->tags->findUsedPubliclyWithCounts(),
        );

        $collator = new \Collator($locale->value);
        usort($tags, static fn (TagView $a, TagView $b): int => (int) $collator->compare($a->name, $b->name));

        return $tags;
    }

    /**
     * @return list<ProjectCard> all public projects (sitemap)
     */
    public function allListed(SupportedLocale $locale): array
    {
        return $this->cards($this->projects->findAllListedPublicly(), $locale);
    }

    /**
     * All public projects with their full galleries (image sitemap) — one query, images are fetch-joined.
     *
     * @return list<ProjectPage>
     */
    public function allListedPages(SupportedLocale $locale): array
    {
        return array_map(fn (Project $project): ProjectPage => $this->views->page($project, $locale), $this->projects->findAllListedPublicly());
    }

    /**
     * @param list<Project> $projects
     *
     * @return list<ProjectCard>
     */
    private function cards(array $projects, SupportedLocale $locale): array
    {
        return array_map(fn (Project $project): ProjectCard => $this->views->card($project, $locale), $projects);
    }
}
