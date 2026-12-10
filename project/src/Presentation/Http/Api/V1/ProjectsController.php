<?php

declare(strict_types=1);

namespace App\Presentation\Http\Api\V1;

use App\Application\Catalog\PublicCatalog;
use App\Application\Catalog\View\ProjectCard;
use App\Application\Site\SiteSettingsService;
use App\Presentation\Http\Api\ApiResponder;
use App\Presentation\Http\Api\V1\Request\FeaturedQuery;
use App\Presentation\Http\Api\V1\Request\LocaleQuery;
use App\Presentation\Http\Api\V1\Request\ProjectListQuery;
use App\Presentation\Http\Api\V1\Resource\ProjectSummaryResource;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryString;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

#[Route('/api/v1', name: 'api_v1_', format: 'json')]
final readonly class ProjectsController
{
    public function __construct(
        private PublicCatalog $catalog,
        private SiteSettingsService $site,
        private ResourceMapper $mapper,
        private ApiResponder $responder,
        private UrlGeneratorInterface $urls,
    ) {
    }

    #[Route('/projects', name: 'projects', methods: ['GET'])]
    public function list(
        #[MapQueryString(validationFailedStatusCode: Response::HTTP_UNPROCESSABLE_ENTITY)]
        ProjectListQuery $query = new ProjectListQuery(),
    ): JsonResponse {
        $locale = $query->supportedLocale();
        $listing = $this->catalog->portfolio($locale, $query->page, $query->category, $query->tag, $query->perPage)
            ?? throw new NotFoundHttpException('project.filter_not_found');
        $pager = $listing->projects;

        $link = fn (int $page): string => $this->urls->generate('api_v1_projects', array_filter([
            'page' => $page,
            'perPage' => PublicCatalog::PAGE_SIZE !== $query->perPage ? $query->perPage : null,
            'category' => $query->category,
            'tag' => $query->tag,
            'locale' => $query->locale,
        ]), UrlGeneratorInterface::ABSOLUTE_URL);

        return $this->responder->data(
            array_map(fn (ProjectCard $card): ProjectSummaryResource => $this->mapper->summary($card, $locale), $pager->items),
            $locale,
            meta: [
                'page' => $pager->page,
                'perPage' => $pager->perPage,
                'total' => $pager->total,
                'totalPages' => $pager->pageCount(),
                'locale' => $locale->value,
                'filters' => [
                    'category' => null === $listing->category ? null : [
                        'slug' => $listing->category->slug,
                        'name' => $listing->category->name,
                        'description' => $listing->category->description,
                    ],
                    'tag' => null === $listing->tag ? null : ['slug' => $listing->tag->slug, 'name' => $listing->tag->name],
                ],
            ],
            links: [
                'self' => $link($pager->page),
                'prev' => $pager->hasPrevious() ? $link($pager->page - 1) : null,
                'next' => $pager->hasNext() ? $link($pager->page + 1) : null,
            ],
        );
    }

    #[Route('/featured-projects', name: 'featured_projects', methods: ['GET'])]
    public function featured(
        #[MapQueryString(validationFailedStatusCode: Response::HTTP_UNPROCESSABLE_ENTITY)]
        FeaturedQuery $query = new FeaturedQuery(),
    ): JsonResponse {
        $locale = $query->supportedLocale();

        return $this->responder->data(
            array_map(fn (ProjectCard $card): ProjectSummaryResource => $this->mapper->summary($card, $locale), $this->catalog->featured($locale, $query->limit)),
            $locale,
        );
    }

    #[Route('/projects/{slug}', name: 'project', requirements: ['slug' => '[a-z0-9]+(?:-[a-z0-9]+)*'], methods: ['GET'])]
    public function show(
        string $slug,
        #[MapQueryString(validationFailedStatusCode: Response::HTTP_UNPROCESSABLE_ENTITY)]
        LocaleQuery $query = new LocaleQuery(),
    ): JsonResponse {
        $locale = $query->supportedLocale();
        $project = $this->catalog->project($slug, $locale) ?? throw new NotFoundHttpException('project.not_found');

        $response = $this->responder->data($this->mapper->project($project, $this->site->info($locale)->artistName, $locale), $locale);
        if (!$project->isIndexable) {
            $response->headers->set('X-Robots-Tag', 'noindex');
        }

        return $response;
    }
}
