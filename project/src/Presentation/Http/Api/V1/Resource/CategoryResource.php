<?php

declare(strict_types=1);

namespace App\Presentation\Http\Api\V1\Resource;

final readonly class CategoryResource
{
    public function __construct(
        public string $slug,
        public string $name,
        public ?string $description,
        public int $projectCount,
    ) {
    }
}
