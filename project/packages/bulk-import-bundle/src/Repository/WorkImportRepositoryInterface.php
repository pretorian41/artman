<?php

declare(strict_types=1);

namespace Artman\BulkImport\Repository;

use Artman\BulkImport\Entity\WorkImport;
use Symfony\Component\Uid\Uuid;

interface WorkImportRepositoryInterface
{
    public function findById(Uuid $id): ?WorkImport;

    public function findByExternalId(string $externalId): ?WorkImport;

    /**
     * Atomically takes a QUEUED import (UPDATE … WHERE status = 'QUEUED'): a redelivered message does nothing.
     */
    public function claim(Uuid $id): ?WorkImport;

    /**
     * @return array<string, int> count per WorkImportStatus value
     */
    public function countByStatus(): array;

    public function save(WorkImport $import): void;
}
