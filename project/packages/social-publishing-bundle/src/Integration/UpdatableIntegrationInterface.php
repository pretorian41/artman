<?php

declare(strict_types=1);

namespace Artman\SocialPublishing\Integration;

use Artman\SocialPublishing\Exception\SocialApiException;

/**
 * The platform can edit an already published post. Then a change to the entity's content
 * updates the post automatically; otherwise the publication is only marked as outdated.
 */
interface UpdatableIntegrationInterface extends SocialIntegrationInterface
{
    /**
     * Idempotent: a repeated call with the same request gives the same result.
     *
     * @throws SocialApiException
     */
    public function update(string $externalId, PublishRequest $request, AccountCredentials $credentials): PublishResult;
}
