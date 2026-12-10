<?php

declare(strict_types=1);

namespace App\Tests\Integration\Application\Social;

use App\Application\Catalog\ProjectService;
use App\Application\Media\ProjectImageService;
use App\Domain\Catalog\Entity\Project;
use App\Domain\Catalog\Enum\ProjectVisibility;
use App\Tests\Support\IntegrationTestCase;
use App\Tests\Support\SocialTestTrait;
use Artman\SocialPublishing\Entity\Publication;
use Artman\SocialPublishing\Enum\PublicationStatus;
use Artman\SocialPublishing\Integration\PublicationDraft;
use Artman\SocialPublishing\Message\PublishPublication;
use Artman\SocialPublishing\Repository\PublicationRepositoryInterface;
use Artman\SocialPublishing\Service\ChannelSelection;
use Artman\SocialPublishing\Service\PublicationRunner;
use Artman\SocialPublishing\Service\PublicationService;
use Artman\SocialPublishing\Test\FakeHttpApi;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Symfony\Component\Messenger\Stamp\DelayStamp;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Full cycle on PostgreSQL: saving a project with channels → publications → platform queue →
 * worker → integration (mock API) → status in the DB. No real APIs are called.
 */
final class PublicationFlowTest extends IntegrationTestCase
{
    use SocialTestTrait;

    // External API endpoints and URL needles matched by the fake HTTP API.
    private const string INSTAGRAM_MEDIA_ENDPOINT = '/media';
    private const string INSTAGRAM_MEDIA_PUBLISH_ENDPOINT = '/media_publish';
    private const string INSTAGRAM_STATUS_NEEDLE = 'status_code';
    private const string INSTAGRAM_PERMALINK_NEEDLE = 'permalink';
    private const string INSTAGRAM_POST_URL = 'https://www.instagram.com/p/abc/';
    private const string PINTEREST_PINS_ENDPOINT = '/pins';
    private const string PINTEREST_PIN_ENDPOINT = '/pins/%s';
    // Public media URL of a stored image, as sent to the platform.
    private const string PUBLIC_MEDIA_URL = '/media/%s';

    private Project $project;
    private ProjectService $projects;
    private PublicationService $service;
    private PublicationRunner $runner;
    private PublicationRepositoryInterface $publications;

    protected function setUp(): void
    {
        parent::setUp();
        $fixtures = self::loadOrm(['Catalog/public.yaml']);
        $project = $fixtures['p_featured'];
        \assert($project instanceof Project);
        $this->project = self::getEntityManager()->find(Project::class, $project->getId()) ?? throw new \LogicException();

        $this->projects = self::getService(ProjectService::class);
        $this->service = self::getService(PublicationService::class);
        $this->runner = self::getService(PublicationRunner::class);
        $this->publications = self::getService(PublicationRepositoryInterface::class);
        self::resetQueues();
    }

    public function testCheckedInstagramIsPublishedAsCarouselByWorker(): void
    {
        self::connectAccount('instagram', 'IG-TOKEN');
        $api = self::fakeSocialApi()
            ->on('POST', self::INSTAGRAM_MEDIA_PUBLISH_ENDPOINT, ['id' => 'ig-media-1'])
            ->on('POST', self::INSTAGRAM_MEDIA_ENDPOINT, ['id' => 'c1'], times: 1)
            ->on('POST', self::INSTAGRAM_MEDIA_ENDPOINT, ['id' => 'c2'], times: 1)
            ->on('POST', self::INSTAGRAM_MEDIA_ENDPOINT, ['id' => 'carousel'], times: 1)
            ->on('GET', self::INSTAGRAM_STATUS_NEEDLE, ['status_code' => 'FINISHED'])
            ->on('GET', self::INSTAGRAM_PERMALINK_NEEDLE, ['permalink' => self::INSTAGRAM_POST_URL]);

        $report = $this->projects->save($this->project, $this->select('instagram', ['cover' => $this->imageId(1)]));

        self::assertSame(1, $report->created);
        $publication = $this->only('instagram');
        self::assertSame(PublicationStatus::Pending, $publication->getStatus());
        self::assertSame([$this->imageId(1), $this->imageId(0)], $publication->getImageIds(), 'Cover first');
        self::assertSame("Рекомендована\n\n#Акрил", $publication->getPayload()['caption'], 'Texts and hashtags come from the work');

        $messages = self::queued('instagram');
        self::assertCount(1, $messages);
        $message = $messages[0]->getMessage();
        self::assertInstanceOf(PublishPublication::class, $message);
        self::assertSame([], self::queued('pinterest'), 'Each platform has its own queue');
        self::assertSame([], $api->requests, 'Nothing is sent to the API before the worker runs');

        $this->runner->run($message->publicationId);

        $stored = $this->reload($publication);
        self::assertSame(PublicationStatus::Published, $stored->getStatus());
        self::assertSame('ig-media-1', $stored->getExternalId());
        self::assertSame(self::INSTAGRAM_POST_URL, $stored->getExternalUrl());

        $first = FakeHttpApi::formBody($api->requestsTo('POST', self::INSTAGRAM_MEDIA_ENDPOINT)[0]);
        self::assertIsString($first['image_url']);
        self::assertStringEndsWith(\sprintf(self::PUBLIC_MEDIA_URL, $this->project->getImages()[1]->getOptimizedPath()), $first['image_url']);
        self::assertSame('IG-TOKEN', $first['access_token'], 'Token is decrypted only for the API call');
    }

