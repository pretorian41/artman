<?php

declare(strict_types=1);

namespace Artman\SocialPublishing\OAuth;

/**
 * Result of a successful OAuth: who connected and with which tokens.
 */
final readonly class ConnectedAccount
{
    public function __construct(
        public string $externalAccountId,
        public string $username,
        public OAuthTokens $tokens,
    ) {
    }
}
