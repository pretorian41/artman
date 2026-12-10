<?php

declare(strict_types=1);

namespace Artman\BulkImport\Target;

/**
 * Implemented by the application: where imported works go.
 */
interface ImportTargetInterface
{
    /**
     * Photos that are already in the application.
     *
     * @param list<string> $hashes SHA-256 of files
     *
     * @return array<string, ImportedDraftInterface> hash => the work that has this photo
     */
    public function findByPhotoHashes(array $hashes): array;

    /**
     * Creates an unpublished draft with all photos — all or nothing: if a photo cannot be stored, nothing remains.
     *
     * @throws ImportFailedException
     */
    public function createDraft(ImportDraft $draft): ImportedDraftInterface;

    /** Where the administrator reviews the draft (absolute URL), if there is such a page. */
    public function draftUrl(ImportedDraftInterface $draft): ?string;
}
