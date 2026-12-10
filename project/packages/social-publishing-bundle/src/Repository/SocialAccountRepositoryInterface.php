<?php

declare(strict_types=1);

namespace Artman\SocialPublishing\Repository;

use Artman\SocialPublishing\Entity\SocialAccount;

interface SocialAccountRepositoryInterface
{
    public function findByPlatform(string $platform): ?SocialAccount;

    /**
     * @return list<SocialAccount>
     */
    public function findAll(): array;

    public function save(SocialAccount $account): void;

    public function remove(SocialAccount $account): void;
}
