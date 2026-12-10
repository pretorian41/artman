<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Doctrine;

use App\Domain\Site\Entity\SiteSettings;
use App\Domain\Site\Repository\SiteSettingsRepositoryInterface;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<SiteSettings>
 */
final class DoctrineSiteSettingsRepository extends ServiceEntityRepository implements SiteSettingsRepositoryInterface
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, SiteSettings::class);
    }

    public function findCurrent(): ?SiteSettings
    {
        return $this->findOneBy([], ['id' => 'ASC']);
    }

    public function save(SiteSettings $settings): void
    {
        $this->getEntityManager()->persist($settings);
        $this->getEntityManager()->flush();
    }
}
