<?php

declare(strict_types=1);

namespace App\Presentation\Http\Api\V1\Request;

use App\Application\Catalog\PublicCatalog;
use App\Application\Locale\SupportedLocale;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * GET /api/v1/projects?page=&perPage=&category=&tag=&locale=.
 */
final readonly class ProjectListQuery
{
    public const string SLUG_PATTERN = '/^[a-z0-9]+(?:-[a-z0-9]+)*$/';

    public function __construct(
        #[Assert\Positive]
        public int $page = 1,
        #[Assert\Range(min: 1, max: PublicCatalog::MAX_PAGE_SIZE)]
        public int $perPage = PublicCatalog::PAGE_SIZE,
        #[Assert\Regex(pattern: self::SLUG_PATTERN, message: 'api.category.invalid')]
        public ?string $category = null,
        #[Assert\Regex(pattern: self::SLUG_PATTERN, message: 'api.tag.invalid')]
        public ?string $tag = null,
        #[Assert\Choice(choices: ['uk', 'en'], message: 'api.locale.invalid')]
        public string $locale = SupportedLocale::DEFAULT,
    ) {
    }

    public function supportedLocale(): SupportedLocale
    {
        return SupportedLocale::from($this->locale);
    }
}
