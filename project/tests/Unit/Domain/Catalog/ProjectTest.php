<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain\Catalog;

use App\Domain\Catalog\Entity\Project;
use App\Domain\Catalog\Entity\ProjectImage;
use App\Domain\Catalog\Enum\ProjectStatus;
use App\Domain\Catalog\Enum\ProjectVisibility;
use App\Domain\Catalog\Exception\CatalogException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\Uid\UuidV7;

final class ProjectTest extends TestCase
{
    use ClockSensitiveTrait;

    public function testNewProjectIsPublicDraft(): void
    {
        $project = new Project('Соняшники');

        self::assertSame(ProjectStatus::Draft, $project->getStatus());
        self::assertSame(ProjectVisibility::Public, $project->getVisibility());
        self::assertNull($project->getPublishedAt());
        self::assertInstanceOf(UuidV7::class, $project->getId());
    }

    public function testCannotPublishWithoutImages(): void
    {
        $this->expectException(CatalogException::class);

        new Project('Без фото')->publish();
    }

    public function testFirstPublicationDateIsKeptOnRepublish(): void
    {
        $project = $this->projectWithImages(1);

        self::mockTime('2026-03-01 10:00:00');
        $project->publish();
        $firstPublishedAt = $project->getPublishedAt();

        $project->moveToDraft();
        self::mockTime('2026-05-01 10:00:00');
        $project->publish();

        self::assertSame(ProjectStatus::Published, $project->getStatus());
        self::assertEquals(new \DateTimeImmutable('2026-03-01 10:00:00'), $firstPublishedAt);
        self::assertSame($firstPublishedAt, $project->getPublishedAt());
    }

    public function testDraftCannotBeArchived(): void
    {
        $this->expectException(CatalogException::class);

        new Project('Чернетка')->archive();
    }

    public function testPublishedProjectCanBeArchivedAndReturnedToDraft(): void
    {
        $project = $this->projectWithImages(1);
        $project->publish();

        $project->archive();
        self::assertSame(ProjectStatus::Archived, $project->getStatus());

        $project->moveToDraft();
        self::assertSame(ProjectStatus::Draft, $project->getStatus());
    }

    /**
     * @return iterable<string, array{bool, ProjectVisibility, bool, bool}>
     */
    public static function visibilityMatrix(): iterable
    {
        yield 'published public' => [true, ProjectVisibility::Public, true, true];
        yield 'published private' => [true, ProjectVisibility::Private, false, false];
        yield 'published social only' => [true, ProjectVisibility::SocialOnly, false, true];
        yield 'draft public' => [false, ProjectVisibility::Public, false, false];
    }

    #[DataProvider('visibilityMatrix')]
    public function testVisibilityRules(bool $published, ProjectVisibility $visibility, bool $listed, bool $social): void
    {
        $project = $this->projectWithImages(1);
        $project->setVisibility($visibility);
        if ($published) {
            $project->publish();
        }

        self::assertSame($listed, $project->isListedPublicly());
        self::assertSame($social, $project->isSocialPublishable());
    }

    public function testImagesAreAppendedInOrderAndFirstIsCover(): void
    {
        $project = $this->projectWithImages(3);
        $images = $project->getImages();

        self::assertSame([0, 1, 2], array_map(static fn (ProjectImage $i): int => $i->getPosition(), $images));
        self::assertSame($images[0], $project->getCoverImage());
    }

    public function testReorderImages(): void
    {
        $project = $this->projectWithImages(3);
        [$a, $b, $c] = $project->getImages();

        $project->reorderImages([$c->getId()->toRfc4122(), $a->getId()->toRfc4122(), $b->getId()->toRfc4122()]);

        self::assertSame([$c, $a, $b], $project->getImages());
        self::assertSame($c, $project->getCoverImage());
    }

    /**
     * @return iterable<string, array{\Closure(list<ProjectImage>): list<string>}>
     */
    public static function invalidOrders(): iterable
    {
        yield 'missing image' => [static fn (array $i): array => [$i[0]->getId()->toRfc4122(), $i[1]->getId()->toRfc4122()]];
        yield 'duplicate image' => [static fn (array $i): array => [$i[0]->getId()->toRfc4122(), $i[0]->getId()->toRfc4122(), $i[1]->getId()->toRfc4122()]];
        yield 'foreign id' => [static fn (array $i): array => [$i[0]->getId()->toRfc4122(), $i[1]->getId()->toRfc4122(), '01890000-0000-7000-8000-000000000000']];
        yield 'garbage' => [static fn (array $i): array => ['a', 'b', 'c']];
    }

    /**
     * @param \Closure(list<ProjectImage>): list<string> $order
     */
    #[DataProvider('invalidOrders')]
    public function testReorderRejectsIncompleteOrForeignIds(\Closure $order): void
    {
        $project = $this->projectWithImages(3);
        $before = $project->getImages();

        try {
            $project->reorderImages($order($before));
            self::fail('Expected CatalogException');
        } catch (CatalogException) {
            self::assertSame($before, $project->getImages());
        }
    }

    public function testRemovingImageRenumbersRemaining(): void
    {
        $project = $this->projectWithImages(3);
        [$a, $b, $c] = $project->getImages();

        $project->removeImage($a);

        self::assertSame([$b, $c], $project->getImages());
        self::assertSame([0, 1], [$b->getPosition(), $c->getPosition()]);
    }

    private function projectWithImages(int $count): Project
    {
        $project = new Project('Робота');
        for ($i = 1; $i <= $count; ++$i) {
            $project->addImage(new ProjectImage($project, "p{$i}.jpg", "originals/aa/p{$i}.jpg", 'image/jpeg', 100, 10, 10));
        }

        return $project;
    }
}
