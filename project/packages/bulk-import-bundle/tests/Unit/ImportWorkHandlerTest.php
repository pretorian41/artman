<?php

declare(strict_types=1);

namespace Artman\BulkImport\Tests\Unit;

use Artman\BulkImport\Date\WorkDateDetector;
use Artman\BulkImport\Date\WorkDatePrecision;
use Artman\BulkImport\Date\WorkDateSource;
use Artman\BulkImport\Entity\WorkImport;
use Artman\BulkImport\Enum\WorkImportStatus;
use Artman\BulkImport\Message\ImportWork;
use Artman\BulkImport\Message\ImportWorkHandler;
use Artman\BulkImport\Service\ImportDirectory;
use Artman\BulkImport\Test\FakeImportTarget;
use Artman\BulkImport\Test\InMemoryWorkImportRepository;
use Artman\BulkImport\Tests\Fixtures\Collection;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

final class ImportWorkHandlerTest extends TestCase
{
    private Collection $collection;
    private InMemoryWorkImportRepository $imports;
    private FakeImportTarget $target;

    protected function setUp(): void
    {
        $this->collection = new Collection();
        $this->imports = new InMemoryWorkImportRepository();
        $this->target = new FakeImportTarget();
    }

    protected function tearDown(): void
    {
        $this->collection->remove();
    }

    public function testCreatesOneDraftWithAllPhotosAndRecognizedDate(): void
    {
        $import = $this->queue([$this->collection->photo('2019/sunset/cover.jpg'), $this->collection->photo('2019/sunset/detail.jpg')], description: "Захід сонця\nОлія", tags: ['олія']);

        $this->process($import);

        self::assertSame(WorkImportStatus::Done, $import->getStatus());
        $draft = $this->target->created[0];
        self::assertSame('Захід сонця', $draft->title);
        self::assertSame(['олія'], $draft->tags);
        self::assertSame(['2019/sunset/cover.jpg', '2019/sunset/detail.jpg'], array_map(static fn ($p): string => $p->path, $draft->photos));
        self::assertSame(WorkDatePrecision::Year, $draft->date?->precision);
        self::assertSame(WorkDateSource::Path, $draft->date->source);
        self::assertSame('Захід сонця', (string) $import->getDraft());
    }

    public function testTitleFromFileNameAndLongDescriptions(): void
    {
        $byName = $this->queue([$this->collection->photo('still_life-with-apples.jpg')]);
        $long = $this->queue([$this->collection->photo('x.jpg')], description: str_repeat('дуже довга назва ', 20));

        $this->process($byName);
        $this->process($long);

        self::assertSame('Still life with apples', $this->target->created[0]->title);
        self::assertLessThanOrEqual(121, mb_strlen($this->target->created[1]->title));
        self::assertStringEndsWith('…', $this->target->created[1]->title);
    }

    public function testDuplicatesAreSkipped(): void
    {
        $photo = $this->collection->photo('a.jpg');
        $first = $this->queue([$photo]);
        $this->process($first);
        $this->collection->file('copy.jpg', (string) file_get_contents($this->collection->absolute($photo)));

        $duplicate = $this->queue(['copy.jpg', 'copy.jpg']);
        $this->process($duplicate);
        self::assertSame(WorkImportStatus::Duplicate, $duplicate->getStatus());
        self::assertSame($first->getDraft(), $duplicate->getDraft());

        $partial = $this->queue(['copy.jpg', $this->collection->photo('new.jpg')]);
        $this->process($partial);
        self::assertSame(WorkImportStatus::Done, $partial->getStatus());
        self::assertSame(['copy.jpg'], $partial->getSkippedPaths());
        self::assertCount(1, $this->target->created[1]->photos);
    }

    public function testFailuresAreRecordedAndRedeliveryIsIgnored(): void
    {
        $missing = $this->queue(['missing.jpg']);
        $broken = $this->queue([$this->collection->photo('broken.jpg')]);

        $this->process($missing);
        $this->process($broken);
        $this->process($broken); // redelivery: not QUEUED any more

        self::assertSame('import.file_missing', $missing->getError()?->id);
        self::assertSame(WorkImportStatus::Failed, $broken->getStatus());
        self::assertSame('broken_photo', $broken->getError()?->id);
        self::assertSame([], $this->target->created);

        $broken->requeue();
        self::assertSame(WorkImportStatus::Queued, $broken->getStatus());
        self::assertNull($broken->getError());
    }

    /**
     * @param non-empty-list<string> $paths
     * @param list<string>           $tags
     */
    private function queue(array $paths, ?string $description = null, array $tags = []): WorkImport
    {
        $import = new WorkImport($paths, null, $description, $tags);
        $this->imports->save($import);

        return $import;
    }

    private function process(WorkImport $import): void
    {
        $handler = new ImportWorkHandler($this->imports, new ImportDirectory($this->collection->dir), $this->target, new WorkDateDetector(), new NullLogger());
        $handler(new ImportWork($import->getId()->toRfc4122()));
    }
}
