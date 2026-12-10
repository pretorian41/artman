<?php

declare(strict_types=1);

namespace App\Presentation\Http\System;

use App\Application\Catalog\PublicCatalog;
use App\Application\Locale\SupportedLocale;
use App\Application\Site\SiteSettingsService;
use App\Presentation\Http\Web\PublicCache;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Asset\Packages;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

final class SeoController extends AbstractController
{
    public function __construct(
        private readonly PublicCatalog $catalog,
    ) {
    }

    /**
     * Each page is a separate <url> per language with xhtml:link alternates (hreflang).
     * Project pages list their whole gallery (image sitemap); lastmod of listings is the newest project change.
     * Tag pages are included only when indexable (they have a description).
     */
    #[Route('/sitemap.xml', name: 'sitemap', methods: ['GET'], format: 'xml')]
    public function sitemap(): Response
    {
        $uk = SupportedLocale::Uk;
        $projects = $this->catalog->allListedPages($uk);

        $newest = null;
        $byCategory = [];
        $projectPages = [];
        foreach ($projects as $project) {
            $newest = max($newest, $project->updatedAt);
            if (null !== $project->category) {
                $byCategory[$project->category->slug] = max($byCategory[$project->category->slug] ?? null, $project->updatedAt);
            }
            $projectPages[] = self::page('project_show', ['slug' => $project->slug], $project->updatedAt, array_map(static fn ($image): string => $image->url, $project->images));
        }

        $pages = [
            self::page('home', [], $newest),
            self::page('portfolio', [], $newest),
            self::page('about'),
            self::page('contacts'),
        ];
        foreach ($this->catalog->categories($uk) as $category) {
            $pages[] = self::page('portfolio_category', ['slug' => $category->slug], $byCategory[$category->slug] ?? null);
        }
        foreach ($this->catalog->tags($uk) as $tag) {
            if ($tag->isIndexable()) {
                $pages[] = self::page('portfolio_tag', ['slug' => $tag->slug]);
            }
        }

        $response = $this->render('seo/sitemap.xml.twig', [
            'pages' => [...$pages, ...$projectPages],
            'locales' => array_map(static fn (SupportedLocale $l): string => $l->value, SupportedLocale::cases()),
        ]);
        $response->headers->set('Content-Type', 'application/xml; charset=UTF-8');

        return PublicCache::apply($response, 3600);
    }

    /**
     * Web app manifest: name and icons for "Add to home screen" and browser UI.
     */
    #[Route('/site.webmanifest', name: 'webmanifest', methods: ['GET'], format: 'json')]
    public function webmanifest(SiteSettingsService $settings, Packages $assets): Response
    {
        $site = $settings->info(SupportedLocale::default());
        $icon = static fn (string $path, int $size): array => ['src' => $assets->getUrl($path), 'sizes' => $size.'x'.$size, 'type' => 'image/png', 'purpose' => 'any maskable'];

        $response = new JsonResponse([
            'name' => $site->artistName,
            'short_name' => $site->artistName,
            'description' => $site->defaultSeoDescription ?? $site->tagline,
            'start_url' => $this->generateUrl('home', ['_locale' => SupportedLocale::DEFAULT]),
            'display' => 'browser',
            'background_color' => '#fff8f6',
            'theme_color' => '#fff8f6',
            'icons' => [$icon('images/icon-192.png', 192), $icon('images/icon-512.png', 512)],
        ]);
        $response->setEncodingOptions(\JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES);
        $response->headers->set('Content-Type', 'application/manifest+json');

        return PublicCache::apply($response, 3600);
    }

    /**
     * @param array<string, string> $params
     * @param list<string>          $images absolute image URLs
     *
     * @return array{route: string, params: array<string, string>, lastmod: ?\DateTimeImmutable, images: list<string>}
     */
    private static function page(string $route, array $params = [], ?\DateTimeImmutable $lastmod = null, array $images = []): array
    {
        return ['route' => $route, 'params' => $params, 'lastmod' => $lastmod, 'images' => $images];
    }

    #[Route('/robots.txt', name: 'robots', methods: ['GET'], format: 'txt')]
    public function robots(): Response
    {
        $body = implode("\n", [
            'User-agent: *',
            'Disallow: /admin',
            // The JSON API is for the site's own clients; HTML pages are the indexable version.
            'Disallow: /api/',
            '',
            'Sitemap: '.$this->generateUrl('sitemap', [], UrlGeneratorInterface::ABSOLUTE_URL),
            '',
        ]);

        return PublicCache::apply(new Response($body, 200, ['Content-Type' => 'text/plain; charset=UTF-8']), 3600);
    }
}
