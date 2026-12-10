<?php

declare(strict_types=1);

namespace App\Application\Catalog;

use App\Application\Catalog\View\ArtworkDetails;
use App\Application\Catalog\View\CategoryView;
use App\Application\Catalog\View\ImageView;
use App\Application\Catalog\View\ProjectCard;
use App\Application\Catalog\View\ProjectPage;
use App\Application\Catalog\View\TagView;
use App\Application\Locale\SupportedLocale;
use App\Application\Media\ImageProcessorInterface;
use App\Application\Media\MediaUrlGeneratorInterface;
use App\Domain\Catalog\Entity\Category;
use App\Domain\Catalog\Entity\Project;
use App\Domain\Catalog\Entity\ProjectImage;
use App\Domain\Catalog\Entity\Tag;

use function Symfony\Component\String\u;

use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Converts entities into view DTOs. The single place that defines what a visitor sees of a project.
 */
final readonly class CatalogViewFactory
{
    private const int SEO_DESCRIPTION_LENGTH = 160;

    public function __construct(
        private MediaUrlGeneratorInterface $urls,
        private TranslatorInterface $translator,
    ) {
    }

    public function card(Project $project, SupportedLocale $locale): ProjectCard
    {
        return new ProjectCard(
            id: $project->getId()->toRfc4122(),
            slug: $project->getSlug(),
            title: $this->title($project, $locale),
            category: $this->categoryOf($project, $locale),
            cover: $this->images($project, $locale)[0] ?? null,
            publishedAt: $this->publishedAt($project),
            updatedAt: $project->getUpdatedAt(),
            isFeatured: $project->isFeatured(),
        );
    }

    public function page(Project $project, SupportedLocale $locale): ProjectPage
    {
        $title = $this->title($project, $locale);
        $description = $locale->pick($project->getDescription(), $project->getDescriptionEn());
        $seoDescription = $locale->pick($project->getSeoDescription(), $project->getSeoDescriptionEn())
            ?? (null === $description ? null : u($description)->collapseWhitespace()->truncate(self::SEO_DESCRIPTION_LENGTH, '…', false)->toString());

        return new ProjectPage(
            id: $project->getId()->toRfc4122(),
            slug: $project->getSlug(),
            title: $title,
            description: $description,
            category: $this->categoryOf($project, $locale),
            tags: array_map(fn (Tag $tag): TagView => $this->tag($tag, $locale), $project->getTags()),
            images: $this->images($project, $locale),
            publishedAt: $this->publishedAt($project),
            updatedAt: $project->getUpdatedAt(),
            seoTitle: $locale->pick($project->getSeoTitle(), $project->getSeoTitleEn()) ?? $title,
            seoDescription: $seoDescription,
            isIndexable: $project->isListedPublicly(),
            details: $this->details($project, $locale),
        );
    }

    public function details(Project $project, SupportedLocale $locale): ArtworkDetails
    {
        $cm = static fn (?string $value): ?float => null === $value ? null : (float) $value;

        return new ArtworkDetails(
            medium: self::seo($locale, $project->getMedium(), $project->getMediumEn()),
            heightCm: $cm($project->getHeightCm()),
            widthCm: $cm($project->getWidthCm()),
            depthCm: $cm($project->getDepthCm()),
            createdOn: $project->getWorkDate(),
            createdPrecision: $project->getWorkDatePrecision()?->value,
        );
    }

    public function category(Category $category, SupportedLocale $locale, ?int $projectCount = null): CategoryView
    {
        return new CategoryView(
            $category->getSlug(),
            (string) $locale->pick($category->getName(), $category->getNameEn()),
            $locale->pick($category->getDescription(), $category->getDescriptionEn()),
            $projectCount,
            self::seo($locale, $category->getSeoTitle(), $category->getSeoTitleEn()),
            self::seo($locale, $category->getSeoDescription(), $category->getSeoDescriptionEn()),
        );
    }

    public function tag(Tag $tag, SupportedLocale $locale, ?int $projectCount = null): TagView
    {
        return new TagView(
            $tag->getSlug(),
            (string) $locale->pick($tag->getName(), $tag->getNameEn()),
            $projectCount,
            $locale->pick($tag->getDescription(), $tag->getDescriptionEn()),
            self::seo($locale, $tag->getSeoTitle(), $tag->getSeoTitleEn()),
            self::seo($locale, $tag->getSeoDescription(), $tag->getSeoDescriptionEn()),
        );
    }

    /**
     * SEO texts (and the medium caption) are not borrowed from the other language: a Ukrainian <title>
     * on an English page is worse than one generated in English.
     */
    private static function seo(SupportedLocale $locale, ?string $uk, ?string $en): ?string
    {
        return SupportedLocale::En === $locale ? $en : $uk;
    }

    public function image(ProjectImage $image, SupportedLocale $locale, string $fallbackAlt): ?ImageView
    {
        $optimizedPath = $image->getOptimizedPath();
        $thumbnailPath = $image->getThumbnailPath();
        if (null === $optimizedPath || null === $thumbnailPath) {
            return null;
        }

        [$width, $height] = self::fit($image->getWidth(), $image->getHeight(), ImageProcessorInterface::OPTIMIZED_MAX_SIDE);
        [$thumbWidth, $thumbHeight] = self::fit($image->getWidth(), $image->getHeight(), ImageProcessorInterface::THUMBNAIL_MAX_SIDE);

        // The Ukrainian alt is not used on the English page: a generated English one is better.
        $alt = SupportedLocale::En === $locale ? $image->getAltTextEn() : $image->getAltText();

        return new ImageView(
            id: $image->getId()->toRfc4122(),
            url: $this->urls->publicUrl($optimizedPath),
            width: $width,
            height: $height,
            thumbnailUrl: $this->urls->publicUrl($thumbnailPath),
            thumbnailWidth: $thumbWidth,
            thumbnailHeight: $thumbHeight,
            alt: $alt ?? $fallbackAlt,
            variants: array_map(fn (int $maxSide, string $path): array => [
                'url' => $this->urls->publicUrl($path),
                'width' => self::fit($image->getWidth(), $image->getHeight(), $maxSide)[0],
            ], array_keys($image->getVariants()), array_values($image->getVariants())),
        );
    }

    /**
     * @return list<ImageView> only processed images, in gallery order
     */
    private function images(Project $project, SupportedLocale $locale): array
    {
        $title = $this->title($project, $locale);

        $views = [];
        foreach ($project->getImages() as $index => $image) {
            $view = $this->image($image, $locale, 0 === $index ? $title : $this->translator->trans('project.photo_alt', ['title' => $title, 'number' => $index + 1], 'messages', $locale->value));
            if (null !== $view) {
                $views[] = $view;
            }
        }

        return $views;
    }

    private function categoryOf(Project $project, SupportedLocale $locale): ?CategoryView
    {
        $category = $project->getCategory();

        return null !== $category && $category->isActive() ? $this->category($category, $locale) : null;
    }

    private function title(Project $project, SupportedLocale $locale): string
    {
        return (string) $locale->pick($project->getTitle(), $project->getTitleEn());
    }

    private function publishedAt(Project $project): \DateTimeImmutable
    {
        // A published project always has a first publication date.
        return $project->getPublishedAt() ?? $project->getCreatedAt();
    }

    /**
     * The same dimensions that ImagickImageProcessor produces (bestfit by the long side).
     *
     * @return array{int, int}
     */
    private static function fit(int $width, int $height, int $maxSide): array
    {
        $longSide = max($width, $height);
        if ($longSide <= $maxSide) {
            return [$width, $height];
        }

        $ratio = $maxSide / $longSide;

        return [max(1, (int) round($width * $ratio)), max(1, (int) round($height * $ratio))];
    }
}
