<?php

declare(strict_types=1);

namespace App\Presentation\Twig;

use App\Application\Catalog\PublicCatalog;
use App\Application\Catalog\View\CategoryView;
use App\Application\Catalog\View\ProjectCard;
use App\Application\Locale\SupportedLocale;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\RequestStack;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/**
 * Suggestions on the 404 page. A DB error must not break the error page itself.
 */
final class ErrorPageExtension extends AbstractExtension
{
    public function __construct(
        private readonly PublicCatalog $catalog,
        private readonly RequestStack $requests,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function getFunctions(): array
    {
        return [
            new TwigFunction('error_suggestions', $this->suggestions(...)),
        ];
    }

    /**
     * @return array{categories: list<CategoryView>, latest: list<ProjectCard>}
     */
    public function suggestions(): array
    {
        $locale = SupportedLocale::tryFrom((string) $this->requests->getCurrentRequest()?->getLocale()) ?? SupportedLocale::default();

        try {
            return [
                'categories' => $this->catalog->categories($locale),
                'latest' => $this->catalog->portfolio($locale, 1, perPage: 3)->projects->items ?? [],
            ];
        } catch (\Throwable $e) {
            $this->logger->warning('Could not load 404 suggestions', ['exception' => $e]);

            return ['categories' => [], 'latest' => []];
        }
    }
}
