<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Doctrine;

use App\Domain\Catalog\Entity\ProjectImage;
use App\Domain\Catalog\Repository\ProjectImageRepositoryInterface;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Component\Uid\Uuid;

/**
 * @extends ServiceEntityRepository<ProjectImage>
 */
final class DoctrineProjectImageRepository extends ServiceEntityRepository implements ProjectImageRepositoryInterface
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, ProjectImage::class);
    }

    public function findById(Uuid $id): ?ProjectImage
    {
        return $this->find($id);
    }

    public function countUnprocessed(): int
    {
        return (int) $this->createQueryBuilder('i')
            ->select('COUNT(i.id)')
            ->where('i.optimizedPath IS NULL OR i.thumbnailPath IS NULL')
            ->getQuery()
            ->getSingleScalarResult();
    }

    public function findBySha256(array $hashes): array
    {
        if ([] === $hashes) {
            return [];
        }

        $found = [];
        foreach ($this->findBy(['sha256' => $hashes]) as $image) {
            $found[(string) $image->getSha256()] ??= $image;
        }

        return $found;
    }

    public function findIdsWithoutVariants(): array
    {
        /** @var list<string> */
        return $this->getEntityManager()->getConnection()->fetchFirstColumn(
            "SELECT id FROM project_image WHERE optimized_path IS NOT NULL AND variants::text IN ('{}', '[]') ORDER BY created_at",
        );
    }

    public function save(ProjectImage $image): void
    {
        $this->getEntityManager()->persist($image);
        $this->getEntityManager()->flush();
    }
}
