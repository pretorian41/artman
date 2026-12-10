<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Doctrine;

use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

/**
 * @phpstan-require-extends \Doctrine\ORM\EntityRepository
 */
trait SlugLookupTrait
{
    public function slugExists(string $slug, ?Uuid $exceptId = null): bool
    {
        $qb = $this->createQueryBuilder('e')
            ->select('1')
            ->where('e.slug = :slug')
            ->setParameter('slug', $slug)
            ->setMaxResults(1);

        if (null !== $exceptId) {
            $qb->andWhere('e.id <> :id')->setParameter('id', $exceptId, UuidType::NAME);
        }

        return null !== $qb->getQuery()->getOneOrNullResult();
    }
}
