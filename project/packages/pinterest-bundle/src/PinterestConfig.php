<?php

declare(strict_types=1);

namespace Artman\Pinterest;

/**
 * Pinterest API v5. An app with Trial access can create Pins only in the sandbox:
 * pinterest.api_base: https://api-sandbox.pinterest.com/v5. After Standard access — https://api.pinterest.com/v5.
 */
final readonly class PinterestConfig
{
    public const string SCOPES = 'boards:read,pins:read,pins:write,user_accounts:read';
    public const string OAUTH_BASE = 'https://api.pinterest.com/v5';

    public function __construct(
        public string $appId,
        #[\SensitiveParameter]
        public string $appSecret,
        public string $apiBase = 'https://api.pinterest.com/v5',
    ) {
    }

    public function isConfigured(): bool
    {
        return '' !== $this->appId && '' !== $this->appSecret;
    }

    public function apiUrl(string $path): string
    {
        return rtrim($this->apiBase, '/').'/'.ltrim($path, '/');
    }
}
