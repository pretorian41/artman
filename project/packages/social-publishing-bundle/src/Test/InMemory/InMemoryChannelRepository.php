<?php

declare(strict_types=1);

namespace Artman\SocialPublishing\Test\InMemory;

use Artman\SocialPublishing\Entity\SocialChannel;
use Artman\SocialPublishing\Repository\SocialChannelRepositoryInterface;
use Artman\SocialPublishing\Subject\PublishableSubjectInterface;

final class InMemoryChannelRepository implements SocialChannelRepositoryInterface
{
    /** @var array<string, SocialChannel> */
    public array $items = [];

    public function findBySubject(PublishableSubjectInterface $subject): array
    {
        $channels = [];
        foreach ($this->items as $channel) {
            if ($channel->getSubject() === $subject) {
                $channels[$channel->getPlatform()] = $channel;
            }
        }

        return $channels;
    }

    public function save(SocialChannel $channel): void
    {
        $this->items[$channel->getId()->toRfc4122()] = $channel;
    }
}
