<?php

declare(strict_types=1);

namespace App\Tests\Integration\Application;

use App\Application\Catalog\PublicCatalog;
use App\Application\Catalog\View\ProjectCard;
use App\Application\Locale\SupportedLocale;
use App\Application\Site\SiteSettingsService;
use App\Tests\Support\IntegrationTestCase;
use App\Tests\Support\Urls;

final class PublicCatalogTest extends IntegrationTestCase
{
    private PublicCatalog $catalog;

    protected function setUp(): void
    {
        parent::setUp();
        self::loadOrm(['Catalog/public.yaml']);
        $this->catalog = self::getService(PublicCatalog::class);
    }

    public function testPortfolioListsOnlyPublishedPublicWorksNewestFirst(): void
    {
        $listing = $this->catalog->portfolio(SupportedLocale::Uk);
        self::assertNotNull($listing);

        self::assertSame(
            ['test-newest', 'test-featured', 'test-in-hidden-category', 'test-oldest'],
            $this->slugs($listing->projects->items),
        );
        self::assertSame(4, $listing->projects->total);
    }

    public function testCategoryAndTagFilters(): void
    {
        $byCategory = $this->catalog->portfolio(SupportedLocale::Uk, 1, categorySlug: 'test-painting');
        self::assertNotNull($byCategory);
        self::assertSame('Живопис (тест)', $byCategory->category?->name);
        self::assertSame(['test-featured', 'test-oldest'], $this->slugs($byCategory->projects->items));

        $byTag = $this->catalog->portfolio(SupportedLocale::Uk, 1, tagSlug: 'test-acrylic');
        self::assertNotNull($byTag);
        self::assertSame(['test-newest', 'test-featured'], $this->slugs($byTag->projects->items));
    }

    public function testUnknownInactiveOrEmptyFiltersReturnNull(): void
    {
        self::assertNull($this->catalog->portfolio(SupportedLocale::Uk, 1, categorySlug: 'missing'));
        self::assertNull($this->catalog->portfolio(SupportedLocale::Uk, 1, categorySlug: 'test-hidden'), 'inactive category');
        self::assertNull($this->catalog->portfolio(SupportedLocale::Uk, 1, tagSlug: 'missing'));
        self::assertNull($this->catalog->portfolio(SupportedLocale::Uk, 1, tagSlug: 'test-unused'), 'tag without public works');
    }

    public function testEmptyActiveCategoryIsStillAPage(): void
    {
        $listing = $this->catalog->portfolio(SupportedLocale::Uk, 1, categorySlug: 'zhyvopys'); // from the migration, no projects
        self::assertNotNull($listing);
        self::assertSame(0, $listing->projects->total);
    }

    public function testPagination(): void
    {
        $listing = $this->catalog->portfolio(SupportedLocale::Uk, 2);
        self::assertNotNull($listing);
        self::assertSame([], $listing->projects->items);
        self::assertSame(1, $listing->projects->pageCount());
        self::assertFalse($listing->projects->hasNext());
    }

    public function testFeaturedComeFirstThenLatest(): void
    {
        self::assertSame(['test-featured', 'test-newest', 'test-in-hidden-category'], $this->slugs($this->catalog->featured(SupportedLocale::Uk, 3)));
    }

    public function testProjectPageVisibility(): void
    {
        $public = $this->catalog->project('test-newest', SupportedLocale::Uk);
        self::assertNotNull($public);
        self::assertTrue($public->isIndexable);
        self::assertCount(3, $public->images);
        self::assertSame(['Акрил'], array_map(static fn ($t) => $t->name, $public->tags));

        $socialOnly = $this->catalog->project('test-social-only', SupportedLocale::Uk);
        self::assertNotNull($socialOnly, 'social-only work is reachable by direct link (social posts point to it)');
        self::assertFalse($socialOnly->isIndexable);

        foreach (['test-private', 'test-archived', 'test-draft', 'missing'] as $slug) {
            self::assertNull($this->catalog->project($slug, SupportedLocale::Uk), $slug);
        }
    }

