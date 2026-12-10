<?php

declare(strict_types=1);

namespace Artman\SocialPublishing\Message;

/**
 * Execute a PENDING publication: create a post or update the existing one.
 *
 * Goes to its platform's queue (the social_publishing.transport_pattern option), so each integration's
 * worker runs separately. Redelivery is safe — see claimForProcessing().
 */
final readonly class PublishPublication
{
    public function __construct(
        public string $publicationId,
        public string $platform,
    ) {
    }
}
