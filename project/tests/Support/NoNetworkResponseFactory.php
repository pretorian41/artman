<?php

declare(strict_types=1);

namespace App\Tests\Support;

use Symfony\Contracts\HttpClient\ResponseInterface;

/**
 * Default response for the social media MockHttpClient in tests: any request
 * for which the test set no response (FakeSocialApi) is an error, not an "empty 200".
 */
final class NoNetworkResponseFactory
{
    /**
     * @param array<mixed> $options
     */
    public function __invoke(string $method, string $url, array $options = []): ResponseInterface
    {
        throw new \LogicException(\sprintf('Real HTTP requests to social APIs are not allowed in tests: %s %s', $method, strtok($url, '?')));
    }
}