    public function testSavingAgainWithoutChangesCreatesNothing(): void
    {
        self::connectAccount('pinterest');

        $this->projects->save($this->project, $this->pinterest());
        $report = $this->projects->save($this->project, $this->pinterest());

        self::assertFalse($report->hasChanges());
        self::assertCount(1, $this->publications->findBySubject($this->project));
        self::assertCount(1, self::queued('pinterest'));
    }

    public function testDatabaseRejectsSecondActivePublicationOfSameVariant(): void
    {
        self::connectAccount('pinterest');
        $this->projects->save($this->project, $this->pinterest());

        $this->expectException(UniqueConstraintViolationException::class);
        $duplicate = new Publication($this->project, 'pinterest', new PublicationDraft($this->imageId(0), [$this->imageId(0)], ['title' => 'x']));
        $this->publications->save($duplicate);
    }

    public function testRedeliveredMessageDoesNotPublishTwice(): void
    {
        self::connectAccount('pinterest');
        $api = self::fakeSocialApi()->on('POST', self::PINTEREST_PINS_ENDPOINT, ['id' => 'pin-1']);
        $this->projects->save($this->project, $this->pinterest());
        $id = $this->only('pinterest')->getId()->toRfc4122();

        $this->runner->run($id);
        $this->runner->run($id);

        self::assertCount(1, $api->requestsTo('POST', self::PINTEREST_PINS_ENDPOINT));
        self::assertSame(PublicationStatus::Published, $this->only('pinterest')->getStatus());
    }

    public function testEditedWorkUpdatesPublishedPin(): void
    {
        self::connectAccount('pinterest');
        $api = self::fakeSocialApi()
            ->on('POST', self::PINTEREST_PINS_ENDPOINT, ['id' => 'pin-1'])
            ->on('PATCH', \sprintf(self::PINTEREST_PIN_ENDPOINT, 'pin-1'), ['id' => 'pin-1']);
        $this->projects->save($this->project, $this->pinterest());
        $this->runner->run($this->only('pinterest')->getId()->toRfc4122());
        self::resetQueues();

        // The admin changed only the project description; the Pin description field is empty → the project description is used.
        $this->project->setDescription('Новий опис роботи');
        $report = $this->projects->save($this->project);

        self::assertSame(1, $report->requeued);
        self::assertCount(1, self::queued('pinterest'));
        $this->runner->run($this->only('pinterest')->getId()->toRfc4122());

        $patch = FakeHttpApi::jsonBody($api->requestsTo('PATCH', \sprintf(self::PINTEREST_PIN_ENDPOINT, 'pin-1'))[0]);
        self::assertSame('Новий опис роботи', $patch['description']);
        self::assertCount(1, $api->requestsTo('POST', self::PINTEREST_PINS_ENDPOINT), 'No second Pin');
        self::assertSame(PublicationStatus::Published, $this->only('pinterest')->getStatus());
    }

    public function testEditedWorkMarksInstagramPostOutdated(): void
    {
        self::connectAccount('instagram');
        $this->projects->save($this->project, $this->select('instagram'));
        $publication = $this->only('instagram');
        self::getEntityManager()->getConnection()->executeStatement(
            "UPDATE publication SET status = 'PUBLISHED', external_id = 'ig-1', published_content_hash = content_hash WHERE id = ?",
            [$publication->getId()->toRfc4122()],
        );
        self::getEntityManager()->clear();
        $this->project = self::getEntityManager()->find(Project::class, $this->project->getId()) ?? throw new \LogicException();
        self::resetQueues();

        $this->project->setTitle('Нова назва');
        $report = $this->projects->save($this->project);

        self::assertSame(1, $report->outdated);
        self::assertTrue($this->only('instagram')->isOutdated());
        self::assertSame([], self::queued('instagram'), 'Instagram cannot edit posts: nothing to do');
    }

