<?php

declare(strict_types=1);

namespace App\Application\Media;

use App\Application\Catalog\ProjectService;
use App\Domain\Catalog\Entity\ProjectImage;
use App\Domain\Catalog\Repository\ProjectRepositoryInterface;
use Psr\Log\LoggerInterface;

final readonly class ProjectImageService
{
    public function __construct(
        private ProjectRepositoryInterface $projects,
        private MediaStorageInterface $storage,
        private LoggerInterface $logger,
        private ProjectService $projectService,
    ) {
    }

    public function updateAltText(ProjectImage $image, ?string $altText, ?string $altTextEn = null): void
    {
        $image->setAltText(null === $altText ? null : mb_substr($altText, 0, 255));
        $image->setAltTextEn(null === $altTextEn ? null : mb_substr($altTextEn, 0, 255));
        $this->projects->save($image->getProject());
    }

    public function delete(ProjectImage $image): void
    {
        $project = $image->getProject();
        $paths = $image->getStoredPaths();

        $project->removeImage($image);
        $this->projects->save($project);
        $this->projectService->changed($project);

        foreach ($paths as $path) {
            try {
                $this->storage->delete($path);
            } catch (\Throwable $e) {
                $this->logger->warning('Failed to delete media file', ['path' => $path, 'exception' => $e]);
            }
        }
    }
}
