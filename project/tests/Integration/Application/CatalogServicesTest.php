<?php

declare(strict_types=1);

namespace App\Tests\Integration\Application;

use App\Application\Catalog\ProjectService;
use App\Application\Catalog\TagService;
use App\Domain\Catalog\Entity\Project;
use App\Domain\Catalog\Entity\Tag;
use App\Domain\Catalog\Enum\ProjectStatus;
use App\Domain\Catalog\Repository\ProjectRepositoryInterface;
use App\Tests\Support\IntegrationTestCase;

final class CatalogServicesTest extends IntegrationTestCase
{
    public function testSaveGeneratesUniqueSlugAgainstExistingProjects(): void
    {
        self::loadOrm(['Catalog/catalog.yaml']);
        $service = self::getService(ProjectService::class);

        $first = new Project('Test sunflowers');
        $service->save($first);
        $second = new Project('Test sunflowers');
        $service->save($second);

        // "test-sunflowers" is already taken by a fixture.
        self::assertSame('test-sunflowers-2', $first->getSlug());
        self::assertSame('test-sunflowers-3', $second->getSlug());
    }

    public function testSaveKeepsManuallyEnteredSlug(): void
    {
        $project = new Project('Будь-що');
        $project->setSlug('my-custom-slug');

        self::getService(ProjectService::class)->save($project);

        self::assertSame('my-custom-slug', $project->getSlug());
    }

    public function testTagResolveReusesExistingAndDeduplicates(): void
    {
        $fixtures = self::loadOrm(['Catalog/catalog.yaml']);
        /** @var Tag $acrylic */
        $acrylic = $fixtures['tag_acrylic'];

        $tags = self::getService(TagService::class)->resolve(['  акрил ', 'Акрил', 'Нова  техніка', '', ' , ']);

        self::assertCount(2, $tags);
        self::assertTrue($tags[0]->getId()->equals($acrylic->getId()), 'existing tag is reused');
        self::assertSame('Нова техніка', $tags[1]->getName());
        self::assertSame('nova-tekhnika', $tags[1]->getSlug());
    }

    public function testNewTagsArePersistedWithProject(): void
    {
        $service = self::getService(ProjectService::class);
        $project = new Project('З новими тегами');
        foreach (self::getService(TagService::class)->resolve(['Пастель', 'Ескіз']) as $tag) {
            $project->addTag($tag);
        }

        $service->save($project);
        self::getEntityManager()->clear();

        $reloaded = self::getService(ProjectRepositoryInterface::class)->findById($project->getId());
        self::assertNotNull($reloaded);
        self::assertSame(['Ескіз', 'Пастель'], array_map('strval', $reloaded->getTags()));
    }

    public function testPublishPersistsStatusAndImagesLoadInGalleryOrder(): void
    {
        $fixtures = self::loadOrm(['Catalog/catalog.yaml']);
        /** @var Project $fixture */
        $fixture = $fixtures['project_with_images'];
        $repository = self::getService(ProjectRepositoryInterface::class);

        $project = $repository->findById($fixture->getId());
        self::assertNotNull($project);
        self::assertSame(['photo-1.jpg', 'photo-2.jpg', 'photo-3.jpg'], array_map(static fn ($i) => $i->getOriginalFilename(), $project->getImages()));

        self::getService(ProjectService::class)->publish($project);
        self::getEntityManager()->clear();

        $reloaded = $repository->findById($fixture->getId());
        self::assertNotNull($reloaded);
        self::assertSame(ProjectStatus::Published, $reloaded->getStatus());
        self::assertNotNull($reloaded->getPublishedAt());
    }

    public function testCountByStatus(): void
    {
        self::loadOrm(['Catalog/catalog.yaml']);
        $repository = self::getService(ProjectRepositoryInterface::class);

        self::assertSame(['DRAFT' => 2, 'PUBLISHED' => 0, 'ARCHIVED' => 0], $repository->countByStatus());
    }
}
