<?php

declare(strict_types=1);

namespace App\Presentation\Http\Api\V1\Resource;

/**
 * Catalogue facts about a work. Every field may be null; sizes are in centimetres.
 */
final readonly class ArtworkDetailsResource
{
    public function __construct(
        public ?string $medium,
        public ?float $heightCm,
        public ?float $widthCm,
        public ?float $depthCm,
        /** ISO 8601 with the known precision: "2024", "2024-03" or "2024-03-15". */
        public ?string $createdOn,
    ) {
    }
}
