<?php

declare(strict_types=1);

namespace Artman\Instagram;

/**
 * "Instagram API with Instagram Login" (Business/Creator professional account, no Facebook Page).
 *
 * Required permissions: instagram_business_basic, instagram_business_content_publish
 * (App Review is needed to work with other people's accounts; for your own account the tester role is enough).
 */
final readonly class InstagramConfig
{
    public const string SCOPES = 'instagram_business_basic,instagram_business_content_publish';

    public function __construct(
        public string $appId,
        #[\SensitiveParameter]
        public string $appSecret,
        public string $graphVersion = 'v24.0',
    ) {
    }

    public function isConfigured(): bool
    {
        return '' !== $this->appId && '' !== $this->appSecret;
    }

    public function graphUrl(string $path): string
    {
        return \sprintf('https://graph.instagram.com/%s/%s', $this->graphVersion, ltrim($path, '/'));
    }
}
