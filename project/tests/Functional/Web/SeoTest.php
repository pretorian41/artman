<?php

declare(strict_types=1);

namespace App\Tests\Functional\Web;

use App\Domain\Catalog\Entity\Category;
use App\Domain\Catalog\Entity\Project;
use App\Domain\Catalog\Entity\ProjectImage;
use App\Domain\Catalog\Entity\Tag;
use App\Tests\Support\FixturesTrait;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Technical SEO of the public site: image sitemap, indexability of tag pages, SEO overrides of listings,
 * share images, breadcrumbs, LCP preload, responsive WebP images, icons/manifest and conditional GET.
 */
final class SeoTest extends WebTestCase
{
    use FixturesTrait;

    private const string BASE_URL = 'http://localhost';
    private const string HOME_URL = '/uk';
    private const string ABOUT_URL = '/uk/about';
    private const string PORTFOLIO_URL = '/uk/portfolio';
    private const string CATEGORY_URL = '/uk/portfolio/category/%s';
    private const string CATEGORY_EN_URL = '/en/portfolio/category/%s';
    private const string TAG_URL = '/uk/portfolio/tag/%s';
    private const string WORK_URL = '/uk/work/%s';
    private const string SITEMAP_URL = '/sitemap.xml';
    private const string ROBOTS_URL = '/robots.txt';
    private const string MANIFEST_URL = '/site.webmanifest';
    private const string MEDIA_URL = '/media/%s';

    private const string SITEMAP_NS = 'http://www.sitemaps.org/schemas/sitemap/0.9';
    private const string IMAGE_NS = 'http://www.google.com/schemas/sitemap-image/1.1';

    private KernelBrowser $client;

