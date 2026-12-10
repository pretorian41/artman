<?php

declare(strict_types=1);

namespace App\Domain\Catalog\Enum;

enum ProjectStatus: string
{
    case Draft = 'DRAFT';
    case Published = 'PUBLISHED';
    case Archived = 'ARCHIVED';
}
