<?php

declare(strict_types=1);

namespace App\Presentation\Http\Api\V1\Resource;

/**
 * A short reference to a category or tag inside a project.
 */
final readonly class TermResource
{
    public function __construct(
        public string $slug,
        public string $name,
    ) {
    }
}