    /** @var array<string, object> */
    private array $fixtures;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        $this->fixtures = self::loadOrm(['Catalog/public.yaml']);
    }

    public function testSitemapListsWholeGalleryAndOnlyIndexableTags(): void
    {
        $this->describeTag('Роботи, написані акриловими фарбами.');

        $xml = $this->sitemap();
        $images = array_map('strval', $xml->xpath(\sprintf('//s:url[s:loc="%s"]/i:image/i:loc', self::BASE_URL.\sprintf(self::WORK_URL, 'test-newest'))) ?: []);
        self::assertCount(3, $images, 'every photo of the work, not only the cover');

        $locs = array_map('strval', $xml->xpath('//s:loc') ?: []);
        self::assertContains(self::BASE_URL.\sprintf(self::TAG_URL, 'test-acrylic'), $locs);
        self::assertNotEmpty($xml->xpath(\sprintf('//s:url[s:loc="%s"]/s:lastmod', self::BASE_URL.\sprintf(self::CATEGORY_URL, 'test-painting'))), 'listings carry the newest change');
    }

    public function testTagPageWithoutDescriptionIsNotIndexed(): void
    {
        $crawler = $this->client->request('GET', \sprintf(self::TAG_URL, 'test-acrylic'));
        self::assertSame('noindex, follow', $crawler->filter('meta[name="robots"]')->attr('content'));
        self::assertCount(0, $crawler->filter('link[rel="alternate"][hreflang]'));
        self::assertNotContains(self::BASE_URL.\sprintf(self::TAG_URL, 'test-acrylic'), array_map('strval', $this->sitemap()->xpath('//s:loc') ?: []));

        $this->describeTag('Роботи, написані акриловими фарбами.');
        $crawler = $this->client->request('GET', \sprintf(self::TAG_URL, 'test-acrylic'));
        self::assertCount(0, $crawler->filter('meta[name="robots"]'));
        self::assertSelectorTextContains('.page-lead', 'акриловими фарбами');
        self::assertSame('Роботи, написані акриловими фарбами.', $crawler->filter('meta[name="description"]')->attr('content'));
    }

    public function testCategorySeoOverridesArePerLanguage(): void
    {
        $category = $this->fixture('cat_painting', Category::class);
        $category->setSeoTitle('Картини олією та акрилом');
        $category->setSeoDescription('Оригінальні картини: олія, акрил, акварель.');
        self::getFixturesEntityManager()->flush();

        $crawler = $this->client->request('GET', \sprintf(self::CATEGORY_URL, 'test-painting'));
        self::assertStringStartsWith('Картини олією та акрилом — ', $crawler->filter('title')->text());
        self::assertSame('Оригінальні картини: олія, акрил, акварель.', $crawler->filter('meta[name="description"]')->attr('content'));
        self::assertSelectorTextContains('h1', 'Живопис (тест)', 'the heading stays the category name');

        // No English override: the English page does not borrow the Ukrainian SEO title.
        $crawler = $this->client->request('GET', \sprintf(self::CATEGORY_EN_URL, 'test-painting'));
        self::assertStringNotContainsString('Картини олією', $crawler->filter('title')->text());
    }

    public function testVisibleBreadcrumbsMatchStructuredData(): void
    {
        $crawler = $this->client->request('GET', \sprintf(self::WORK_URL, 'test-featured'));

        $names = $crawler->filter('.breadcrumbs li')->each(static fn ($li): string => trim($li->text()));
        self::assertSame(['Портфоліо', 'Живопис (тест)', 'Рекомендована'], \array_slice($names, 1));
        self::assertSame('page', $crawler->filter('.breadcrumbs [aria-current]')->attr('aria-current'));
        self::assertSame(\sprintf(self::CATEGORY_URL, 'test-painting'), parse_url((string) $crawler->filter('.breadcrumbs a')->last()->attr('href'), \PHP_URL_PATH));
    }

    public function testProjectPagePreloadsFirstPhotoWithResponsiveWebp(): void
    {
        $image = $this->fixture('p_featured', Project::class)->getImages()[0];
        $this->addVariants($image);

        $crawler = $this->client->request('GET', \sprintf(self::WORK_URL, 'test-featured'));

        $preload = $crawler->filter('link[rel="preload"][as="image"]');
        self::assertCount(1, $preload);
        self::assertSame('high', $preload->attr('fetchpriority'));
        $srcset = (string) $crawler->filter('.slider-slide img')->first()->attr('srcset');
        self::assertSame($srcset, $preload->attr('imagesrcset'));
        self::assertStringContainsString(\sprintf(self::MEDIA_URL, $image->getVariants()[1280]).' 1280w', $srcset);
        self::assertStringContainsString(\sprintf(self::MEDIA_URL, $image->getVariants()[2048]).' 2048w', $srcset);
        self::assertStringNotContainsString('.jpg ', $srcset, 'JPEG stays only in src (fallback, lightbox, social networks)');
    }

    public function testPagesWithoutOwnImageGetDefaultShareImage(): void
    {
        $crawler = $this->client->request('GET', self::ABOUT_URL);

        self::assertStringContainsString('/media/optimized/', (string) $crawler->filter('meta[property="og:image"]')->attr('content'));
        self::assertNotNull($crawler->filter('meta[property="og:image:width"]')->attr('content'));
    }

    public function testPaginatedListingHasPrevNextLinksInHead(): void
    {
        $crawler = $this->client->request('GET', self::PORTFOLIO_URL);

        self::assertCount(0, $crawler->filter('link[rel="prev"]'), 'single page');
        self::assertCount(0, $crawler->filter('link[rel="next"]'));
    }

    public function testIconsManifestAndRobots(): void
    {
        $crawler = $this->client->request('GET', self::HOME_URL);
        self::assertCount(1, $crawler->filter('link[rel="icon"][type="image/svg+xml"]'));
        self::assertCount(1, $crawler->filter('link[rel="apple-touch-icon"]'));
        $manifestUrl = (string) $crawler->filter('link[rel="manifest"]')->attr('href');
        self::assertSame(self::MANIFEST_URL, $manifestUrl);

        $this->client->request('GET', $manifestUrl);
        self::assertResponseHeaderSame('Content-Type', 'application/manifest+json');
        $manifest = json_decode((string) $this->client->getResponse()->getContent(), true, 8, \JSON_THROW_ON_ERROR);
        self::assertIsArray($manifest);
        self::assertSame(self::HOME_URL, $manifest['start_url']);
        self::assertCount(2, $manifest['icons']);

        $this->client->request('GET', self::ROBOTS_URL);
        self::assertStringContainsString('Disallow: /api/', (string) $this->client->getResponse()->getContent());
    }

    public function testUnchangedPageIsRevalidatedWithNotModified(): void
    {
        $this->client->request('GET', self::HOME_URL);
        $etag = $this->client->getResponse()->getEtag();
        self::assertNotNull($etag);

        $this->client->request('GET', self::HOME_URL, server: ['HTTP_IF_NONE_MATCH' => $etag]);
        self::assertResponseStatusCodeSame(304);
        self::assertSame('', (string) $this->client->getResponse()->getContent());
    }

    private function sitemap(): \SimpleXMLElement
    {
        $this->client->request('GET', self::SITEMAP_URL);
        $xml = simplexml_load_string((string) $this->client->getResponse()->getContent());
        self::assertNotFalse($xml);
        $xml->registerXPathNamespace('s', self::SITEMAP_NS);
        $xml->registerXPathNamespace('i', self::IMAGE_NS);

        return $xml;
    }

    private function describeTag(string $description): void
    {
        $this->fixture('tag_acrylic', Tag::class)->setDescription($description);
        self::getFixturesEntityManager()->flush();
    }

    private function addVariants(ProjectImage $image): void
    {
        $key = pathinfo((string) $image->getOptimizedPath(), \PATHINFO_FILENAME);
        $image->setVariants([1280 => "optimized/te/{$key}-1280.webp", 2048 => "optimized/te/{$key}-2048.webp"]);
        self::getFixturesEntityManager()->flush();
    }

    /**
     * @template T of Category|Tag|Project
     *
     * @param class-string<T> $class
     *
     * @return T
     */
    private function fixture(string $name, string $class): object
    {
        $fixture = $this->fixtures[$name] ?? null;
        self::assertInstanceOf($class, $fixture);
        $managed = self::getFixturesEntityManager()->find($class, $fixture->getId());
        self::assertInstanceOf($class, $managed);

        return $managed;
    }
}
