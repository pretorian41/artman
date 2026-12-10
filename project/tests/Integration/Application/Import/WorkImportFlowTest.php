<?php

declare(strict_types=1);

namespace App\Tests\Integration\Application\Import;

use App\Domain\Catalog\Entity\Project;
use App\Domain\Catalog\Enum\ProjectStatus;
use App\Tests\Support\ImportCollectionTrait;
use App\Tests\Support\IntegrationTestCase;
use App\Tests\Support\MediaStorageTrait;
use Artman\BulkImport\Date\WorkDatePrecision;
use Artman\BulkImport\Date\WorkDateSource;
use Artman\BulkImport\Entity\WorkImport;
use Artman\BulkImport\Enum\WorkImportStatus;
use Artman\BulkImport\Message\ImportWork;
use Artman\BulkImport\Message\ImportWorkHandler;
use Artman\BulkImport\Repository\WorkImportRepositoryInterface;
use Artman\BulkImport\Service\InvalidImportRequestException;
use Artman\BulkImport\Service\WorkImportRequest;
use Artman\BulkImport\Service\WorkImportService;
use Symfony\Component\Messenger\Transport\InMemory\InMemoryTransport;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Gateway → "import" queue → import worker → draft project, on PostgreSQL with real files.
 */
final class WorkImportFlowTest extends IntegrationTestCase
{
    use ImportCollectionTrait;
    use MediaStorageTrait;

