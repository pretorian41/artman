<?php

declare(strict_types=1);

namespace Artman\SocialPublishing\Tests\Unit;

use Artman\SocialPublishing\Entity\Publication;
use Artman\SocialPublishing\Entity\Revision;
use Artman\SocialPublishing\Enum\PublicationStatus;
use Artman\SocialPublishing\Exception\SocialException;
use Artman\SocialPublishing\Integration\PublicationDraft;
use Artman\SocialPublishing\Test\Subject\TestSubject;
use Artman\TranslatableText\TranslatableText;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\Clock;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Clock\NativeClock;

final class PublicationTest extends TestCase
{
    private const string EXTERNAL_URL = 'https://example.test/p/1';

    private MockClock $clock;

    protected function setUp(): void
    {
        $this->clock = new MockClock('2026-11-28 12:00:00 UTC');
        Clock::set($this->clock);
    }

    protected function tearDown(): void
    {
        Clock::set(new NativeClock());
    }

    public function testWithoutDateIsPendingImmediately(): void
    {
        $publication = $this->publication();

        self::assertSame(PublicationStatus::Pending, $publication->getStatus());
        self::assertTrue($publication->isNewPost());
        self::assertFalse($publication->isOutdated());
    }

    public function testFutureDateIsScheduledAndPastDateIsNow(): void
    {
        self::assertSame(PublicationStatus::Scheduled, $this->publication(scheduledAt: new \DateTimeImmutable('2026-12-01 10:00 UTC'))->getStatus());

        $past = $this->publication(scheduledAt: new \DateTimeImmutable('2026-11-01 10:00 UTC'));
        self::assertSame(PublicationStatus::Pending, $past->getStatus());
        self::assertEquals($this->clock->now(), $past->getScheduledAt());
    }

    public function testContentHashIgnoresKeyOrderButNotImageOrder(): void
    {
        self::assertSame(Publication::hashContent(['a', 'b'], ['x' => 1, 'y' => ['p' => 1, 'q' => 2]]), Publication::hashContent(['a', 'b'], ['y' => ['q' => 2, 'p' => 1], 'x' => 1]));
        self::assertNotSame(Publication::hashContent(['a', 'b'], []), Publication::hashContent(['b', 'a'], []));
    }

    public function testSuccessfulLifecycle(): void
    {
        $publication = $this->publication();
        $publication->startProcessing();
        $publication->setCheckpoint('container', 'c-1');
        $publication->markPublished('ext-1', self::EXTERNAL_URL);

        self::assertSame(PublicationStatus::Published, $publication->getStatus());
        self::assertSame('ext-1', $publication->getExternalId());
        self::assertSame([], $publication->getCheckpoints(), 'Checkpoints are cleared after success');
        self::assertFalse($publication->isNewPost());
        self::assertFalse($publication->isOutdated());
    }

    public function testRetryableFailureReturnsToQueueUntilLimit(): void
    {
        $publication = $this->publication();

        for ($attempt = 1; $attempt <= Publication::MAX_AUTO_RETRIES; ++$attempt) {
            $publication->startProcessing();
            self::assertTrue($publication->failAttempt(new TranslatableText('temporary'), retryable: true));
            self::assertSame(PublicationStatus::Pending, $publication->getStatus());
        }

        $publication->startProcessing();
        self::assertFalse($publication->failAttempt(new TranslatableText('temporary'), retryable: true));
        self::assertSame(PublicationStatus::Failed, $publication->getStatus());
        self::assertSame('temporary', $publication->getError()?->id);
    }

    public function testManualRetryResetsAutomaticRetries(): void
    {
        $publication = $this->failed();
        $publication->retry();

        self::assertSame(PublicationStatus::Pending, $publication->getStatus());
        self::assertSame(0, $publication->getRetryCount());
    }

    public function testCannotPublishTwice(): void
    {
        $publication = $this->publication();
        $publication->startProcessing();
        $publication->markPublished('ext-1', null);

        $this->expectException(SocialException::class);
        $publication->startProcessing();
    }

