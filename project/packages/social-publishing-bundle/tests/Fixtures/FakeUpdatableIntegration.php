<?php

declare(strict_types=1);

namespace Artman\SocialPublishing\Tests\Fixtures;

use Artman\SocialPublishing\Integration\AccountCredentials;
use Artman\SocialPublishing\Integration\PublishRequest;
use Artman\SocialPublishing\Integration\PublishResult;
use Artman\SocialPublishing\Integration\UpdatableIntegrationInterface;

final class FakeUpdatableIntegration extends FakeIntegration implements UpdatableIntegrationInterface
{
    public function update(string $externalId, PublishRequest $request, AccountCredentials $credentials): PublishResult
    {
        $this->calls[] = ['operation' => 'update', 'request' => $request, 'externalId' => $externalId];

        return new PublishResult($externalId, null);
    }
}
