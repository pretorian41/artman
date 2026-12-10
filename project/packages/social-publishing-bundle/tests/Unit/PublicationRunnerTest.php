<?php

declare(strict_types=1);

namespace Artman\SocialPublishing\Tests\Unit;

use Artman\SocialPublishing\Entity\Publication;
use Artman\SocialPublishing\Enum\PublicationStatus;
use Artman\SocialPublishing\Exception\SocialApiException;
use Artman\SocialPublishing\Integration\PublicationDraft;
use Artman\SocialPublishing\Integration\PublishContext;
use Artman\SocialPublishing\Integration\PublishRequest;
use Artman\SocialPublishing\Integration\PublishResult;
use Artman\SocialPublishing\Service\PublicationQueue;
use Artman\SocialPublishing\Subject\SubjectImage;
use Artman\SocialPublishing\Test\Subject\TestSubject;
use Artman\SocialPublishing\Tests\Fixtures\CoreTestCase;
use Artman\TranslatableText\TranslatableText;
use Symfony\Component\Messenger\Stamp\DelayStamp;

final class PublicationRunnerTest extends CoreTestCase
{
    // Image URLs served by TestSubjectProvider
    private const string CDN_IMAGE_URL = 'https://cdn.test/%s.jpg';

    private Publication $publication;

    protected function setUp(): void
    {
        parent::setUp();
        $this->connect();
        $this->publication = new Publication(new TestSubject(), 'fake', new PublicationDraft('img-1', ['img-1', 'img-2'], ['caption' => 'Hello']));
        $this->publications->save($this->publication);
    }

    public function testPublishesWithImagesInOrderAndStoresResult(): void
    {
        $this->runOnce();

        self::assertSame(PublicationStatus::Published, $this->publication->getStatus());
        self::assertSame('ext-img-1', $this->publication->getExternalId());
        $request = $this->fake->calls[0]['request'];
        self::assertSame([\sprintf(self::CDN_IMAGE_URL, 'one'), \sprintf(self::CDN_IMAGE_URL, 'two')], array_map(static fn ($i): string => $i->url, $request->images));
        self::assertSame('Alt one', $request->images[0]->altText);
        self::assertSame('Sunset', $request->images[1]->altText, 'Missing alt text falls back to the title');
        self::assertSame('Hello', $request->payload['caption']);
    }

    public function testRedeliveredMessageDoesNotPublishTwice(): void
    {
        $this->runOnce();
        $this->runOnce();

        self::assertCount(1, $this->fake->calls);
    }

    public function testTemporaryErrorIsRetriedWithBackoffThenFails(): void
    {
        $this->fake->onPublish = static fn (): PublishResult => throw SocialApiException::temporary('Fake', new TranslatableText('rate_limit'));

        for ($attempt = 1; $attempt <= Publication::MAX_AUTO_RETRIES; ++$attempt) {
            $this->runOnce();
            self::assertSame(PublicationStatus::Pending, $this->publication->getStatus());
            $delay = $this->bus->envelopes[$attempt - 1]->last(DelayStamp::class)?->getDelay();
            self::assertSame(PublicationQueue::retryDelayMs($attempt), $delay);
        }

        $this->runOnce();
        self::assertSame(PublicationStatus::Failed, $this->publication->getStatus());
        self::assertSame('rate_limit', $this->publication->getError()?->id);
        self::assertCount(Publication::MAX_AUTO_RETRIES, $this->bus->envelopes);
    }

    public function testUncertainOutcomeIsNotRetried(): void
    {
        $this->fake->onPublish = static fn (): PublishResult => throw SocialApiException::uncertain('Fake', new TranslatableText('timeout'));

        $this->runOnce();

        self::assertSame(PublicationStatus::Failed, $this->publication->getStatus());
        self::assertSame('api.uncertain', $this->publication->getError()?->id);
        self::assertSame([], $this->bus->envelopes);
    }

    public function testCheckpointsSurviveFailedAttemptAndAreReused(): void
    {
        $seen = [];
        $this->fake->onPublish = static function (PublishRequest $request, PublishContext $context) use (&$seen): PublishResult {
            $seen[] = $context->get('container');
            if (null === $context->get('container')) {
                $context->set('container', 'c-42');

                throw SocialApiException::temporary('Fake', new TranslatableText('still_processing'));
            }

            return new PublishResult('media-1', null);
        };

        $this->runOnce();
        self::assertSame(['container' => 'c-42'], $this->publication->getCheckpoints(), 'Saved immediately, before the attempt failed');

        $this->runOnce();
        self::assertSame([null, 'c-42'], $seen);
        self::assertSame(PublicationStatus::Published, $this->publication->getStatus());
        self::assertSame([], $this->publication->getCheckpoints());
    }

    public function testNotPublishableSubjectFailsWithoutCallingApi(): void
    {
        $this->subjects->publishable = false;

        $this->runOnce();

        self::assertSame(PublicationStatus::Failed, $this->publication->getStatus());
        self::assertSame('publication.subject_not_publishable', $this->publication->getError()?->id);
        self::assertSame([], $this->fake->calls);
    }

    public function testImageStillProcessingIsTemporary(): void
    {
        $this->subjects->images = [$this->subjects->images[0], new SubjectImage('img-2', 'two.jpg', 1080, 1080, null)];

        $this->runOnce();

        self::assertSame(PublicationStatus::Pending, $this->publication->getStatus());
        self::assertSame('publication.image_processing', $this->publication->getError()?->id);
    }

    public function testDisconnectedAccountFailsImmediately(): void
    {
        $this->accounts->items = [];

        $this->runOnce();

        self::assertSame(PublicationStatus::Failed, $this->publication->getStatus());
        self::assertSame('publication.account_not_connected', $this->publication->getError()?->id);
    }

    public function testUninstalledIntegrationFailsWithExplanation(): void
    {
        $orphan = new Publication(new TestSubject(), 'removed', new PublicationDraft('', ['img-1'], []));
        $this->publications->save($orphan);

        $this->runner()->run($orphan->getId()->toRfc4122());

        self::assertSame(PublicationStatus::Failed, $orphan->getStatus());
        self::assertSame('publication.unexpected_error', $orphan->getError()?->id);
    }

    public function testStuckProcessingIsFailedWithoutAutomaticRetry(): void
    {
        $this->publication->startProcessing();
        $this->clock->modify('+20 minutes');

        self::assertSame(1, $this->service()->recoverStuck());
        self::assertSame(PublicationStatus::Failed, $this->publication->getStatus());
        self::assertSame('publication.interrupted', $this->publication->getError()?->id);
        self::assertSame([], $this->bus->envelopes);
    }

    private function runOnce(): void
    {
        $this->runner()->run($this->publication->getId()->toRfc4122());
    }
}
