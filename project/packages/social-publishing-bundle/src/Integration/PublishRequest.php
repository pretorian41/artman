<?php

declare(strict_types=1);

namespace Artman\SocialPublishing\Integration;

/**
 * Everything an integration needs for a single API call. Contains no entities.
 */
final readonly class PublishRequest
{
    /**
     * @param non-empty-list<PublishImage> $images
     * @param array<string, mixed>         $payload from PublicationDraft
     */
    public function __construct(
        public string $publicationId,
        public string $variant,
        public array $images,
        public array $payload,
        /** The entity's page on the site. */
        public string $link,
    ) {
    }

    public function string(string $key): string
    {
        $value = $this->payload[$key] ?? '';

        return \is_scalar($value) ? (string) $value : '';
    }
}
