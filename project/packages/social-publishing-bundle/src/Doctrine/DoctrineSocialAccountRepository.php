<?php

declare(strict_types=1);

namespace Artman\SocialPublishing\Doctrine;

use Artman\SocialPublishing\Entity\SocialAccount;
use Artman\SocialPublishing\Repository\SocialAccountRepositoryInterface;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<SocialAccount>
 */
final class DoctrineSocialAccountRepository extends ServiceEntityRepository implements SocialAccountRepositoryInterface
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, SocialAccount::class);
    }

    public function findByPlatform(string $platform): ?SocialAccount
    {
        return $this->findOneBy(['platform' => $platform]);
    }

    public function findAll(): array
    {
        return $this->findBy([], ['platform' => 'ASC']);
    }

    public function save(SocialAccount $account): void
    {
        $this->getEntityManager()->persist($account);
        $this->getEntityManager()->flush();
    }

    public function remove(SocialAccount $account): void
    {
        $this->getEntityManager()->remove($account);
        $this->getEntityManager()->flush();
    }
}
