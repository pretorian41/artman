<?php

declare(strict_types=1);

namespace App\Presentation\Http\Web;

use App\Application\Catalog\PublicCatalog;
use App\Application\Locale\SupportedLocale;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class ProjectController extends AbstractController
{
    public function __construct(
        private readonly PublicCatalog $catalog,
    ) {
    }

    #[Route('/work/{slug}', name: 'project_show', requirements: ['slug' => '[a-z0-9]+(?:-[a-z0-9]+)*'], methods: ['GET'])]
    public function __invoke(SupportedLocale $locale, string $slug): Response
    {
        $project = $this->catalog->project($slug, $locale) ?? throw $this->createNotFoundException();

        $response = PublicCache::apply($this->render('web/project/show.html.twig', ['project' => $project]));
        if (!$project->isIndexable) {
            $response->headers->set('X-Robots-Tag', 'noindex');
        }

        return $response;
    }
}
