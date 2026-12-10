<?php

declare(strict_types=1);

namespace App\Presentation\Http\Api\V1;

use App\Application\Catalog\PublicCatalog;
use App\Application\Site\SiteSettingsService;
use App\Presentation\Http\Api\ApiResponder;
use App\Presentation\Http\Api\V1\Request\LocaleQuery;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryString;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api/v1', name: 'api_v1_', format: 'json')]
final readonly class CatalogController
{
    public function __construct(
        private PublicCatalog $catalog,
        private SiteSettingsService $site,
        private ResourceMapper $mapper,
        private ApiResponder $responder,
        private string $projectDir,
    ) {
    }

    #[Route('/categories', name: 'categories', methods: ['GET'])]
    public function categories(
        #[MapQueryString(validationFailedStatusCode: Response::HTTP_UNPROCESSABLE_ENTITY)]
        LocaleQuery $query = new LocaleQuery(),
    ): JsonResponse {
        $locale = $query->supportedLocale();

        return $this->responder->data(array_map($this->mapper->category(...), $this->catalog->categories($locale)), $locale);
    }

    #[Route('/tags', name: 'tags', methods: ['GET'])]
    public function tags(
        #[MapQueryString(validationFailedStatusCode: Response::HTTP_UNPROCESSABLE_ENTITY)]
        LocaleQuery $query = new LocaleQuery(),
    ): JsonResponse {
        $locale = $query->supportedLocale();

        return $this->responder->data(array_map($this->mapper->tag(...), $this->catalog->tags($locale)), $locale);
    }

    #[Route('/site', name: 'site', methods: ['GET'])]
    public function site(
        #[MapQueryString(validationFailedStatusCode: Response::HTTP_UNPROCESSABLE_ENTITY)]
        LocaleQuery $query = new LocaleQuery(),
    ): JsonResponse {
        $locale = $query->supportedLocale();

        return $this->responder->data($this->mapper->site($this->site->info($locale)), $locale);
    }

    /** API contract in OpenAPI 3.1 format. */
    #[Route('/openapi.yaml', name: 'openapi', methods: ['GET'], format: 'yaml')]
    public function openApi(): BinaryFileResponse
    {
        $response = new BinaryFileResponse($this->projectDir.'/openapi/v1.yaml');
        $response->headers->set('Content-Type', 'application/yaml; charset=UTF-8');

        return $response;
    }
}
