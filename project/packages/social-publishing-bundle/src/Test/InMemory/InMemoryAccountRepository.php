<?php

declare(strict_types=1);

namespace Artman\SocialPublishing\Test\InMemory;

use Artman\SocialPublishing\Entity\SocialAccount;
use Artman\SocialPublishing\Repository\SocialAccountRepositoryInterface;

final class InMemoryAccountRepository implements SocialAccountRepositoryInterface
{
    /** @var array<string, SocialAccount> */
    public array $items = [];

    public function findByPlatform(string $platform): ?SocialAccount
    {
        return $this->items[$platform] ?? null;
    }

    public function findAll(): array
    {
        return array_values($this->items);
    }

    public function save(SocialAccount $account): void
    {
        $this->items[$account->getPlatform()] = $account;
    }

    public function remove(SocialAccount $account): void
    {
        unset($this->items[$account->getPlatform()]);
    }
}
