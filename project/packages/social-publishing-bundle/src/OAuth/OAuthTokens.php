<?php

declare(strict_types=1);

namespace Artman\SocialPublishing\OAuth;

final readonly class OAuthTokens
{
    public function __construct(
        #[\SensitiveParameter]
        public string $accessToken,
        public ?\DateTimeImmutable $accessTokenExpiresAt,
        #[\SensitiveParameter]
        public ?string $refreshToken = null,
        public ?\DateTimeImmutable $refreshTokenExpiresAt = null,
        public ?string $scopes = null,
    ) {
    }

    public function __debugInfo(): array
    {
        return ['accessToken' => '***', 'refreshToken' => null === $this->refreshToken ? null : '***', 'accessTokenExpiresAt' => $this->accessTokenExpiresAt];
    }
}
