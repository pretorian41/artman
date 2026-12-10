<?php

declare(strict_types=1);

namespace App\Domain\Catalog\Enum;

enum ProjectVisibility: string
{
    /** Available on the site and may be published to social networks. */
    case Public = 'PUBLIC';

    /** Available to the administrator only. */
    case Private = 'PRIVATE';

    /** Not shown in the portfolio, but may be published to social networks. */
    case SocialOnly = 'SOCIAL_ONLY';
}
