<?php

declare(strict_types=1);

namespace Artman\SocialPublishing\Doctrine;

use Artman\SocialPublishing\Entity\SocialChannel;
use Artman\SocialPublishing\Repository\SocialChannelRepositoryInterface;
use Artman\SocialPublishing\Subject\PublishableSubjectInterface;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<SocialChannel>
 */
final class DoctrineSocialChannelRepository extends ServiceEntityRepository implements SocialChannelRepositoryInterface
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, SocialChannel::class);
    }

    public function findBySubject(PublishableSubjectInterface $subject): array
    {
        $channels = [];
        foreach ($this->findBy(['subject' => $subject]) as $channel) {
            $channels[$channel->getPlatform()] = $channel;
        }

        return $channels;
    }

    public function save(SocialChannel $channel): void
    {
        $this->getEntityManager()->persist($channel);
        $this->getEntityManager()->flush();
    }
}
