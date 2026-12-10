<?php

declare(strict_types=1);

namespace App\Application\Catalog\View;

/**
 * Project detail page.
 */
final readonly class ProjectPage
{
    /**
     * @param list<TagView>   $tags
     * @param list<ImageView> $images processed images in gallery order
     */
    public function __construct(
        public string $id,
        public string $slug,
        public string $title,
        public ?string $description,
        public ?CategoryView $category,
        public array $tags,
        public array $images,
        public \DateTimeImmutable $publishedAt,
        public \DateTimeImmutable $updatedAt,
        public string $seoTitle,
        public ?string $seoDescription,
        /** false for SOCIAL_ONLY: the page is reachable by link but not indexed. */
        public bool $isIndexable,
        public ArtworkDetails $details,
    ) {
    }

    public function cover(): ?ImageView
    {
        return $this->images[0] ?? null;
    }
}
