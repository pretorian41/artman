<?php

declare(strict_types=1);

namespace Artman\SocialLinks\Doctrine;

use Artman\SocialLinks\Entity\SocialLink;
use Artman\SocialLinks\Repository\SocialLinkRepositoryInterface;
use Doctrine\ORM\EntityManagerInterface;

final readonly class DoctrineSocialLinkRepository implements SocialLinkRepositoryInterface
{
    public function __construct(
        private EntityManagerInterface $entityManager,
    ) {
    }

    public function findAllOrdered(): array
    {
        /** @var list<SocialLink> */
        return $this->entityManager->getRepository(SocialLink::class)->findBy([], ['position' => 'ASC', 'id' => 'ASC']);
    }

    public function save(SocialLink ...$links): void
    {
        foreach ($links as $link) {
            $this->entityManager->persist($link);
        }
        $this->entityManager->flush();
    }

    public function remove(SocialLink $link): void
    {
        $this->entityManager->remove($link);
        $this->entityManager->flush();
    }
}