    public function testPublishingDraftWithEnabledChannelCreatesPublication(): void
    {
        self::connectAccount('pinterest');
        $this->projects->moveToDraft($this->project);
        $this->projects->save($this->project, $this->pinterest());
        self::assertSame([], $this->publications->findBySubject($this->project), 'Draft is not published to social media');

        $this->projects->publish($this->project);

        self::assertSame(PublicationStatus::Pending, $this->only('pinterest')->getStatus());
    }

    public function testDeletedPhotoCancelsItsPendingPin(): void
    {
        self::connectAccount('pinterest');
        $this->projects->save($this->project, $this->pinterest(['images' => [$this->imageId(0), $this->imageId(1)]]));
        self::assertCount(2, $this->publications->findBySubject($this->project));

        self::getService(ProjectImageService::class)->delete($this->project->getImages()[1]);

        $statuses = array_map(static fn (Publication $p): string => $p->getStatus()->value, $this->publications->findBySubject($this->project));
        sort($statuses);
        self::assertSame(['CANCELLED', 'PENDING'], $statuses);
    }

    public function testTemporaryErrorIsRetriedWithExponentialBackoffThenFails(): void
    {
        self::connectAccount('pinterest');
        self::fakeSocialApi()->on('POST', self::PINTEREST_PINS_ENDPOINT, FakeHttpApi::error(429, ['message' => 'Too many requests']));
        $this->projects->save($this->project, $this->pinterest());
        $id = $this->only('pinterest')->getId()->toRfc4122();

        $delays = [];
        for ($attempt = 1; $attempt <= Publication::MAX_AUTO_RETRIES + 1; ++$attempt) {
            self::resetQueues();
            $this->runner->run($id);
            $retry = self::queued('pinterest');
            if ([] !== $retry) {
                $delays[] = $retry[0]->last(DelayStamp::class)?->getDelay();
            }
        }

        self::assertSame([60_000, 240_000, 960_000], $delays);
        $stored = $this->only('pinterest');
        self::assertSame(PublicationStatus::Failed, $stored->getStatus());
        self::assertSame('Pinterest API: Too many requests', $this->errorText($stored));
    }

    public function testPermanentErrorFailsAndCanBeRetriedManually(): void
    {
        self::connectAccount('pinterest');
        $api = self::fakeSocialApi()
            ->on('POST', self::PINTEREST_PINS_ENDPOINT, FakeHttpApi::error(400, ['message' => 'Invalid board']), times: 1)
            ->on('POST', self::PINTEREST_PINS_ENDPOINT, ['id' => 'pin-ok']);
        $this->projects->save($this->project, $this->pinterest());
        $publication = $this->only('pinterest');

        $this->runner->run($publication->getId()->toRfc4122());
        self::assertSame('Pinterest API: Invalid board', $this->errorText($this->only('pinterest')));

        self::resetQueues();
        $this->service->retry($this->only('pinterest'));
        self::assertCount(1, self::queued('pinterest'));

        $this->runner->run($publication->getId()->toRfc4122());
        self::assertSame(PublicationStatus::Published, $this->only('pinterest')->getStatus());
        self::assertCount(2, $api->requestsTo('POST', self::PINTEREST_PINS_ENDPOINT));
    }

    public function testInstagramFailureDoesNotAffectPinterest(): void
    {
        self::connectAccount('instagram');
        self::connectAccount('pinterest');
        self::fakeSocialApi()
            ->on('POST', self::INSTAGRAM_MEDIA_ENDPOINT, FakeHttpApi::error(400, ['error' => ['message' => 'Invalid image', 'code' => 100]]))
            ->on('POST', self::PINTEREST_PINS_ENDPOINT, ['id' => 'pin-1']);

        $this->projects->save($this->project, new ChannelSelection([
            'instagram' => ['enabled' => true, 'options' => []],
            'pinterest' => ['enabled' => true, 'options' => ['board' => '555::Board']],
        ]));

        $this->runner->run($this->only('instagram')->getId()->toRfc4122());
        $this->runner->run($this->only('pinterest')->getId()->toRfc4122());

        self::assertSame(PublicationStatus::Failed, $this->only('instagram')->getStatus());
        self::assertSame(PublicationStatus::Published, $this->only('pinterest')->getStatus());
    }

