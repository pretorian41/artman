<?php

declare(strict_types=1);

namespace Artman\SocialPublishing\Integration;

final readonly class AccountCredentials
{
    public function __construct(
        public string $externalAccountId,
        #[\SensitiveParameter]
        public string $accessToken,
    ) {
    }

    public function __debugInfo(): array
    {
        return ['externalAccountId' => $this->externalAccountId, 'accessToken' => '***'];
    }
}