    private WorkImportService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = self::getService(WorkImportService::class);
        self::transport()->reset();
    }

    protected function tearDown(): void
    {
        $this->purgeTestMedia();
        self::purgeCollection();
        parent::tearDown();
    }

    public function testPhotosOfOneWorkBecomeOneDraftWithSharedTextAndRecognizedDate(): void
    {
        $cover = self::addToCollection($this->testImages()->jpeg(), '2019/sunset/cover.jpg');
        $detail = self::addToCollection($this->testImages()->jpeg(300, 300), '2019/sunset/detail.jpg');

        [$import, $existing] = $this->service->submit($this->request([$cover, $detail], description: "Захід сонця над морем\nОлія, полотно", tags: ['олія', 'пейзаж']));

        self::assertFalse($existing);
        self::assertSame(WorkImportStatus::Queued, $import->getStatus());
        $messages = self::transport()->getSent();
        self::assertCount(1, $messages);
        self::assertInstanceOf(ImportWork::class, $messages[0]->getMessage());

        $this->runWorker($import);

        $stored = $this->reload($import);
        self::assertSame(WorkImportStatus::Done, $stored->getStatus());
        $project = $stored->getDraft();
        self::assertInstanceOf(Project::class, $project);
        self::assertSame(ProjectStatus::Draft, $project->getStatus(), 'imported works are not published');
        self::assertSame('Захід сонця над морем', $project->getTitle(), 'title = the first line of the description');
        self::assertSame("Захід сонця над морем\nОлія, полотно", $project->getDescription());
        self::assertSame(['олія', 'пейзаж'], array_map('strval', $project->getTags()));
        self::assertSame(['cover.jpg', 'detail.jpg'], array_map(static fn ($i): string => $i->getOriginalFilename(), $project->getImages()), 'the first photo is the cover');
        self::assertSame('2019', $project->getWorkDate()?->format('Y'));
        self::assertSame(WorkDatePrecision::Year, $project->getWorkDatePrecision());
        self::assertSame(WorkDateSource::Path, $project->getWorkDateSource());
        self::assertFileExists(self::importDir().'/'.$cover, 'the collection is only read');
    }

    public function testRequestedDateAndTitleWin(): void
    {
        $photo = self::addToCollection($this->testImages()->jpegTakenAt('2020:01:01 10:00:00'), 'misc/photo.jpg');

        [$import] = $this->service->submit($this->request([$photo], title: 'Ранок', date: '2018-05'));
        $this->runWorker($import);

        $project = $this->reload($import)->getDraft();
        self::assertInstanceOf(Project::class, $project);
        self::assertSame('Ранок', $project->getTitle());
        self::assertSame('2018-05-01', $project->getWorkDate()?->format('Y-m-d'));
        self::assertSame(WorkDateSource::Request, $project->getWorkDateSource());
    }

    public function testSamePhotoIsNotImportedTwice(): void
    {
        $file = $this->testImages()->jpeg();
        $first = self::addToCollection($file, 'a/photo.jpg');
        $copy = self::addToCollection($file, 'b/copy-of-photo.jpg');
        $other = self::addToCollection($this->testImages()->jpeg(300, 300), 'b/other.jpg');

        [$import] = $this->service->submit($this->request([$first]));
        $this->runWorker($import);
        $project = $this->reload($import)->getDraft();

        [$duplicate] = $this->service->submit($this->request([$copy]));
        $this->runWorker($duplicate);
        $duplicate = $this->reload($duplicate);
        self::assertSame(WorkImportStatus::Duplicate, $duplicate->getStatus());
        self::assertSame($project?->getId()->toRfc4122(), $duplicate->getDraft()?->getId()->toRfc4122(), 'points to the work that has the photo');

        [$partial] = $this->service->submit($this->request([$copy, $other]));
        $this->runWorker($partial);
        $partial = $this->reload($partial);
        self::assertSame(WorkImportStatus::Done, $partial->getStatus());
        self::assertSame([$copy], $partial->getSkippedPaths());
        $draft = $partial->getDraft();
        self::assertInstanceOf(Project::class, $draft);
        self::assertCount(1, $draft->getImages());
    }

    public function testResubmittingWithSameExternalIdReturnsTheImport(): void
    {
        $photo = self::addToCollection($this->testImages()->jpeg(), 'photo.jpg');

        [$first] = $this->service->submit($this->request([$photo], externalId: 'archive-1'));
        [$again, $existing] = $this->service->submit($this->request([$photo], externalId: 'archive-1'));

        self::assertTrue($existing);
        self::assertSame($first->getId()->toRfc4122(), $again->getId()->toRfc4122());
        self::assertCount(1, self::transport()->getSent());
    }

    public function testRedeliveredMessageDoesNothing(): void
    {
        $photo = self::addToCollection($this->testImages()->jpeg(), 'photo.jpg');
        [$import] = $this->service->submit($this->request([$photo]));

        $this->runWorker($import);
        $this->runWorker($import);

        self::assertCount(1, self::getEntityManager()->getRepository(Project::class)->findBy(['title' => 'Photo']));
    }

    public function testBrokenPhotoFailsTheWholeImportAndRemovesTheDraft(): void
    {
        $good = self::addToCollection($this->testImages()->jpeg(), 'work/good.jpg');
        $broken = self::addToCollection($this->testImages()->file('jpg', 'not an image'), 'work/broken.jpg');

        [$import] = $this->service->submit($this->request([$good, $broken], title: 'Зламана', externalId: 'broken-1'));
        $this->runWorker($import);

        $failed = $this->reload($import);
        self::assertSame(WorkImportStatus::Failed, $failed->getStatus());
        self::assertNull($failed->getDraft());
        self::assertSame([], self::getEntityManager()->getRepository(Project::class)->findBy(['title' => 'Зламана']));
        self::assertNotSame('', (string) $failed->getError()?->trans(self::getService(TranslatorInterface::class)));

        // The file is fixed: resubmitting the same request tries again.
        self::addToCollection($this->testImages()->jpeg(300, 300), $broken);
        [$retry, $existing] = $this->service->submit($this->request([$good, $broken], title: 'Зламана', externalId: 'broken-1'));
        self::assertTrue($existing);
        self::assertSame(WorkImportStatus::Queued, $retry->getStatus());
        $this->runWorker($retry);
        self::assertSame(WorkImportStatus::Done, $this->reload($retry)->getStatus());
    }

    public function testFileRemovedAfterSubmittingFails(): void
    {
        $photo = self::addToCollection($this->testImages()->jpeg(), 'gone.jpg');
        [$import] = $this->service->submit($this->request([$photo]));
        self::removeFromCollection($photo);

        $this->runWorker($import);

        $failed = $this->reload($import);
        self::assertSame(WorkImportStatus::Failed, $failed->getStatus());
        self::assertSame('import.file_missing', $failed->getError()?->id);
    }

    public function testPathsOutsideTheCollectionAndInvalidRequestsAreRejected(): void
    {
        self::addToCollection($this->testImages()->jpeg(), 'photo.jpg');

        foreach ([['../../.env'], ['/etc/passwd'], ['missing.jpg'], []] as $photos) {
            try {
                $this->service->submit($this->request($photos));
                self::fail('Expected rejection of '.json_encode($photos));
            } catch (InvalidImportRequestException $e) {
                self::assertNotEmpty($e->violations);
            }
        }

        $this->expectException(InvalidImportRequestException::class);
        $this->service->submit($this->request(['photo.jpg'], date: '2019-13-01'));
    }

    /**
     * @param list<string> $photos
     * @param list<string> $tags
     */
    private function request(array $photos, ?string $title = null, ?string $description = null, array $tags = [], ?string $date = null, ?string $externalId = null): WorkImportRequest
    {
        $request = new WorkImportRequest();
        $request->photos = $photos;
        $request->title = $title;
        $request->description = $description;
        $request->tags = $tags;
        $request->date = $date;
        $request->externalId = $externalId;

        return $request;
    }

    private function runWorker(WorkImport $import): void
    {
        self::getService(ImportWorkHandler::class)(new ImportWork($import->getId()->toRfc4122()));
    }

    private function reload(WorkImport $import): WorkImport
    {
        self::getEntityManager()->clear();

        return self::getService(WorkImportRepositoryInterface::class)->findById($import->getId()) ?? throw new \LogicException();
    }

    private static function transport(): InMemoryTransport
    {
        $transport = self::getContainer()->get('messenger.transport.import');
        \assert($transport instanceof InMemoryTransport);

        return $transport;
    }
}
