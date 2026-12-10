<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Doctrine;

use App\Domain\Catalog\Entity\Category;
use App\Domain\Catalog\Entity\Project;
use App\Domain\Catalog\Entity\Tag;
use App\Domain\Catalog\Enum\ProjectStatus;
use App\Domain\Catalog\Enum\ProjectVisibility;
use App\Domain\Catalog\Repository\ProjectRepositoryInterface;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\QueryBuilder;
use Doctrine\ORM\Tools\Pagination\Paginator;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

/**
 * @extends ServiceEntityRepository<Project>
 */
final class DoctrineProjectRepository extends ServiceEntityRepository implements ProjectRepositoryInterface
{
    use SlugLookupTrait;

    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Project::class);
    }

    public function findById(Uuid $id): ?Project
    {
        return $this->find($id);
    }

    public function countByStatus(): array
    {
        /** @var list<array{status: ProjectStatus, total: int|string}> $rows */
        $rows = $this->createQueryBuilder('p')
            ->select('p.status AS status, COUNT(p.id) AS total')
            ->groupBy('p.status')
            ->getQuery()
            ->getResult();

        $result = [];
        foreach (ProjectStatus::cases() as $status) {
            $result[$status->value] = 0;
        }
        foreach ($rows as $row) {
            $result[$row['status']->value] = (int) $row['total'];
        }

        return $result;
    }

    public function findListedPublicly(?Category $category, ?Tag $tag, int $offset, int $limit): array
    {
        $qb = $this->listedPubliclyWithImages();

        if (null !== $category) {
            $qb->andWhere('p.category = :category')->setParameter('category', $category->getId(), UuidType::NAME);
        }
        if (null !== $tag) {
            $qb->andWhere(':tag MEMBER OF p.tags')->setParameter('tag', $tag->getId(), UuidType::NAME);
        }

        $qb->setFirstResult($offset)->setMaxResults($limit);
        $paginator = new Paginator($qb, fetchJoinCollection: true);

        /** @var list<Project> $items */
        $items = iterator_to_array($paginator, false);

        return ['items' => $items, 'total' => \count($paginator)];
    }

    public function findFeaturedPublicly(int $limit): array
    {
        $qb = $this->listedPubliclyWithImages();
        $qb->orderBy('p.isFeatured', \SortDirection::Descending)->addOrderBy('p.publishedAt', \SortDirection::Descending)->addOrderBy('p.id', \SortDirection::Descending);
        $qb->setMaxResults($limit);

        /** @var list<Project> */
        return iterator_to_array(new Paginator($qb, fetchJoinCollection: true), false);
    }

    public function findAllListedPublicly(): array
    {
        /** @var list<Project> */
        return $this->createQueryBuilder('p')
            ->where('p.status = :published AND p.visibility = :public')
            ->setParameter('published', ProjectStatus::Published)
            ->setParameter('public', ProjectVisibility::Public)
            ->orderBy('p.publishedAt', \SortDirection::Descending)
            ->getQuery()
            ->getResult();
    }

    public function findViewableBySlug(string $slug): ?Project
    {
        /** @var Project|null */
        return $this->createQueryBuilder('p')
            ->addSelect('c', 'i', 't')
            ->leftJoin('p.category', 'c')
            ->leftJoin('p.images', 'i')
            ->leftJoin('p.tags', 't')
            ->where('p.slug = :slug')
            ->andWhere('p.status = :published')
            ->andWhere('p.visibility IN (:visibilities)')
            ->setParameter('slug', $slug)
            ->setParameter('published', ProjectStatus::Published)
            ->setParameter('visibilities', [ProjectVisibility::Public->value, ProjectVisibility::SocialOnly->value])
            ->getQuery()
            ->getOneOrNullResult();
    }

    public function save(Project $project): void
    {
        $this->getEntityManager()->persist($project);
        $this->getEntityManager()->flush();
    }

    public function countDraftsByWorkYear(): array
    {
        /** @var list<array{year: int|string|null, total: int|string}> $rows */
        $rows = $this->getEntityManager()->getConnection()->fetchAllAssociative(
            'SELECT EXTRACT(YEAR FROM work_date)::int AS year, COUNT(*) AS total FROM project WHERE status = :draft GROUP BY 1 ORDER BY 1 DESC NULLS LAST',
            ['draft' => ProjectStatus::Draft->value],
        );

        $counts = [];
        foreach ($rows as $row) {
            $counts[(int) $row['year']] = (int) $row['total'];
        }

        return $counts;
    }

    public function findDraftsByWorkYear(int $year, int $offset, int $limit): array
    {
        $qb = $this->createQueryBuilder('p')
            ->where('p.status = :draft')
            ->setParameter('draft', ProjectStatus::Draft)
            ->orderBy('p.workDate', \SortDirection::Descending)
            ->addOrderBy('p.createdAt', \SortDirection::Descending)
            ->setFirstResult($offset)
            ->setMaxResults($limit);
        if (0 === $year) {
            $qb->andWhere('p.workDate IS NULL');
        } else {
            $qb->andWhere('p.workDate >= :from AND p.workDate < :to')
                ->setParameter('from', new \DateTimeImmutable(\sprintf('%d-01-01', $year)), Types::DATE_IMMUTABLE)
                ->setParameter('to', new \DateTimeImmutable(\sprintf('%d-01-01', $year + 1)), Types::DATE_IMMUTABLE);
        }

        /** @var list<Project> $projects */
        $projects = $qb->getQuery()->getResult();

        return $projects;
    }

    public function remove(Project $project): void
    {
        $this->getEntityManager()->remove($project);
        $this->getEntityManager()->flush();
    }

    /**
     * The "shown in the portfolio" rule — an SQL mirror of Project::isListedPublicly().
     */
    private function listedPubliclyWithImages(): QueryBuilder
    {
        return $this->createQueryBuilder('p')
            ->addSelect('c', 'i')
            ->leftJoin('p.category', 'c')
            ->leftJoin('p.images', 'i')
            ->where('p.status = :published AND p.visibility = :public')
            ->setParameter('published', ProjectStatus::Published)
            ->setParameter('public', ProjectVisibility::Public)
            ->orderBy('p.publishedAt', \SortDirection::Descending)
            ->addOrderBy('p.id', \SortDirection::Descending);
    }
}