    public function testCancelOnlyBeforeExecution(): void
    {
        $publication = $this->publication();
        $publication->cancel();
        self::assertSame(PublicationStatus::Cancelled, $publication->getStatus());

        $published = $this->published();
        $this->expectException(SocialException::class);
        $published->cancel();
    }

    public function testRevisionOfNotYetPublishedReplacesContent(): void
    {
        $publication = $this->publication(scheduledAt: new \DateTimeImmutable('2026-12-01 10:00 UTC'));

        self::assertSame(Revision::Updated, $publication->revise($this->draft('New text'), platformCanUpdate: false));
        self::assertSame(['caption' => 'New text'], $publication->getPayload());
        self::assertSame(PublicationStatus::Scheduled, $publication->getStatus());
        self::assertSame(Revision::Unchanged, $publication->revise($this->draft('New text'), platformCanUpdate: false));
    }

    public function testSameContentWithNewDateReschedules(): void
    {
        $publication = $this->publication(scheduledAt: new \DateTimeImmutable('2026-12-01 10:00 UTC'));

        self::assertSame(Revision::Updated, $publication->revise($this->draft(), false, new \DateTimeImmutable('2026-12-05 10:00 UTC')));
        self::assertEquals(new \DateTimeImmutable('2026-12-05 10:00 UTC'), $publication->getScheduledAt());
    }

    public function testRevisionOfFailedRequeuesWithNewContent(): void
    {
        $publication = $this->failed();

        self::assertSame(Revision::Requeued, $publication->revise($this->draft('Fixed'), platformCanUpdate: false));
        self::assertSame(PublicationStatus::Pending, $publication->getStatus());
        self::assertNull($publication->getError());
        self::assertTrue($publication->isNewPost());
    }

    public function testRevisionOfPublishedOnUpdatablePlatformQueuesUpdate(): void
    {
        $publication = $this->published();

        self::assertSame(Revision::Requeued, $publication->revise($this->draft('Edited'), platformCanUpdate: true));
        self::assertSame(PublicationStatus::Pending, $publication->getStatus());
        self::assertFalse($publication->isNewPost(), 'Next run updates the existing post');

        $publication->startProcessing();
        $publication->markPublished('ext-1', null);
        self::assertFalse($publication->isOutdated());
        self::assertSame(self::EXTERNAL_URL, $publication->getExternalUrl(), 'URL is kept when update returns none');
    }

    public function testRevisionOfPublishedOnNonUpdatablePlatformMarksOutdated(): void
    {
        $publication = $this->published();

        self::assertSame(Revision::Outdated, $publication->revise($this->draft('Edited'), platformCanUpdate: false));
        self::assertSame(PublicationStatus::Published, $publication->getStatus());
        self::assertTrue($publication->isOutdated());

        // The old text is back — the versions match again.
        $publication->revise($this->draft(), platformCanUpdate: false);
        self::assertFalse($publication->isOutdated());
    }

    public function testCancelledUpdateKeepsPublishedPost(): void
    {
        $publication = $this->published();
        $publication->revise($this->draft('Edited'), platformCanUpdate: true);

        $publication->cancel();

        self::assertSame(PublicationStatus::Published, $publication->getStatus());
        self::assertTrue($publication->isOutdated());
    }

    public function testRevisionWhileProcessingIsRejected(): void
    {
        $publication = $this->publication();
        $publication->startProcessing();

        $this->expectException(SocialException::class);
        $publication->revise($this->draft('Edited'), true);
    }

    private function draft(string $caption = 'Text'): PublicationDraft
    {
        return new PublicationDraft('', ['img-1'], ['caption' => $caption]);
    }

    private function publication(?\DateTimeImmutable $scheduledAt = null): Publication
    {
        return new Publication(new TestSubject(), 'fake', $this->draft(), $scheduledAt);
    }

    private function published(): Publication
    {
        $publication = $this->publication();
        $publication->startProcessing();
        $publication->markPublished('ext-1', self::EXTERNAL_URL);

        return $publication;
    }

    private function failed(): Publication
    {
        $publication = $this->publication();
        $publication->startProcessing();
        $publication->failAttempt(new TranslatableText('permanent'), retryable: false);

        return $publication;
    }
}
