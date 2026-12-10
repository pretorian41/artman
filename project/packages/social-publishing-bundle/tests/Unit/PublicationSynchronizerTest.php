<?php

declare(strict_types=1);

namespace Artman\SocialPublishing\Tests\Unit;

use Artman\SocialPublishing\Entity\Publication;
use Artman\SocialPublishing\Enum\PublicationStatus;
use Artman\SocialPublishing\Message\PublishPublication;
use Artman\SocialPublishing\Service\ChannelSelection;
use Artman\SocialPublishing\Test\Subject\TestSubject;
use Artman\SocialPublishing\Tests\Fixtures\CoreTestCase;
use Artman\SocialPublishing\Tests\Fixtures\FakeIntegration;
use Symfony\Component\Messenger\Stamp\TransportNamesStamp;

final class PublicationSynchronizerTest extends CoreTestCase
{
    private TestSubject $subject;

    protected function setUp(): void
    {
        parent::setUp();
        $this->subject = new TestSubject();
        $this->connect();
    }

    public function testCheckedChannelCreatesPublicationPerVariantAndQueuesIt(): void
    {
        $report = $this->synchronizer()->sync($this->subject, $this->select(['images' => ['img-1', 'img-2']]));

        self::assertSame(2, $report->created);
        $publications = $this->publications->byPlatform('fake');
        self::assertCount(2, $publications);
        self::assertSame(['img-1', 'img-2'], array_map(static fn (Publication $p): string => $p->getVariant(), $publications));
        self::assertSame(['caption' => 'Oil on canvas'], $publications[0]->getPayload(), 'Empty caption falls back to the subject description');

        self::assertCount(2, $this->bus->envelopes);
        $message = $this->bus->envelopes[0]->getMessage();
        self::assertInstanceOf(PublishPublication::class, $message);
        self::assertSame(['social_fake'], $this->bus->envelopes[0]->last(TransportNamesStamp::class)?->getTransportNames(), 'Each platform has its own queue');
    }

    public function testRepeatedSaveDoesNotDuplicate(): void
    {
        $this->synchronizer()->sync($this->subject, $this->select());
        $report = $this->synchronizer()->sync($this->subject, $this->select());

        self::assertFalse($report->hasChanges());
        self::assertCount(1, $this->publications->items);
        self::assertCount(1, $this->bus->envelopes);
    }

    public function testScheduledDateIsUsedAndNothingIsQueuedYet(): void
    {
        $this->synchronizer()->sync($this->subject, $this->select(scheduledAt: new \DateTimeImmutable('2026-12-24 09:00 Europe/Kyiv')));

        $publication = $this->publications->byPlatform('fake')[0];
        self::assertSame(PublicationStatus::Scheduled, $publication->getStatus());
        self::assertSame([], $this->bus->envelopes);
    }

    public function testSubjectChangeUpdatesPublishedPostOnUpdatablePlatform(): void
    {
        $this->synchronizer()->sync($this->subject, $this->select());
        $this->runner()->run($this->publications->byPlatform('fake')[0]->getId()->toRfc4122());

        // The work changed elsewhere: the channels are the same, the caption field is empty → new description.
        $this->subjects->description = 'Oil on canvas, 2026';
        $report = $this->synchronizer()->sync($this->subject);

        self::assertSame(1, $report->requeued);
        $publication = $this->publications->byPlatform('fake')[0];
        self::assertSame(PublicationStatus::Pending, $publication->getStatus());

        $this->runner()->run($publication->getId()->toRfc4122());
        self::assertSame(['publish', 'update'], array_column($this->fake->calls, 'operation'));
        self::assertSame('ext-img-1', $this->fake->calls[1]['externalId']);
        self::assertSame('Oil on canvas, 2026', $this->fake->calls[1]['request']->payload['caption']);
        self::assertSame(PublicationStatus::Published, $publication->getStatus());
    }

