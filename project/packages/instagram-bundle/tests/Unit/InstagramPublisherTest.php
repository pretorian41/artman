<?php

declare(strict_types=1);

namespace Artman\Instagram\Tests\Unit;

use Artman\Instagram\InstagramConfig;
use Artman\Instagram\InstagramPublisher;
use Artman\Instagram\MetaApiErrorParser;
use Artman\SocialPublishing\Exception\SocialApiException;
use Artman\SocialPublishing\Http\ApiClient;
use Artman\SocialPublishing\Integration\AccountCredentials;
use Artman\SocialPublishing\Integration\PublishContext;
use Artman\SocialPublishing\Integration\PublishImage;
use Artman\SocialPublishing\Integration\PublishRequest;
use Artman\SocialPublishing\Test\FakeHttpApi;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class InstagramPublisherTest extends TestCase
{
    private const string GRAPH_API_URL = 'https://graph.instagram.com/v24.0/';
    private const string MEDIA_URL = '/17841/media';
    // Container creation request ends with this (unlike the publish step)
    private const string MEDIA_EDGE = '/media';
    private const string MEDIA_PUBLISH_URL = '/17841/media_publish';
    // Matches the publish step regardless of the account id
    private const string ANY_MEDIA_PUBLISH_URL = '/media_publish';
    // Graph API node (container or media) by id or id prefix
    private const string NODE_URL = '/%s';
    private const string PERMALINK = 'https://www.instagram.com/p/%s/';
    private const string IMAGE_URL = 'https://example.test/media/optimized/%d.jpg';
    private const string WORK_URL = 'https://example.test/uk/work/x';
    private const string LEAKED_TOKEN_URL = 'https://graph.instagram.com/v24.0/17841/media_publish?access_token=SECRET-TOKEN';

    private FakeHttpApi $api;
    private InstagramPublisher $publisher;
    private MockClock $clock;

    /** @var array<string, string> saved checkpoints (as in the database) */
    private array $checkpoints = [];

    protected function setUp(): void
    {
        $http = new MockHttpClient();
        $this->api = new FakeHttpApi($http);
        $this->clock = new MockClock('2026-11-25 12:00:00');
        $this->publisher = new InstagramPublisher(new InstagramConfig('app', 'secret', 'v24.0'), new ApiClient($http, 'Instagram', new MetaApiErrorParser()), $this->clock);
    }

    public function testSingleImagePost(): void
    {
        $this->api
            ->on('POST', self::MEDIA_PUBLISH_URL, ['id' => 'media-1'])
            ->on('POST', self::MEDIA_URL, ['id' => 'container-1'])
            ->on('GET', \sprintf(self::NODE_URL, 'container-1'), ['status_code' => 'FINISHED'])
            ->on('GET', \sprintf(self::NODE_URL, 'media-1'), ['permalink' => \sprintf(self::PERMALINK, 'abc')]);

        $result = $this->publisher->publish($this->request(1), $this->credentials(), $this->context());

        self::assertSame('media-1', $result->externalId);
        self::assertSame(\sprintf(self::PERMALINK, 'abc'), $result->externalUrl);

        $create = FakeHttpApi::formBody($this->api->requestsTo('POST', self::MEDIA_URL)[0]);
        self::assertSame(\sprintf(self::IMAGE_URL, 1), $create['image_url']);
        self::assertSame("Підпис\n\n#art", $create['caption']);
        self::assertStringStartsWith(self::GRAPH_API_URL, $this->api->requests[0]['url']);

        self::assertSame('container-1', FakeHttpApi::formBody($this->api->requestsTo('POST', self::ANY_MEDIA_PUBLISH_URL)[0])['creation_id']);
    }

    public function testCarouselKeepsOrderAndPutsCaptionOnParent(): void
    {
        $this->api
            ->on('POST', self::MEDIA_PUBLISH_URL, ['id' => 'media-1'])
            ->on('POST', self::MEDIA_URL, ['id' => 'child-1'], times: 1)
            ->on('POST', self::MEDIA_URL, ['id' => 'child-2'], times: 1)
            ->on('POST', self::MEDIA_URL, ['id' => 'carousel'], times: 1)
            ->on('GET', \sprintf(self::NODE_URL, 'child-'), ['status_code' => 'FINISHED'])
            ->on('GET', \sprintf(self::NODE_URL, 'carousel'), ['status_code' => 'FINISHED'])
            ->on('GET', \sprintf(self::NODE_URL, 'media-1'), ['permalink' => \sprintf(self::PERMALINK, 'xyz')]);

        $this->publisher->publish($this->request(2), $this->credentials(), $this->context());

        $creates = array_map(FakeHttpApi::formBody(...), array_values(array_filter(
            $this->api->requestsTo('POST', self::MEDIA_URL),
            static fn (array $r): bool => str_ends_with($r['url'], self::MEDIA_EDGE),
        )));
        self::assertCount(3, $creates);
        self::assertSame(\sprintf(self::IMAGE_URL, 1), $creates[0]['image_url']);
        self::assertSame('true', $creates[0]['is_carousel_item']);
        self::assertArrayNotHasKey('caption', $creates[0]);
        self::assertSame(\sprintf(self::IMAGE_URL, 2), $creates[1]['image_url']);
        self::assertSame('CAROUSEL', $creates[2]['media_type']);
        self::assertSame('child-1,child-2', $creates[2]['children']);
        self::assertSame("Підпис\n\n#art", $creates[2]['caption']);
    }

    public function testWaitsForContainerProcessing(): void
    {
        $this->api
            ->on('POST', self::ANY_MEDIA_PUBLISH_URL, ['id' => 'media-1'])
            ->on('POST', self::MEDIA_URL, ['id' => 'container-1'])
            ->on('GET', \sprintf(self::NODE_URL, 'container-1'), ['status_code' => 'IN_PROGRESS'], times: 2)
            ->on('GET', \sprintf(self::NODE_URL, 'container-1'), ['status_code' => 'FINISHED'])
            ->on('GET', \sprintf(self::NODE_URL, 'media-1'), FakeHttpApi::error(500, []));

        $result = $this->publisher->publish($this->request(1), $this->credentials(), $this->context());

        self::assertSame('media-1', $result->externalId);
        self::assertNull($result->externalUrl, 'Permalink failure does not fail an already published post');
        self::assertSame(6, $this->clock->now()->getTimestamp() - new \DateTimeImmutable('2026-11-25 12:00:00', new \DateTimeZone('UTC'))->getTimestamp(), 'Two polls × 3 s');
    }

    public function testContainerErrorIsPermanent(): void
    {
        $this->api
            ->on('POST', self::MEDIA_URL, ['id' => 'container-1'])
            ->on('GET', \sprintf(self::NODE_URL, 'container-1'), ['status_code' => 'ERROR']);

        try {
            $this->publisher->publish($this->request(1), $this->credentials(), $this->context());
            self::fail('Expected exception');
        } catch (SocialApiException $e) {
            self::assertFalse($e->retryable);
        }
        self::assertSame([], $this->api->requestsTo('POST', self::ANY_MEDIA_PUBLISH_URL), 'Nothing is published');
    }

    public function testRateLimitIsTemporary(): void
    {
        $this->api->on('POST', self::MEDIA_URL, FakeHttpApi::error(400, ['error' => ['message' => 'Application request limit reached', 'code' => 4]]));

        try {
            $this->publisher->publish($this->request(1), $this->credentials(), $this->context());
            self::fail('Expected exception');
        } catch (SocialApiException $e) {
            self::assertTrue($e->retryable);
            self::assertStringContainsString('Application request limit reached', $e->getMessage());
        }
    }

    public function testInvalidTokenRequiresReconnect(): void
    {
        $this->api->on('POST', self::MEDIA_URL, FakeHttpApi::error(400, ['error' => ['message' => 'Error validating access token', 'type' => 'OAuthException', 'code' => 190]]));

        try {
            $this->publisher->publish($this->request(1), $this->credentials(), $this->context());
            self::fail('Expected exception');
        } catch (SocialApiException $e) {
            self::assertTrue($e->authError);
            self::assertFalse($e->retryable);
        }
    }

    public function testUnknownOutcomeOfPublishStepIsNotRetried(): void
    {
        $this->api
            ->on('POST', self::ANY_MEDIA_PUBLISH_URL, static fn (): MockResponse => new MockResponse('', ['error' => 'Connection reset by peer for "'.self::LEAKED_TOKEN_URL.'"']))
            ->on('POST', self::MEDIA_URL, ['id' => 'container-1'])
            ->on('GET', \sprintf(self::NODE_URL, 'container-1'), ['status_code' => 'FINISHED']);

        try {
            $this->publisher->publish($this->request(1), $this->credentials(), $this->context());
            self::fail('Expected exception');
        } catch (SocialApiException $e) {
            self::assertFalse($e->retryable, 'A retry could create a duplicate post');
            self::assertSame('api.uncertain', $e->text->id);
            self::assertStringNotContainsString('SECRET-TOKEN', $e->getMessage());
        }
    }

    public function testContainerIsSavedAndReusedAfterTemporaryFailure(): void
    {
        $this->api
            ->on('POST', self::MEDIA_URL, ['id' => 'container-1'], times: 1)
            ->on('GET', \sprintf(self::NODE_URL, 'container-1'), ['status_code' => 'IN_PROGRESS'], times: 10)
            ->on('GET', \sprintf(self::NODE_URL, 'container-1'), ['status_code' => 'FINISHED'])
            ->on('POST', self::ANY_MEDIA_PUBLISH_URL, ['id' => 'media-1'])
            ->on('GET', \sprintf(self::NODE_URL, 'media-1'), ['permalink' => \sprintf(self::PERMALINK, 'abc')]);

        try {
            $this->publisher->publish($this->request(1), $this->credentials(), $this->context());
            self::fail('Expected exception');
        } catch (SocialApiException $e) {
            self::assertTrue($e->retryable, 'Still processing: retry later');
        }
        self::assertSame(['container' => 'container-1'], $this->checkpoints);

        $result = $this->publisher->publish($this->request(1), $this->credentials(), $this->context());

        self::assertSame('media-1', $result->externalId);
        $creates = array_filter($this->api->requestsTo('POST', self::MEDIA_URL), static fn (array $r): bool => str_ends_with($r['url'], self::MEDIA_EDGE));
        self::assertCount(1, $creates, 'The container is not created again');
    }

    public function testAlreadyPublishedContainerIsNeverPublishedAgain(): void
    {
        $this->checkpoints = ['container' => 'container-1'];
        $this->api->on('GET', \sprintf(self::NODE_URL, 'container-1'), ['status_code' => 'PUBLISHED']);

        try {
            $this->publisher->publish($this->request(1), $this->credentials(), $this->context());
            self::fail('Expected exception');
        } catch (SocialApiException $e) {
            self::assertFalse($e->retryable);
            self::assertSame('api.already_published', $e->text->id);
        }
        self::assertSame([], $this->api->requestsTo('POST', self::ANY_MEDIA_PUBLISH_URL));
        self::assertSame([], $this->api->requestsTo('POST', self::MEDIA_URL));
    }

    public function testExpiredContainerIsRecreated(): void
    {
        $this->checkpoints = ['container' => 'old'];
        $this->api
            ->on('GET', \sprintf(self::NODE_URL, 'old'), ['status_code' => 'EXPIRED'])
            ->on('POST', self::MEDIA_URL, ['id' => 'container-2'])
            ->on('GET', \sprintf(self::NODE_URL, 'container-2'), ['status_code' => 'FINISHED'])
            ->on('POST', self::ANY_MEDIA_PUBLISH_URL, ['id' => 'media-1'])
            ->on('GET', \sprintf(self::NODE_URL, 'media-1'), ['permalink' => \sprintf(self::PERMALINK, 'abc')]);

        $this->publisher->publish($this->request(1), $this->credentials(), $this->context());

        self::assertSame('container-2', FakeHttpApi::formBody($this->api->requestsTo('POST', self::ANY_MEDIA_PUBLISH_URL)[0])['creation_id']);
    }

    private function request(int $images): PublishRequest
    {
        $list = [];
        for ($i = 1; $i <= $images; ++$i) {
            $list[] = new PublishImage(\sprintf(self::IMAGE_URL, $i), 'alt');
        }
        \assert([] !== $list);

        return new PublishRequest('pub-1', '', $list, ['caption' => "Підпис\n\n#art"], self::WORK_URL);
    }

    private function context(): PublishContext
    {
        return new PublishContext($this->checkpoints, function (string $key, ?string $value): void {
            if (null === $value) {
                unset($this->checkpoints[$key]);
            } else {
                $this->checkpoints[$key] = $value;
            }
        });
    }

    private function credentials(): AccountCredentials
    {
        return new AccountCredentials('17841', 'SECRET-TOKEN');
    }
}
