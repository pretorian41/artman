<?php

declare(strict_types=1);

namespace App\Presentation\Http\Api\V1\Request;

use App\Application\Locale\SupportedLocale;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * GET /api/v1/featured-projects?limit=&locale=.
 */
final readonly class FeaturedQuery
{
    public const int MAX_LIMIT = 24;

    public function __construct(
        #[Assert\Range(min: 1, max: self::MAX_LIMIT)]
        public int $limit = 6,
        #[Assert\Choice(choices: ['uk', 'en'], message: 'api.locale.invalid')]
        public string $locale = SupportedLocale::DEFAULT,
    ) {
    }

    public function supportedLocale(): SupportedLocale
    {
        return SupportedLocale::from($this->locale);
    }
}