    public function testSubjectChangeMarksPostOutdatedWhenPlatformCannotEdit(): void
    {
        $this->fake = new FakeIntegration();
        $synchronizer = $this->synchronizer();
        $synchronizer->sync($this->subject, $this->select());
        $publication = $this->publications->byPlatform('fake')[0];
        $publication->startProcessing();
        $publication->markPublished('ext-1', null);

        $this->subjects->description = 'Changed';
        $report = $synchronizer->sync($this->subject);

        self::assertSame(1, $report->outdated);
        self::assertTrue($publication->isOutdated());
        self::assertSame(PublicationStatus::Published, $publication->getStatus());
    }

    public function testUncheckingCancelsPendingButKeepsPublished(): void
    {
        $this->synchronizer()->sync($this->subject, $this->select(['images' => ['img-1', 'img-2']]));
        $first = $this->publications->byPlatform('fake')[0];
        $first->startProcessing();
        $first->markPublished('ext-1', null);

        $report = $this->synchronizer()->sync($this->subject, new ChannelSelection(['fake' => ['enabled' => false, 'options' => []]]));

        self::assertSame(1, $report->cancelled);
        self::assertSame(PublicationStatus::Published, $first->getStatus());
        self::assertSame(PublicationStatus::Cancelled, $this->publications->byPlatform('fake')[1]->getStatus());
        self::assertSame(['images' => ['img-1', 'img-2']], array_values($this->channels->items)[0]->getOptions(), 'Options are kept for re-enabling');
    }

    public function testRemovedVariantIsCancelled(): void
    {
        $this->synchronizer()->sync($this->subject, $this->select(['images' => ['img-1', 'img-2']]));
        $this->synchronizer()->sync($this->subject, $this->select(['images' => ['img-2']]));

        self::assertSame(PublicationStatus::Cancelled, $this->publications->byPlatform('fake')[0]->getStatus());
        self::assertSame(PublicationStatus::Pending, $this->publications->byPlatform('fake')[1]->getStatus());
    }

    public function testValidationReportsPlatformRulesAndMissingAccount(): void
    {
        $errors = $this->synchronizer()->validate($this->subject, $this->select(['caption' => str_repeat('x', 51)]));
        self::assertSame('caption_too_long', $errors['fake']->text->id);

        $this->accounts->items = [];
        $errors = $this->synchronizer()->validate($this->subject, $this->select());
        self::assertSame('publication.account_not_connected', $errors['fake']->text->id);
    }

    public function testNotPublishableSubjectIsRejectedOnlyWhenSomethingIsChecked(): void
    {
        $this->subjects->publishable = false;

        self::assertSame([], $this->synchronizer()->validate($this->subject, new ChannelSelection(['fake' => ['enabled' => false, 'options' => []]])));
        self::assertSame('publication.subject_not_publishable', $this->synchronizer()->validate($this->subject, $this->select())['']->text->id);
    }

    public function testInvalidContentAfterSubjectChangeIsReportedNotThrown(): void
    {
        $this->synchronizer()->sync($this->subject, $this->select());
        $this->subjects->description = str_repeat('x', 60);

        $report = $this->synchronizer()->sync($this->subject);

        self::assertSame('caption_too_long', $report->errors['fake']->id);
    }

    public function testFormDataIsNormalizedForStorage(): void
    {
        $selection = ChannelSelection::fromFormData([
            'fake' => ['enabled' => true, 'options' => ['images' => ['img-1', null], 'caption' => null, 'nested' => ['a' => new \ArrayObject()]]],
            'scheduledAt' => new \DateTimeImmutable('2026-12-01'),
        ]);

        self::assertSame(['enabled' => true, 'options' => ['images' => ['img-1'], 'caption' => null, 'nested' => ['a' => null]]], $selection->channels['fake']);
        self::assertEquals(new \DateTimeImmutable('2026-12-01'), $selection->scheduledAt);
    }

    /**
     * @param array<string, mixed> $options
     */
    private function select(array $options = [], ?\DateTimeImmutable $scheduledAt = null): ChannelSelection
    {
        return new ChannelSelection(['fake' => ['enabled' => true, 'options' => $options]], $scheduledAt);
    }
}
