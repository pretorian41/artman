<?php

declare(strict_types=1);

namespace Artman\BulkImport\Doctrine;

use Artman\BulkImport\Entity\WorkImport;
use Artman\BulkImport\Enum\WorkImportStatus;
use Artman\BulkImport\Repository\WorkImportRepositoryInterface;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

/**
 * @extends ServiceEntityRepository<WorkImport>
 */
final class DoctrineWorkImportRepository extends ServiceEntityRepository implements WorkImportRepositoryInterface
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, WorkImport::class);
    }

    public function findById(Uuid $id): ?WorkImport
    {
        return $this->find($id);
    }

    public function findByExternalId(string $externalId): ?WorkImport
    {
        return $this->findOneBy(['externalId' => $externalId]);
    }

    public function claim(Uuid $id): ?WorkImport
    {
        $em = $this->getEntityManager();
        $table = $em->getClassMetadata(WorkImport::class)->getTableName();
        $claimed = $em->getConnection()->executeStatement(
            "UPDATE {$table} SET status = :processing WHERE id = :id AND status = :queued",
            ['processing' => WorkImportStatus::Processing->value, 'queued' => WorkImportStatus::Queued->value, 'id' => $id],
            ['id' => UuidType::NAME],
        );
        if (1 !== $claimed) {
            return null;
        }

        $import = $em->find(WorkImport::class, $id) ?? throw new \LogicException('Claimed import disappeared.');
        $em->refresh($import);

        return $import;
    }

    public function countByStatus(): array
    {
        $counts = array_fill_keys(array_map(static fn (WorkImportStatus $s): string => $s->value, WorkImportStatus::cases()), 0);
        /** @var list<array{status: WorkImportStatus, total: int|string}> $rows */
        $rows = $this->createQueryBuilder('i')->select('i.status AS status, COUNT(i.id) AS total')->groupBy('i.status')->getQuery()->getResult();
        foreach ($rows as $row) {
            $counts[$row['status']->value] = (int) $row['total'];
        }

        return $counts;
    }

    public function save(WorkImport $import): void
    {
        $this->getEntityManager()->persist($import);
        $this->getEntityManager()->flush();
    }
}
