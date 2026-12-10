<?php

declare(strict_types=1);

namespace App\Application\Import;

use App\Application\Catalog\ProjectService;
use App\Application\Catalog\TagService;
use App\Application\Media\InvalidImageException;
use App\Application\Media\ProjectImageUploader;
use App\Domain\Catalog\Entity\Project;
use App\Domain\Catalog\Repository\ProjectImageRepositoryInterface;
use Artman\BulkImport\Target\ImportDraft;
use Artman\BulkImport\Target\ImportedDraftInterface;
use Artman\BulkImport\Target\ImportFailedException;
use Artman\BulkImport\Target\ImportTargetInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Imported works become draft portfolio projects: title, description, tags, work date and photos (the first is
 * the cover). Photos go through the usual upload pipeline (validation, copy into storage, thumbnails and WebP).
 */
final readonly class ProjectImportTarget implements ImportTargetInterface
{
    public function __construct(
        private ProjectService $projects,
        private TagService $tags,
        private ProjectImageUploader $uploader,
        private ProjectImageRepositoryInterface $images,
        private UrlGeneratorInterface $urls,
    ) {
    }

    public function findByPhotoHashes(array $hashes): array
    {
        return array_map(static fn ($image): Project => $image->getProject(), $this->images->findBySha256($hashes));
    }

    public function createDraft(ImportDraft $draft): ImportedDraftInterface
    {
        $project = new Project($draft->title);
        $project->setDescription($draft->description);
        foreach ($this->tags->resolve($draft->tags) as $tag) {
            $project->addTag($tag);
        }
        if (null !== $draft->date) {
            $project->assignWorkDate($draft->date->date, $draft->date->precision, $draft->date->source);
        }
        $this->projects->save($project);

        try {
            foreach ($draft->photos as $photo) {
                $this->uploader->upload($project, $photo->file, $photo->filename());
            }
        } catch (InvalidImageException $e) {
            // All or nothing: a work with some of its photos missing would be misleading.
            $this->projects->delete($project);

            throw new ImportFailedException($e->text, $e);
        } catch (\Throwable $e) {
            $this->projects->delete($project);

            throw $e;
        }

        return $project;
    }

    public function draftUrl(ImportedDraftInterface $draft): string
    {
        return $this->urls->generate('admin_project_edit', ['entityId' => $draft->getId()], UrlGeneratorInterface::ABSOLUTE_URL);
    }
}
