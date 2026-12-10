<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Domain\Catalog\Entity\Category;
use App\Domain\Catalog\Entity\Project;
use App\Domain\Catalog\Entity\ProjectImage;
use App\Domain\Catalog\Entity\Tag;
use App\Domain\Catalog\Enum\ProjectVisibility;
use Artman\ContentPages\Entity\Page;
use Artman\ContentPages\Entity\PageTranslation;
use Artman\ContentPages\Html\RichTextSanitizer;
use Symfony\Component\Clock\Clock;
use Symfony\Component\Clock\MockClock;

/**
 * Alice factory (__factory): a project published via domain methods at a given moment.
 *
 *     project_x:
 *         __factory:
 *             'App\Tests\Support\CatalogFixtureFactory::published':
 *                 - 'Title'
 *                 - 'slug'
 *                 - '2026-01-10 12:00'
 *                 - '@category'
 */
final class CatalogFixtureFactory
{
    /**
     * @param list<Tag> $tags
     */
    public static function published(
        string $title,
        string $slug,
        string $publishedAt,
        ?Category $category = null,
        string $visibility = 'PUBLIC',
        bool $featured = false,
        array $tags = [],
        int $images = 2,
        bool $archived = false,
    ): Project {
        $project = new Project($title);
        $project->setSlug($slug);
        $project->setCategory($category);
        $project->setVisibility(ProjectVisibility::from($visibility));
        $project->setIsFeatured($featured);
        foreach ($tags as $tag) {
            $project->addTag($tag);
        }

        for ($i = 1; $i <= $images; ++$i) {
            $key = substr(md5($slug.$i), 0, 32);
            $image = new ProjectImage($project, "{$slug}-{$i}.jpg", "originals/te/{$key}.jpg", 'image/jpeg', 1000, 3000, 2000);
            $image->markProcessed("optimized/te/{$key}.jpg", "thumbnails/te/{$key}.webp", 3000, 2000);
            $project->addImage($image);
        }

        $previous = Clock::get();
        Clock::set(new MockClock($publishedAt));
        try {
            $project->publish();
            if ($archived) {
                $project->archive();
            }
        } finally {
            Clock::set($previous);
        }

        return $project;
    }

    /**
     * A page translation whose body is given as plain text (blank line = paragraph, newline = <br>):
     * Alice reads "<…>" in YAML values as its own function calls, so HTML cannot be written there.
     */
    public static function pageTranslation(Page $page, string $locale, string $text): PageTranslation
    {
        $translation = $page->translation($locale);
        $translation->setBody(RichTextSanitizer::fromPlainText($text));

        return $translation;
    }
}
