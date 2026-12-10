<?php

declare(strict_types=1);

namespace App\Application\Catalog;

use App\Application\Media\MediaStorageInterface;
use App\Domain\Catalog\Entity\Project;
use App\Domain\Catalog\Exception\CatalogException;
use App\Domain\Catalog\Repository\ProjectRepositoryInterface;
use Artman\SocialPublishing\Event\PublishableSubjectSaved;
use Artman\SocialPublishing\Service\ChannelSelection;
use Artman\SocialPublishing\Service\SyncReport;
use Psr\EventDispatcher\EventDispatcherInterface;
use Psr\Log\LoggerInterface;

/**
 * Project management use cases. Called the same way from EasyAdmin, Twig, the API or the console.
 *
 * After every project change PublishableSubjectSaved is dispatched: the social bundle creates,
 * updates or cancels publications according to the project's channel settings.
 */
final readonly class ProjectService
{
    public function __construct(
        private ProjectRepositoryInterface $projects,
        private SlugGenerator $slugGenerator,
        private MediaStorageInterface $storage,
        private LoggerInterface $logger,
        private EventDispatcherInterface $events,
    ) {
    }

    /**
     * @param ?ChannelSelection $social selection in the form's "Social networks" tab (null — channels unchanged)
     */
    public function save(Project $project, ?ChannelSelection $social = null): SyncReport
    {
        if ('' === $project->getSlug()) {
            $project->setSlug($this->slugGenerator->unique(
                $project->getTitle(),
                fn (string $slug): bool => $this->projects->slugExists($slug, $project->getId()),
                'project',
            ));
        }

        $this->projects->save($project);

        return $this->changed($project, $social);
    }

    /**
     * A published project with enabled channels goes to social networks.
     *
     * @throws CatalogException
     */
    public function publish(Project $project): SyncReport
    {
        $project->publish();
        $this->projects->save($project);

        return $this->changed($project);
    }

    /**
     * @throws CatalogException
     */
    public function archive(Project $project): void
    {
        $project->archive();
        $this->projects->save($project);
        $this->changed($project);
    }

    public function moveToDraft(Project $project): void
    {
        $project->moveToDraft();
        $this->projects->save($project);
        $this->changed($project);
    }

    /**
     * @param list<string> $imageIds
     *
     * @throws CatalogException
     */
    public function reorderImages(Project $project, array $imageIds): void
    {
        $project->reorderImages($imageIds);
        $this->projects->save($project);
        $this->changed($project);
    }

    public function delete(Project $project): void
    {
        $paths = [];
        foreach ($project->getImages() as $image) {
            array_push($paths, ...$image->getStoredPaths());
        }

        $this->projects->remove($project);

        // Files are deleted only after successful deletion from the DB.
        foreach ($paths as $path) {
            try {
                $this->storage->delete($path);
            } catch (\Throwable $e) {
                $this->logger->warning('Failed to delete media file', ['path' => $path, 'exception' => $e]);
            }
        }
    }

    /** Notify the social bundle about a project change. */
    public function changed(Project $project, ?ChannelSelection $social = null): SyncReport
    {
        $event = $this->events->dispatch(new PublishableSubjectSaved($project, $social));
        \assert($event instanceof PublishableSubjectSaved);

        return $event->report ?? new SyncReport();
    }
}
