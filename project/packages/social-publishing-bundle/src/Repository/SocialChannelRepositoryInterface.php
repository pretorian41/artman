<?php

declare(strict_types=1);

namespace Artman\SocialPublishing\Repository;

use Artman\SocialPublishing\Entity\SocialChannel;
use Artman\SocialPublishing\Subject\PublishableSubjectInterface;

interface SocialChannelRepositoryInterface
{
    /**
     * @return array<string, SocialChannel> key — platform
     */
    public function findBySubject(PublishableSubjectInterface $subject): array;

    public function save(SocialChannel $channel): void;
}
