<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Doctrine;

use App\Domain\User\Entity\AdminUser;
use App\Domain\User\Repository\AdminUserRepositoryInterface;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<AdminUser>
 */
final class DoctrineAdminUserRepository extends ServiceEntityRepository implements AdminUserRepositoryInterface
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, AdminUser::class);
    }

    public function findByEmail(string $email): ?AdminUser
    {
        return $this->findOneBy(['email' => mb_strtolower(trim($email))]);
    }

    public function save(AdminUser $user): void
    {
        $this->getEntityManager()->persist($user);
        $this->getEntityManager()->flush();
    }
}
