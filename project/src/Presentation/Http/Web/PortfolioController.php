<?php

declare(strict_types=1);

namespace App\Presentation\Http\Web;

use App\Application\Catalog\PublicCatalog;
use App\Application\Locale\SupportedLocale;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\Routing\Attribute\Route;

final class PortfolioController extends AbstractController
{
    private const string SLUG = '[a-z0-9]+(?:-[a-z0-9]+)*';

    public function __construct(
        private readonly PublicCatalog $catalog,
    ) {
    }

    #[Route('/portfolio', name: 'portfolio', methods: ['GET'])]
    public function index(SupportedLocale $locale, #[MapQueryParameter(options: ['min_range' => 1])] int $page = 1): Response
    {
        return $this->listing($locale, $page);
    }

    #[Route('/portfolio/category/{slug}', name: 'portfolio_category', requirements: ['slug' => self::SLUG], methods: ['GET'])]
    public function category(SupportedLocale $locale, string $slug, #[MapQueryParameter(options: ['min_range' => 1])] int $page = 1): Response
    {
        return $this->listing($locale, $page, categorySlug: $slug);
    }

    #[Route('/portfolio/tag/{slug}', name: 'portfolio_tag', requirements: ['slug' => self::SLUG], methods: ['GET'])]
    public function tag(SupportedLocale $locale, string $slug, #[MapQueryParameter(options: ['min_range' => 1])] int $page = 1): Response
    {
        return $this->listing($locale, $page, tagSlug: $slug);
    }

    private function listing(SupportedLocale $locale, int $page, ?string $categorySlug = null, ?string $tagSlug = null): Response
    {
        $listing = $this->catalog->portfolio($locale, $page, $categorySlug, $tagSlug);

        if (null === $listing || ($page > 1 && $page > $listing->projects->pageCount())) {
            throw $this->createNotFoundException();
        }

        return PublicCache::apply($this->render('web/portfolio/index.html.twig', [
            'listing' => $listing,
            'categories' => $this->catalog->categories($locale),
        ]));
    }
}
