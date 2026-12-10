<?php

declare(strict_types=1);

namespace App\Presentation\Http\Web;

use App\Application\Catalog\PublicCatalog;
use App\Application\Locale\SupportedLocale;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class HomeController extends AbstractController
{
    private const int MOSAIC_SIZE = 12;

    public function __construct(
        private readonly PublicCatalog $catalog,
    ) {
    }

    #[Route('/', name: 'home', methods: ['GET'])]
    public function __invoke(SupportedLocale $locale): Response
    {
        return PublicCache::apply($this->render('web/home.html.twig', [
            // Featured works first, topped up with the latest ones: the home page mosaic.
            'featured' => $this->catalog->featured($locale, self::MOSAIC_SIZE),
            'categories' => $this->catalog->categories($locale),
        ]));
    }
}
