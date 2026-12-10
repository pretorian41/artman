<?php

declare(strict_types=1);

namespace App\Presentation\Twig;

use App\Application\Catalog\PublicCatalog;
use App\Application\Catalog\View\ImageView;
use App\Application\Catalog\View\ProjectCard;
use App\Application\Catalog\View\ProjectPage;
use App\Application\Locale\SupportedLocale;
use App\Application\Site\SiteInfo;
use App\Application\Site\SiteSettingsService;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Twig\Extension\AbstractExtension;
use Twig\Markup;
use Twig\TwigFunction;

/**
 * hreflang alternates and schema.org structured data (JSON-LD, one @graph per page).
 *
 * Entities are linked via @id: WebSite → publisher → Person ← creator ← VisualArtwork.
 */
final class SeoExtension extends AbstractExtension
{
    public function __construct(
        private readonly RequestStack $requests,
        private readonly UrlGeneratorInterface $urls,
        private readonly SiteSettingsService $settings,
        private readonly PublicCatalog $catalog,
    ) {
    }

    /** @var array<string, ImageView|false> per-locale memo of default_og_image() */
    private array $defaultImages = [];

    public function getFunctions(): array
    {
        return [
            new TwigFunction('alternate_urls', $this->alternateUrls(...)),
            new TwigFunction('current_locale', $this->locale(...)),
            new TwigFunction('json_ld', $this->jsonLd(...), ['is_safe' => ['html']]),
            new TwigFunction('ld_website', $this->website(...)),
            new TwigFunction('ld_person', $this->person(...)),
            new TwigFunction('ld_breadcrumbs', $this->breadcrumbs(...)),
            new TwigFunction('ld_artwork', $this->artwork(...)),
            new TwigFunction('ld_collection', $this->collection(...)),
            new TwigFunction('ld_page', $this->page(...)),
            new TwigFunction('default_og_image', $this->defaultOgImage(...)),
        ];
    }

    /**
     * Share image for pages without their own (about, contacts, errors): the cover of the first featured work,
     * otherwise of the newest public one. Social networks show no preview without og:image.
     */
    public function defaultOgImage(): ?ImageView
    {
        $locale = $this->locale();
        if (!isset($this->defaultImages[$locale->value])) {
            $cards = $this->catalog->featured($locale, 1) ?: \array_slice($this->catalog->allListed($locale), 0, 1);
            $this->defaultImages[$locale->value] = $cards[0]->cover ?? false;
        }

        return $this->defaultImages[$locale->value] ?: null;
    }

    public function locale(): SupportedLocale
    {
        return SupportedLocale::tryFrom((string) $this->requests->getCurrentRequest()?->getLocale()) ?? SupportedLocale::default();
    }

    /**
     * URL of the current page in each language. For pages without a localized route (errors), the home pages.
     *
     * @return array<string, string> locale => absolute URL
     */
    public function alternateUrls(): array
    {
        $request = $this->requests->getMainRequest();
        $route = $request?->attributes->get('_route');
        /** @var array<string, mixed> $params */
        $params = $request?->attributes->get('_route_params') ?? [];
        $localized = \is_string($route) && \array_key_exists('_locale', $params);

        $urls = [];
        foreach (SupportedLocale::cases() as $locale) {
            $urls[$locale->value] = $localized
                ? $this->urls->generate($route, ['_locale' => $locale->value] + $params, UrlGeneratorInterface::ABSOLUTE_URL)
                : $this->urls->generate('home', ['_locale' => $locale->value], UrlGeneratorInterface::ABSOLUTE_URL);
        }

        if ($localized && $request->query->getInt('page') > 1) {
            foreach ($urls as $locale => $url) {
                $urls[$locale] = $url.'?page='.$request->query->getInt('page');
            }
        }

        return $urls;
    }

    /**
     * @param array<string, mixed>|null ...$nodes
     */
    public function jsonLd(?array ...$nodes): Markup
    {
        $graph = array_values(array_filter($nodes));
        $json = json_encode(
            ['@context' => 'https://schema.org', '@graph' => $graph],
            \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES | \JSON_HEX_TAG | \JSON_HEX_AMP | \JSON_THROW_ON_ERROR,
        );

        return new Markup('<script type="application/ld+json">'.$json.'</script>', 'UTF-8');
    }

