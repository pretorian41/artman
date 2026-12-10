<?php

declare(strict_types=1);

namespace App\Presentation\Http\Api\V1\Resource;

final readonly class ProjectSummaryResource
{
    public function __construct(
        public string $id,
        public string $slug,
        public string $title,
        /** URL of the project page on the site. */
        public string $url,
        public ?TermResource $category,
        public ?ImageResource $cover,
        public bool $featured,
        public \DateTimeImmutable $publishedAt,
    ) {
    }
}
