<?php

declare(strict_types=1);

namespace Artman\BulkImport\Test;

use Artman\BulkImport\Target\ImportDraft;
use Artman\BulkImport\Target\ImportedDraftInterface;
use Artman\BulkImport\Target\ImportFailedException;
use Artman\BulkImport\Target\ImportTargetInterface;
use Artman\TranslatableText\TranslatableText;

/**
 * Records created drafts in memory; a photo whose file name starts with "broken" fails the import.
 */
final class FakeImportTarget implements ImportTargetInterface
{
    /** @var list<ImportDraft> */
    public array $created = [];

    /** @var array<string, TestDraft> */
    private array $byHash = [];

    public function findByPhotoHashes(array $hashes): array
    {
        return array_intersect_key($this->byHash, array_flip($hashes));
    }

    public function createDraft(ImportDraft $draft): ImportedDraftInterface
    {
        foreach ($draft->photos as $photo) {
            if (str_starts_with($photo->filename(), 'broken')) {
                throw new ImportFailedException(new TranslatableText('broken_photo', ['file' => $photo->filename()], 'test'));
            }
        }

        $this->created[] = $draft;
        $entity = new TestDraft($draft->title);
        foreach ($draft->photos as $photo) {
            $this->byHash[$photo->sha256] = $entity;
        }

        return $entity;
    }

    public function draftUrl(ImportedDraftInterface $draft): string
    {
        return 'https://admin.test/drafts/'.$draft->getId();
    }
}