    /**
     * @return array<string, mixed>
     */
    public function website(): array
    {
        $site = $this->site();

        return self::clean([
            '@type' => 'WebSite',
            '@id' => $this->id('website'),
            'url' => $this->home(),
            'name' => $site->artistName,
            'description' => $site->defaultSeoDescription ?? $site->tagline,
            'inLanguage' => $this->locale()->value,
            'publisher' => ['@id' => $this->id('person')],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function person(?string $imageUrl = null): array
    {
        $site = $this->site();

        return self::clean([
            '@type' => 'Person',
            '@id' => $this->id('person'),
            'name' => $site->artistName,
            'url' => $this->home(),
            'jobTitle' => $site->tagline,
            'description' => $site->homeIntro,
            'image' => $imageUrl,
            'email' => null === $site->contactEmail ? null : 'mailto:'.$site->contactEmail,
            'address' => null === $site->location ? null : ['@type' => 'PostalAddress', 'addressLocality' => $site->location],
            'sameAs' => array_column($site->socialLinks, 'url') ?: null,
        ]);
    }

    /**
     * @param list<array{0: string, 1: string}> $items [name, absolute URL]
     *
     * @return array<string, mixed>
     */
    public function breadcrumbs(array $items): array
    {
        $elements = [];
        foreach ($items as $index => [$name, $url]) {
            $elements[] = ['@type' => 'ListItem', 'position' => $index + 1, 'name' => $name, 'item' => $url];
        }

        return ['@type' => 'BreadcrumbList', 'itemListElement' => $elements];
    }

    /**
     * @return array<string, mixed>
     */
    public function artwork(ProjectPage $project, string $url): array
    {
        return self::clean([
            '@type' => 'VisualArtwork',
            '@id' => $url.'#artwork',
            'url' => $url,
            'name' => $project->title,
            'description' => $project->seoDescription,
            'inLanguage' => $this->locale()->value,
            'image' => array_map(static fn ($image): array => [
                '@type' => 'ImageObject',
                'contentUrl' => $image->url,
                'thumbnailUrl' => $image->thumbnailUrl,
                'width' => $image->width,
                'height' => $image->height,
                'caption' => $image->alt,
            ], $project->images) ?: null,
            'artMedium' => $project->details->medium,
            'dateCreated' => $project->details->createdIso(),
            'height' => self::centimetres($project->details->heightCm),
            'width' => self::centimetres($project->details->widthCm),
            'depth' => self::centimetres($project->details->depthCm),
            'genre' => $project->category?->name,
            'keywords' => implode(', ', array_map(static fn ($tag): string => $tag->name, $project->tags)) ?: null,
            'datePublished' => $project->publishedAt->format('Y-m-d'),
            'dateModified' => $project->updatedAt->format('Y-m-d'),
            'creator' => ['@id' => $this->id('person')],
            'isPartOf' => ['@id' => $this->id('website')],
        ]);
    }

    /**
     * @return array<string, mixed>|null
     */
    private static function centimetres(?float $value): ?array
    {
        return null === $value ? null : ['@type' => 'QuantitativeValue', 'value' => $value, 'unitCode' => 'CMT'];
    }

    /**
     * A collection page (portfolio, category, tag) with a list of projects.
     *
     * @param list<ProjectCard> $cards
     *
     * @return array<string, mixed>
     */
    public function collection(string $name, string $url, array $cards, ?string $description = null): array
    {
        $items = [];
        foreach ($cards as $index => $card) {
            $items[] = [
                '@type' => 'ListItem',
                'position' => $index + 1,
                'url' => $this->urls->generate('project_show', ['_locale' => $this->locale()->value, 'slug' => $card->slug], UrlGeneratorInterface::ABSOLUTE_URL),
                'name' => $card->title,
            ];
        }

        return self::clean([
            '@type' => 'CollectionPage',
            '@id' => $url.'#page',
            'url' => $url,
            'name' => $name,
            'description' => $description,
            'inLanguage' => $this->locale()->value,
            'isPartOf' => ['@id' => $this->id('website')],
            'mainEntity' => ['@type' => 'ItemList', 'numberOfItems' => \count($items), 'itemListElement' => $items],
        ]);
    }

    /**
     * A regular page: ProfilePage ("About me"), ContactPage, etc.
     *
     * @return array<string, mixed>
     */
    public function page(string $type, string $name, string $url): array
    {
        return [
            '@type' => $type,
            '@id' => $url.'#page',
            'url' => $url,
            'name' => $name,
            'inLanguage' => $this->locale()->value,
            'isPartOf' => ['@id' => $this->id('website')],
            'mainEntity' => ['@id' => $this->id('person')],
        ];
    }

    private function site(): SiteInfo
    {
        return $this->settings->info($this->locale());
    }

    private function home(): string
    {
        return $this->urls->generate('home', ['_locale' => $this->locale()->value], UrlGeneratorInterface::ABSOLUTE_URL);
    }

    /** Locale-independent @id values for shared entities. */
    private function id(string $fragment): string
    {
        return $this->urls->generate('root', [], UrlGeneratorInterface::ABSOLUTE_URL).'#'.$fragment;
    }

    /**
     * @param array<string, mixed> $node
     *
     * @return array<string, mixed>
     */
    private static function clean(array $node): array
    {
        return array_filter($node, static fn (mixed $value): bool => null !== $value && '' !== $value);
    }
}
