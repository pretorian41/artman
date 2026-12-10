<?php

declare(strict_types=1);

namespace Artman\SocialPublishing\Doctrine;

use Artman\SocialPublishing\Entity\Publication;
use Artman\SocialPublishing\Enum\PublicationStatus;
use Artman\SocialPublishing\Repository\PublicationRepositoryInterface;
use Artman\SocialPublishing\Subject\PublishableSubjectInterface;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\Query\ForUpdate\ConflictResolutionMode;
use Doctrine\DBAL\Types\Types;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Bridge\Doctrine\Types\UuidType;

use function Symfony\Component\Clock\now;

use Symfony\Component\Uid\Uuid;

/**
 * @extends ServiceEntityRepository<Publication>
 */
final class DoctrinePublicationRepository extends ServiceEntityRepository implements PublicationRepositoryInterface
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Publication::class);
    }

    public function findById(Uuid $id): ?Publication
    {
        return $this->find($id);
    }

    public function findBySubject(PublishableSubjectInterface $subject): array
    {
        return $this->findBy(['subject' => $subject], ['createdAt' => 'DESC']);
    }

    public function findCurrent(PublishableSubjectInterface $subject, string $platform): array
    {
        /** @var list<Publication> $publications */
        $publications = $this->createQueryBuilder('p')
            ->where('p.subject = :subject')
            ->andWhere('p.platform = :platform')
            ->andWhere('p.status <> :cancelled')
            ->andWhere('p.variant NOT LIKE :legacy')
            ->setParameter('subject', $subject->getId(), UuidType::NAME)
            ->setParameter('platform', $platform)
            ->setParameter('cancelled', PublicationStatus::Cancelled)
            ->setParameter('legacy', self::LEGACY_VARIANT_PREFIX.'%')
            ->getQuery()
            ->getResult();

        $byVariant = [];
        foreach ($publications as $publication) {
            $byVariant[$publication->getVariant()] = $publication;
        }

        return $byVariant;
    }

    public function claimForProcessing(Uuid $id): ?Publication
    {
        $em = $this->getEntityManager();
        $metadata = $em->getClassMetadata(Publication::class);
        $now = now();

        // A single atomic UPDATE: of two workers only the first changes the row, the second gets 0.
        $claimed = $em->getConnection()->executeStatement(
            \sprintf(
                'UPDATE %s SET %s = :processing, %s = :now, %s = :now WHERE %s = :id AND %s = :pending',
                $metadata->getTableName(),
                $metadata->getColumnName('status'),
                $metadata->getColumnName('processingStartedAt'),
                $metadata->getColumnName('updatedAt'),
                $metadata->getColumnName('id'),
                $metadata->getColumnName('status'),
            ),
            ['processing' => PublicationStatus::Processing->value, 'pending' => PublicationStatus::Pending->value, 'now' => $now, 'id' => $id],
            ['now' => Types::DATETIMETZ_IMMUTABLE, 'id' => UuidType::NAME],
        );
        if (1 !== $claimed) {
            return null;
        }

        $publication = $em->find(Publication::class, $id) ?? throw new \LogicException('Claimed publication disappeared.');
        $em->refresh($publication);

        return $publication;
    }

    public function enqueueDue(\DateTimeImmutable $now, callable $enqueue, int $limit = 50): int
    {
        $em = $this->getEntityManager();
        $metadata = $em->getClassMetadata(Publication::class);

        return $em->wrapInTransaction(static function () use ($em, $metadata, $now, $enqueue, $limit): int {
            $ids = $em->getConnection()->createQueryBuilder()
                ->select($metadata->getColumnName('id'))
                ->from($metadata->getTableName())
                ->where($metadata->getColumnName('status').' = :status')
                ->andWhere($metadata->getColumnName('scheduledAt').' <= :now')
                ->orderBy($metadata->getColumnName('scheduledAt'))
                ->setMaxResults($limit)
                ->forUpdate(ConflictResolutionMode::SKIP_LOCKED)
                ->setParameter('status', PublicationStatus::Scheduled->value)
                ->setParameter('now', $now, Types::DATETIMETZ_IMMUTABLE)
                ->executeQuery()
                ->fetchFirstColumn();

            foreach ($ids as $id) {
                $publication = $em->find(Publication::class, Uuid::fromString((string) $id));
                if (null === $publication) {
                    continue;
                }
                $em->refresh($publication);
                // The Doctrine transport writes to the same database — messages are committed together with the status.
                $enqueue($publication);
            }
            $em->flush();

            return \count($ids);
        });
    }

    public function findStuckProcessing(\DateTimeImmutable $startedBefore): array
    {
        /** @var list<Publication> */
        return $this->createQueryBuilder('p')
            ->where('p.status = :status')
            ->andWhere('p.processingStartedAt < :before')
            ->setParameter('status', PublicationStatus::Processing)
            ->setParameter('before', $startedBefore, Types::DATETIMETZ_IMMUTABLE)
            ->getQuery()
            ->getResult();
    }

    public function countOverdueScheduled(\DateTimeImmutable $before): int
    {
        return (int) $this->createQueryBuilder('p')
            ->select('COUNT(p.id)')
            ->where('p.status = :status')
            ->andWhere('p.scheduledAt < :before')
            ->setParameter('status', PublicationStatus::Scheduled)
            ->setParameter('before', $before, Types::DATETIMETZ_IMMUTABLE)
            ->getQuery()
            ->getSingleScalarResult();
    }

    public function countByStatus(): array
    {
        $counts = array_fill_keys(array_map(static fn (PublicationStatus $s): string => $s->value, PublicationStatus::cases()), 0);

        /** @var list<array{status: PublicationStatus, total: int|string}> $rows */
        $rows = $this->createQueryBuilder('p')
            ->select('p.status AS status, COUNT(p.id) AS total')
            ->groupBy('p.status')
            ->getQuery()
            ->getResult();

        foreach ($rows as $row) {
            $counts[$row['status']->value] = (int) $row['total'];
        }

        return $counts;
    }

    public function save(Publication $publication): void
    {
        $this->getEntityManager()->persist($publication);
        $this->getEntityManager()->flush();
    }
}
