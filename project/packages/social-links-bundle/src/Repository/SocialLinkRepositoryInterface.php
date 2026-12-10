<?php

declare(strict_types=1);

namespace Artman\SocialLinks\Repository;

use Artman\SocialLinks\Entity\SocialLink;

interface SocialLinkRepositoryInterface
{
    /**
     * @return list<SocialLink> by position
     */
    public function findAllOrdered(): array;

    public function save(SocialLink ...$links): void;

    public function remove(SocialLink $link): void;
}
