<?php

declare(strict_types=1);

namespace Artman\SocialPublishing\Integration;

final readonly class PublishResult
{
    public function __construct(
        public string $externalId,
        public ?string $externalUrl,
    ) {
    }
}
