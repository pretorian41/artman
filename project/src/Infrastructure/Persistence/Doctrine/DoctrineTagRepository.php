<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Doctrine;

use App\Domain\Catalog\Entity\Project;
use App\Domain\Catalog\Entity\Tag;
use App\Domain\Catalog\Enum\ProjectStatus;
use App\Domain\Catalog\Enum\ProjectVisibility;
use App\Domain\Catalog\Repository\TagRepositoryInterface;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\Query\Expr\Join;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Tag>
 */
final class DoctrineTagRepository extends ServiceEntityRepository implements TagRepositoryInterface
{
    use SlugLookupTrait;

    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Tag::class);
    }

    public function findBySlugs(array $slugs): array
    {
        if ([] === $slugs) {
            return [];
        }

        /** @var list<Tag> */
        return $this->createQueryBuilder('t')
            ->where('t.slug IN (:slugs)')
            ->setParameter('slugs', $slugs)
            ->getQuery()
            ->getResult();
    }

    public function findBySlug(string $slug): ?Tag
    {
        return $this->findOneBy(['slug' => $slug]);
    }

    public function findUsedPubliclyWithCounts(): array
    {
        /** @var list<array{0: Tag, projects: int|string}> $rows */
        $rows = $this->createQueryBuilder('t')
            ->select('t', 'COUNT(p.id) AS projects')
            ->innerJoin(Project::class, 'p', Join::ON, 't MEMBER OF p.tags AND p.status = :published AND p.visibility = :public')
            ->groupBy('t.id')
            ->orderBy('t.name', \SortDirection::Ascending)
            ->setParameter('published', ProjectStatus::Published)
            ->setParameter('public', ProjectVisibility::Public)
            ->getQuery()
            ->getResult();

        return array_map(static fn (array $row): array => ['tag' => $row[0], 'projects' => (int) $row['projects']], $rows);
    }

    public function save(Tag $tag): void
    {
        $this->getEntityManager()->persist($tag);
        $this->getEntityManager()->flush();
    }
}
