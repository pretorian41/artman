<?php

declare(strict_types=1);

namespace Artman\Pinterest\Tests\Unit;

use Artman\Pinterest\PinterestApi;
use Artman\Pinterest\PinterestConfig;
use Artman\SocialPublishing\Exception\SocialApiException;
use Artman\SocialPublishing\Http\ApiClient;
use Artman\SocialPublishing\Integration\AccountCredentials;
use Artman\SocialPublishing\Integration\PublishImage;
use Artman\SocialPublishing\Integration\PublishRequest;
use Artman\SocialPublishing\Test\FakeHttpApi;
use Artman\TranslatableText\TranslatableText;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;

final class PinterestApiTest extends TestCase
{
    private const string API_BASE_URL = 'https://api-sandbox.pinterest.com/v5';
    private const string API_PINS_URL = 'https://api-sandbox.pinterest.com/v5/pins';
    private const string PINS_URL = '/v5/pins';
    private const string PIN_URL = '/v5/pins/%s';
    private const string BOARDS_URL = '/v5/boards';
    private const string BOARDS_NEXT_PAGE_QUERY = 'bookmark=next';
    private const string PIN_PAGE_URL = 'https://www.pinterest.com/pin/%s/';
    private const string IMAGE_URL = 'https://example.test/media/optimized/1.jpg';
    private const string WORK_URL = 'https://example.test/uk/work/sunflowers';

    private FakeHttpApi $http;
    private PinterestApi $api;

    protected function setUp(): void
    {
        $client = new MockHttpClient();
        $this->http = new FakeHttpApi($client);
        $this->api = new PinterestApi(new PinterestConfig('app', 'secret', self::API_BASE_URL), new ApiClient($client, 'Pinterest'));
    }

    public function testCreatesPinLinkingToWorkPage(): void
    {
        $this->http->on('POST', self::PINS_URL, ['id' => '987654']);

        $result = $this->api->createPin($this->request(), $this->credentials());

        self::assertSame('987654', $result->externalId);
        self::assertSame(\sprintf(self::PIN_PAGE_URL, '987654'), $result->externalUrl);

        $request = $this->http->requests[0];
        self::assertStringStartsWith(self::API_PINS_URL, $request['url']);
        self::assertSame([
            'board_id' => '555',
            'title' => 'Соняшники',
            'description' => 'Опис',
            'link' => self::WORK_URL,
            'alt_text' => 'Соняшники, олія',
            'media_source' => ['source_type' => 'image_url', 'url' => self::IMAGE_URL],
        ], FakeHttpApi::jsonBody($request));
        self::assertContains('Authorization: Bearer PIN-TOKEN', $request['options']['headers'] ?? []);
    }

    public function testUpdatesTextOfExistingPin(): void
    {
        $this->http->on('PATCH', \sprintf(self::PIN_URL, '987654'), ['id' => '987654']);

        $result = $this->api->updatePin('987654', $this->request(), $this->credentials());

        self::assertSame('987654', $result->externalId);
        $body = FakeHttpApi::jsonBody($this->http->requests[0]);
        self::assertSame('Соняшники', $body['title']);
        self::assertSame('555', $body['board_id']);
        self::assertArrayNotHasKey('media_source', $body, 'The image of a Pin cannot be changed');
    }

    public function testApiErrorMessageIsKept(): void
    {
        $this->http->on('POST', self::PINS_URL, FakeHttpApi::error(400, ['code' => 1, 'message' => 'Invalid board_id']));

        $e = $this->failure();
        self::assertFalse($e->retryable);
        self::assertEquals(new TranslatableText('api.response', ['platform' => 'Pinterest', 'message' => 'Invalid board_id'], 'social'), $e->text);
    }

    public function testRateLimitIsTemporary(): void
    {
        $this->http->on('POST', self::PINS_URL, FakeHttpApi::error(429, ['code' => 8, 'message' => 'Rate limit exceeded']));

        self::assertTrue($this->failure()->retryable, 'Request was rejected, so retry cannot duplicate the Pin');
    }

    public function testServerErrorOnCreateIsUncertain(): void
    {
        $this->http->on('POST', self::PINS_URL, FakeHttpApi::error(503, ['message' => 'Unavailable']));

        $e = $this->failure();
        self::assertFalse($e->retryable, 'The Pin may have been created');
        self::assertSame('api.uncertain', $e->text->id);
    }

    public function testListsBoardsAcrossPages(): void
    {
        $this->http
            ->on('GET', self::BOARDS_NEXT_PAGE_QUERY, ['items' => [['id' => '2', 'name' => 'Акварель']], 'bookmark' => null])
            ->on('GET', self::BOARDS_URL, ['items' => [['id' => '1', 'name' => 'Живопис']], 'bookmark' => 'next']);

        $boards = $this->api->listBoards('PIN-TOKEN');

        self::assertSame(['Акварель', 'Живопис'], array_map(static fn ($b): string => $b->name, $boards));
        self::assertCount(2, $this->http->requests);
    }

    private function failure(): SocialApiException
    {
        try {
            $this->api->createPin($this->request(), $this->credentials());
        } catch (SocialApiException $e) {
            return $e;
        }

        self::fail('Expected exception');
    }

    private function request(): PublishRequest
    {
        return new PublishRequest(
            'pub-1',
            'img-1',
            [new PublishImage(self::IMAGE_URL, 'Соняшники, олія')],
            ['board_id' => '555', 'board_name' => 'Живопис', 'title' => 'Соняшники', 'description' => 'Опис'],
            self::WORK_URL,
        );
    }

    private function credentials(): AccountCredentials
    {
        return new AccountCredentials('artist', 'PIN-TOKEN');
    }
}
