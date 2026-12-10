<?php

declare(strict_types=1);

namespace App\Presentation\Http\Api\V1\Resource;

final readonly class ProjectResource
{
    /**
     * @param list<TermResource>  $tags
     * @param list<ImageResource> $images
     */
    public function __construct(
        public string $id,
        public string $slug,
        public string $title,
        public string $url,
        public ?string $description,
        public ?TermResource $category,
        public array $tags,
        public array $images,
        public \DateTimeImmutable $publishedAt,
        public \DateTimeImmutable $updatedAt,
        public SeoResource $seo,
        public ArtworkDetailsResource $details,
    ) {
    }
}
