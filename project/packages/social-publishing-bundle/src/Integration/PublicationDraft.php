<?php

declare(strict_types=1);

namespace Artman\SocialPublishing\Integration;

/**
 * Desired content of a single publication, computed by the integration from channel settings and entity content.
 */
final readonly class PublicationDraft
{
    /**
     * @param non-empty-list<string> $imageIds in publication order
     * @param array<string, mixed>   $payload  platform API data (caption, title, board…), scalars and arrays only
     */
    public function __construct(
        public string $variant,
        public array $imageIds,
        public array $payload,
    ) {
        if (\strlen($variant) > 64) {
            throw new \InvalidArgumentException('Variant is limited to 64 bytes.');
        }
    }
}
