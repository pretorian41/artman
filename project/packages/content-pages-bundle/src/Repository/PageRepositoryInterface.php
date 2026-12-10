<?php

declare(strict_types=1);

namespace Artman\ContentPages\Repository;

use Artman\ContentPages\Entity\Page;

interface PageRepositoryInterface
{
    public function findByKey(string $key): ?Page;

    public function save(Page $page): void;
}
