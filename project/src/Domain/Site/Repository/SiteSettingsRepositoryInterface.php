<?php

declare(strict_types=1);

namespace App\Domain\Site\Repository;

use App\Domain\Site\Entity\SiteSettings;

interface SiteSettingsRepositoryInterface
{
    public function findCurrent(): ?SiteSettings;

    public function save(SiteSettings $settings): void;
}
