<?php

declare(strict_types=1);

namespace Artman\BulkImport\Test;

use Artman\BulkImport\Entity\WorkImport;
use Artman\BulkImport\Enum\WorkImportStatus;
use Artman\BulkImport\Repository\WorkImportRepositoryInterface;
use Symfony\Component\Uid\Uuid;

/**
 * For the bundle's tests; the Doctrine implementation (atomic claim on PostgreSQL) is tested by the application.
 */
final class InMemoryWorkImportRepository implements WorkImportRepositoryInterface
{
    /** @var array<string, WorkImport> */
    public array $items = [];

    public function findById(Uuid $id): ?WorkImport
    {
        return $this->items[$id->toRfc4122()] ?? null;
    }

    public function findByExternalId(string $externalId): ?WorkImport
    {
        foreach ($this->items as $import) {
            if ($import->getExternalId() === $externalId) {
                return $import;
            }
        }

        return null;
    }

    public function claim(Uuid $id): ?WorkImport
    {
        $import = $this->findById($id);
        if (null === $import || WorkImportStatus::Queued !== $import->getStatus()) {
            return null;
        }
        // The Doctrine repository does this with an UPDATE; here the private status is set directly.
        new \ReflectionProperty(WorkImport::class, 'status')->setValue($import, WorkImportStatus::Processing);

        return $import;
    }

    public function countByStatus(): array
    {
        $counts = array_fill_keys(array_map(static fn (WorkImportStatus $s): string => $s->value, WorkImportStatus::cases()), 0);
        foreach ($this->items as $import) {
            ++$counts[$import->getStatus()->value];
        }

        return $counts;
    }

    public function save(WorkImport $import): void
    {
        $this->items[$import->getId()->toRfc4122()] = $import;
    }
}
