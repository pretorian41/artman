<?php

declare(strict_types=1);

namespace Artman\ContentPages\Doctrine;

use Artman\ContentPages\Entity\Page;
use Artman\ContentPages\Repository\PageRepositoryInterface;
use Doctrine\ORM\EntityManagerInterface;

final readonly class DoctrinePageRepository implements PageRepositoryInterface
{
    public function __construct(
        private EntityManagerInterface $entityManager,
    ) {
    }

    public function findByKey(string $key): ?Page
    {
        // Translations are always read with the page: one query instead of two.
        return $this->entityManager->createQueryBuilder()
            ->select('p', 't')
            ->from(Page::class, 'p')
            ->leftJoin('p.translations', 't')
            ->where('p.key = :key')
            ->setParameter('key', $key)
            ->getQuery()
            ->getOneOrNullResult();
    }

    public function save(Page $page): void
    {
        $this->entityManager->persist($page);
        $this->entityManager->flush();
    }
}
