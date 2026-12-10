<?php

declare(strict_types=1);

namespace App\Presentation\Http\Web;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Static pages; their content is edited in the admin panel (Site settings).
 */
final class PageController extends AbstractController
{
    #[Route('/about', name: 'about', methods: ['GET'])]
    public function about(): Response
    {
        return PublicCache::apply($this->render('web/page/about.html.twig'));
    }

    #[Route('/contacts', name: 'contacts', methods: ['GET'])]
    public function contacts(): Response
    {
        return PublicCache::apply($this->render('web/page/contacts.html.twig'));
    }
}
