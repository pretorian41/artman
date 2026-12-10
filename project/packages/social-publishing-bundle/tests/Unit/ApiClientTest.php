<?php

declare(strict_types=1);

namespace Artman\SocialPublishing\Tests\Unit;

use Artman\SocialPublishing\Exception\SocialApiException;
use Artman\SocialPublishing\Http\ApiClient;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class ApiClientTest extends TestCase
{
    private const string GRAPH_ME_URL = 'https://graph.instagram.com/v24.0/me?fields=id&access_token=IGQ123';
    private const string REDACTED_GRAPH_ME_URL = 'https://graph.instagram.com/v24.0/me?…';
    private const string API_URL = 'https://api.test/x?access_token=SECRET';

    public function testRedactsSecretsAndTokenQueryParameters(): void
    {
        $message = ApiClient::redact(
            'Failed for "'.self::GRAPH_ME_URL.'" (token IGQ123, client_secret=abc&x=1)',
            ['IGQ123'],
            self::GRAPH_ME_URL,
        );

        self::assertStringNotContainsString('IGQ123', $message);
        self::assertStringNotContainsString('abc', $message);
        self::assertStringContainsString(self::REDACTED_GRAPH_ME_URL, $message);
    }

    public function testClassifiesErrors(): void
    {
        self::assertTrue($this->failure(new MockResponse('{"message":"slow down"}', ['http_code' => 429]))->retryable);
        self::assertTrue($this->failure(new MockResponse('{"message":"bad token"}', ['http_code' => 401]))->authError);

        $permanent = $this->failure(new MockResponse('{"message":"Board not found"}', ['http_code' => 404]));
        self::assertFalse($permanent->retryable);
        self::assertSame('api.response', $permanent->text->id);
        self::assertSame('Board not found', $permanent->text->parameters['message']);
    }

    public function testServerErrorIsTemporaryOnlyForIdempotentRequests(): void
    {
        self::assertTrue($this->failure(new MockResponse('oops', ['http_code' => 502]))->retryable);

        $create = $this->failure(new MockResponse('oops', ['http_code' => 502]), idempotent: false);
        self::assertFalse($create->retryable, 'The post may exist: no automatic retry');
        self::assertSame('api.uncertain', $create->text->id);
    }

    public function testNetworkErrorDoesNotLeakToken(): void
    {
        $error = $this->failure(new MockResponse('', ['error' => 'timeout for '.self::API_URL]), secrets: ['SECRET']);

        self::assertTrue($error->retryable);
        self::assertStringNotContainsString('SECRET', (string) $error->text);
    }

    /**
     * @param list<string> $secrets
     */
    private function failure(MockResponse $response, bool $idempotent = true, array $secrets = []): SocialApiException
    {
        $client = new ApiClient(new MockHttpClient($response), 'Test');
        try {
            $client->request('POST', self::API_URL, [], $secrets, $idempotent);
        } catch (SocialApiException $e) {
            return $e;
        }

        self::fail('Expected SocialApiException');
    }
}