    public function testInactiveCategoryIsHiddenFromCardsButWorkIsListed(): void
    {
        $page = $this->catalog->project('test-in-hidden-category', SupportedLocale::Uk);
        self::assertNotNull($page);
        self::assertNull($page->category);
    }

    public function testCategoriesHaveCountsOfPublicWorksOnly(): void
    {
        $counts = [];
        foreach ($this->catalog->categories(SupportedLocale::Uk) as $category) {
            $counts[$category->slug] = $category->projectCount;
        }

        self::assertSame(['test-painting' => 2, 'test-design' => 1], $counts);
    }

    public function testImageViewsHaveDerivedSizesAndFallbackAlt(): void
    {
        $page = $this->catalog->project('test-featured', SupportedLocale::Uk);
        self::assertNotNull($page);
        $cover = $page->cover();
        self::assertNotNull($cover);

        // Original 3000×2000 → optimized 2048×1365, thumbnail 800×533.
        self::assertSame([2048, 1365, 800, 533], [$cover->width, $cover->height, $cover->thumbnailWidth, $cover->thumbnailHeight]);
        self::assertMatchesRegularExpression('#^https?://[^/]+/media/optimized/te/[0-9a-f]{32}\.jpg$#', $cover->url);
        self::assertMatchesRegularExpression('#^https?://[^/]+/media/thumbnails/te/[0-9a-f]{32}\.webp$#', $cover->thumbnailUrl);
        self::assertSame($cover->thumbnailUrl.' 800w, '.$cover->url.' 2048w', $cover->srcset());
        self::assertSame('Рекомендована', $cover->alt);
        self::assertSame('Рекомендована — фото 2', $page->images[1]->alt);
    }

    public function testSiteSettingsFromDatabase(): void
    {
        $info = self::getService(SiteSettingsService::class)->info();

        self::assertSame('Тестова Художниця', $info->artistName);
        self::assertCount(1, $info->socialLinks, 'hidden links are left out');
        self::assertSame(['instagram', Urls::INSTAGRAM_PROFILE_URL, 'Instagram'], [$info->socialLinks[0]->platform, $info->socialLinks[0]->url, $info->socialLinks[0]->label]);
    }

    public function testEnglishContentWithUkrainianFallback(): void
    {
        $listing = $this->catalog->portfolio(SupportedLocale::En);
        self::assertNotNull($listing);
        $titles = array_map(static fn (ProjectCard $c): string => $c->title, $listing->projects->items);

        self::assertSame('Newest', $titles[0], 'translated');
        self::assertSame('Рекомендована', $titles[1], 'fallback to Ukrainian');

        $page = $this->catalog->project('test-newest', SupportedLocale::En);
        self::assertNotNull($page);
        self::assertSame('English description.', $page->description);
        self::assertSame('Newest', $page->seoTitle);
        self::assertSame(['Acrylic'], array_map(static fn ($t) => $t->name, $page->tags));
        self::assertSame('Newest', $page->images[0]->alt, 'no Ukrainian alt on English page');
        self::assertSame('Newest — photo 2', $page->images[1]->alt);

        $categories = array_column(array_map(static fn ($c): array => (array) $c, $this->catalog->categories(SupportedLocale::En)), 'name', 'slug');
        self::assertSame(['test-painting' => 'Painting (test)', 'test-design' => 'Дизайн (тест)'], $categories);
    }

    public function testEnglishSiteSettingsFallBackPerField(): void
    {
        $info = self::getService(SiteSettingsService::class)->info(SupportedLocale::En);

        self::assertSame('Test Artist', $info->artistName);
        self::assertSame('Тестовий підзаголовок', $info->tagline, 'untranslated field falls back');
    }

    /**
     * @param list<ProjectCard> $cards
     *
     * @return list<string>
     */
    private function slugs(array $cards): array
    {
        return array_map(static fn (ProjectCard $c): string => $c->slug, $cards);
    }
}
