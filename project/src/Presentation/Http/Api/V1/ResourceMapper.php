<?php

declare(strict_types=1);

namespace App\Presentation\Http\Api\V1;

use App\Application\Catalog\View\CategoryView;
use App\Application\Catalog\View\ImageView;
use App\Application\Catalog\View\ProjectCard;
use App\Application\Catalog\View\ProjectPage;
use App\Application\Catalog\View\TagView;
use App\Application\Locale\SupportedLocale;
use App\Application\Site\SiteInfo;
use App\Presentation\Http\Api\V1\Resource\ArtworkDetailsResource;
use App\Presentation\Http\Api\V1\Resource\CategoryResource;
use App\Presentation\Http\Api\V1\Resource\ImageResource;
use App\Presentation\Http\Api\V1\Resource\ProjectResource;
use App\Presentation\Http\Api\V1\Resource\ProjectSummaryResource;
use App\Presentation\Http\Api\V1\Resource\SeoResource;
use App\Presentation\Http\Api\V1\Resource\SiteResource;
use App\Presentation\Http\Api\V1\Resource\TagResource;
use App\Presentation\Http\Api\V1\Resource\TermResource;
use App\Presentation\Http\Api\V1\Resource\ThumbnailResource;
use Artman\SocialLinks\View\SocialLinkView;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Application-layer view DTOs → public API v1 contract.
 * Internal changes to read models must not change the response shape.
 */
final readonly class ResourceMapper
{
    public function __construct(
        private UrlGeneratorInterface $urls,
    ) {
    }

    public function summary(ProjectCard $card, SupportedLocale $locale): ProjectSummaryResource
    {
        return new ProjectSummaryResource(
            id: $card->id,
            slug: $card->slug,
            title: $card->title,
            url: $this->projectUrl($card->slug, $locale),
            category: null === $card->category ? null : $this->term($card->category),
            cover: null === $card->cover ? null : $this->image($card->cover),
            featured: $card->isFeatured,
            publishedAt: $card->publishedAt,
        );
    }

    public function project(ProjectPage $page, string $siteName, SupportedLocale $locale): ProjectResource
    {
        $url = $this->projectUrl($page->slug, $locale);

        return new ProjectResource(
            id: $page->id,
            slug: $page->slug,
            title: $page->title,
            url: $url,
            description: $page->description,
            category: null === $page->category ? null : $this->term($page->category),
            tags: array_map($this->term(...), $page->tags),
            images: array_map($this->image(...), $page->images),
            publishedAt: $page->publishedAt,
            updatedAt: $page->updatedAt,
            seo: new SeoResource(
                title: $page->seoTitle.' — '.$siteName,
                description: $page->seoDescription,
                canonicalUrl: $url,
                imageUrl: $page->cover()?->url,
                indexable: $page->isIndexable,
            ),
            details: new ArtworkDetailsResource(
                medium: $page->details->medium,
                heightCm: $page->details->heightCm,
                widthCm: $page->details->widthCm,
                depthCm: $page->details->depthCm,
                createdOn: $page->details->createdIso(),
            ),
        );
    }

    public function category(CategoryView $category): CategoryResource
    {
        return new CategoryResource($category->slug, $category->name, $category->description, $category->projectCount ?? 0);
    }

    public function tag(TagView $tag): TagResource
    {
        return new TagResource($tag->slug, $tag->name, $tag->projectCount ?? 0);
    }

    public function site(SiteInfo $site): SiteResource
    {
        return new SiteResource(
            artistName: $site->artistName,
            tagline: $site->tagline,
            intro: $site->homeIntro,
            about: $site->aboutText,
            contacts: ['email' => $site->contactEmail, 'phone' => $site->contactPhone, 'location' => $site->location],
            social: array_map(static fn (SocialLinkView $link): array => ['network' => $link->platform, 'url' => $link->url, 'label' => $link->label], $site->socialLinks),
            seoDescription: $site->defaultSeoDescription,
            introHtml: $site->homeIntroHtml,
            aboutHtml: $site->aboutHtml,
        );
    }

    private function term(CategoryView|TagView $term): TermResource
    {
        return new TermResource($term->slug, $term->name);
    }

    private function image(ImageView $image): ImageResource
    {
        return new ImageResource(
            id: $image->id,
            url: $image->url,
            width: $image->width,
            height: $image->height,
            alt: $image->alt,
            thumbnail: new ThumbnailResource($image->thumbnailUrl, $image->thumbnailWidth, $image->thumbnailHeight),
        );
    }

    private function projectUrl(string $slug, SupportedLocale $locale): string
    {
        return $this->urls->generate('project_show', ['_locale' => $locale->value, 'slug' => $slug], UrlGeneratorInterface::ABSOLUTE_URL);
    }
}