    public function testWorkMadePrivateBeforePublishingFails(): void
    {
        self::connectAccount('pinterest');
        $api = self::fakeSocialApi();
        $this->projects->save($this->project, $this->pinterest());

        $this->project->setVisibility(ProjectVisibility::Private);
        self::getEntityManager()->flush();
        $this->runner->run($this->only('pinterest')->getId()->toRfc4122());

        self::assertSame(PublicationStatus::Failed, $this->only('pinterest')->getStatus());
        self::assertSame([], $api->requests);
    }

    public function testScheduledPublicationIsEnqueuedWhenDue(): void
    {
        self::connectAccount('pinterest');
        $this->projects->save($this->project, $this->pinterest([], new \DateTimeImmutable('+2 hours')));
        $publication = $this->only('pinterest');
        self::assertSame(PublicationStatus::Scheduled, $publication->getStatus());
        self::assertSame([], self::queued('pinterest'));

        self::assertSame(0, $this->service->enqueueDue());

        self::getEntityManager()->getConnection()->executeStatement("UPDATE publication SET scheduled_at = now() - interval '1 minute' WHERE id = ?", [$publication->getId()->toRfc4122()]);
        self::getEntityManager()->clear();

        self::assertSame(1, $this->service->enqueueDue());
        self::assertSame(0, $this->service->enqueueDue(), 'Already queued');
        self::assertSame(PublicationStatus::Pending, $this->reload($publication)->getStatus());
        self::assertCount(1, self::queued('pinterest'));
    }

    public function testStuckProcessingIsMarkedFailedWithoutAutomaticRetry(): void
    {
        self::connectAccount('pinterest');
        $this->projects->save($this->project, $this->pinterest());
        $publication = $this->only('pinterest');
        self::getEntityManager()->getConnection()->executeStatement(
            "UPDATE publication SET status = 'PROCESSING', processing_started_at = now() - interval '1 hour' WHERE id = ?",
            [$publication->getId()->toRfc4122()],
        );
        self::getEntityManager()->clear();
        self::resetQueues();

        self::assertSame(1, $this->service->recoverStuck());

        $stored = $this->reload($publication);
        self::assertSame(PublicationStatus::Failed, $stored->getStatus());
        self::assertStringContainsString('Перевірте акаунт', $this->errorText($stored, 'uk'));
        self::assertSame([], self::queued('pinterest'));
    }

    public function testClaimIsAtomic(): void
    {
        self::connectAccount('pinterest');
        $this->projects->save($this->project, $this->pinterest());
        $id = $this->only('pinterest')->getId();

        self::assertNotNull($this->publications->claimForProcessing($id));
        self::assertNull($this->publications->claimForProcessing($id), 'Second worker gets nothing');
    }

    /**
     * @param array<string, mixed> $options
     */
    private function select(string $platform, array $options = [], ?\DateTimeImmutable $at = null): ChannelSelection
    {
        return new ChannelSelection([$platform => ['enabled' => true, 'options' => $options]], $at);
    }

    /**
     * @param array<string, mixed> $options
     */
    private function pinterest(array $options = [], ?\DateTimeImmutable $at = null): ChannelSelection
    {
        return $this->select('pinterest', $options + ['board' => '555::Board'], $at);
    }

    private function imageId(int $index): string
    {
        return $this->project->getImages()[$index]->getId()->toRfc4122();
    }

    private function only(string $platform): Publication
    {
        self::getEntityManager()->clear();
        $project = self::getEntityManager()->find(Project::class, $this->project->getId()) ?? throw new \LogicException();
        $active = array_values(array_filter(
            $this->publications->findBySubject($project),
            static fn (Publication $p): bool => $p->getPlatform() === $platform && PublicationStatus::Cancelled !== $p->getStatus(),
        ));
        self::assertCount(1, $active);
        $this->project = $project;

        return $active[0];
    }

    private function reload(Publication $publication): Publication
    {
        self::getEntityManager()->clear();

        return $this->publications->findById($publication->getId()) ?? throw new \LogicException();
    }

    private function errorText(Publication $publication, string $locale = 'en'): string
    {
        return (string) $publication->getError()?->trans(self::getService(TranslatorInterface::class), $locale);
    }
}
