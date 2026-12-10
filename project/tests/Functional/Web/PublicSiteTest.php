<?php

declare(strict_types=1);

namespace App\Tests\Functional\Web;

use App\Application\Catalog\ProjectService;
use App\Domain\Catalog\Entity\Project;
use App\Domain\Catalog\Repository\ProjectRepositoryInterface;
use App\Tests\Support\CatalogFixtureFactory;
use App\Tests\Support\FixturesTrait;
use App\Tests\Support\Urls;
use Artman\BulkImport\Date\WorkDatePrecision;
use Artman\BulkImport\Date\WorkDateSource;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;

final class PublicSiteTest extends WebTestCase
{
    use FixturesTrait;

    // Absolute URLs are generated against the test kernel's default host.
    private const string BASE_URL = 'http://localhost';
    private const string ROOT_URL = '/';
    private const string HOME_URL = '/uk';
    private const string HOME_EN_URL = '/en';
    private const string PORTFOLIO_URL = '/uk/portfolio';
    private const string PORTFOLIO_EN_URL = '/en/portfolio';
    private const string PORTFOLIO_PAGE_URL = '/uk/portfolio?page=%s';
    private const string PORTFOLIO_UNSUPPORTED_LOCALE_URL = '/de/portfolio';
    private const string PORTFOLIO_WITHOUT_LOCALE_URL = '/portfolio';
    private const string CATEGORY_URL = '/uk/portfolio/category/%s';
    private const string TAG_URL = '/uk/portfolio/tag/%s';
    private const string WORK_URL = '/uk/work/%s';
    private const string WORK_EN_URL = '/en/work/%s';
    private const string ABOUT_URL = '/uk/about';
    private const string ABOUT_EN_URL = '/en/about';
    private const string CONTACTS_URL = '/uk/contacts';
    private const string CONTACTS_EN_URL = '/en/contacts';
    private const string SITEMAP_URL = '/sitemap.xml';
    private const string ROBOTS_URL = '/robots.txt';

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        self::loadOrm(['Catalog/public.yaml']);
    }

    /**
     * @return iterable<array{string}>
     */
    public static function publicPages(): iterable
    {
        yield [self::HOME_URL];
        yield [self::PORTFOLIO_URL];
        yield [\sprintf(self::CATEGORY_URL, 'test-painting')];
        yield [\sprintf(self::TAG_URL, 'test-acrylic')];
        yield [\sprintf(self::WORK_URL, 'test-newest')];
        yield [self::ABOUT_URL];
        yield [self::CONTACTS_URL];
    }

    #[DataProvider('publicPages')]
    public function testPublicPagesAreCacheableAndSessionless(string $url): void
    {
        $this->client->request('GET', $url);

        self::assertResponseIsSuccessful();
        $cacheControl = (string) $this->client->getResponse()->headers->get('Cache-Control');
        self::assertStringContainsString('public', $cacheControl);
        self::assertStringContainsString('s-maxage=300', $cacheControl);
        self::assertSame([], $this->client->getResponse()->headers->getCookies(), 'public pages must not start a session');
        self::assertSelectorExists('link[rel="canonical"]');
        self::assertSelectorExists('meta[property="og:title"]');
    }

    /**
     * @return iterable<array{string}>
     */
    public static function missingPages(): iterable
    {
        yield [\sprintf(self::WORK_URL, 'test-private')];
        yield [\sprintf(self::WORK_URL, 'test-archived')];
        yield [\sprintf(self::WORK_URL, 'test-draft')];
        yield [\sprintf(self::WORK_URL, 'missing')];
        yield [\sprintf(self::WORK_URL, 'Not_A_Slug')];
        yield [\sprintf(self::CATEGORY_URL, 'test-hidden')];
        yield [\sprintf(self::TAG_URL, 'test-unused')];
        yield [\sprintf(self::PORTFOLIO_PAGE_URL, 2)];
        yield [\sprintf(self::PORTFOLIO_PAGE_URL, 0)];
        yield [\sprintf(self::PORTFOLIO_PAGE_URL, 'abc')];
        yield [self::PORTFOLIO_UNSUPPORTED_LOCALE_URL];
        yield [self::PORTFOLIO_WITHOUT_LOCALE_URL];
    }

    #[DataProvider('missingPages')]
    public function testHiddenOrUnknownContentReturns404(string $url): void
    {
        $this->client->request('GET', $url);

        self::assertResponseStatusCodeSame(404);
    }

    public function testPortfolioPageContent(): void
    {
        $crawler = $this->client->request('GET', self::PORTFOLIO_URL);

        self::assertSelectorTextContains('h1', 'Портфоліо');
        self::assertSame(
            ['Найновіша', 'Рекомендована', 'У прихованій категорії', 'Найстаріша'],
            $crawler->filter('.card-title')->each(static fn ($n): string => $n->text()),
        );
        self::assertCount(1, $crawler->filter('.card--featured'));
        self::assertSelectorTextContains('.chips', 'Живопис (тест)');
        self::assertSelectorNotExists('.pagination');
        // Thumbnails: lazy, with dimensions and srcset.
        $img = $crawler->filter('.card img')->last();
        self::assertSame('lazy', $img->attr('loading'));
        self::assertNotEmpty($img->attr('srcset'));
        self::assertNotEmpty($img->attr('width'));
    }

    public function testProjectPageSeo(): void
    {
        $crawler = $this->client->request('GET', \sprintf(self::WORK_URL, 'test-newest'));

        self::assertSelectorTextContains('h1', 'Найновіша');
        self::assertSame('Найновіша — Тестова Художниця', $crawler->filter('title')->text());
        self::assertSame(self::BASE_URL.\sprintf(self::WORK_URL, 'test-newest'), $crawler->filter('link[rel="canonical"]')->attr('href'));
        // Media URLs are built from DEFAULT_URI (stable absolute URLs for social media), not from the request host.
        self::assertMatchesRegularExpression('#^https?://[^/]+/media/optimized/#', (string) $crawler->filter('meta[property="og:image"]')->attr('content'));
        self::assertSame('article', $crawler->filter('meta[property="og:type"]')->attr('content'));
        self::assertSelectorNotExists('meta[name="robots"]');
        self::assertCount(3, $crawler->filter('.slider-slide img'));
        // Slider: slides with anchors, thumbnails linking to them, the first one current; lightbox links stay.
        self::assertSame(['photo-1', 'photo-2', 'photo-3'], $crawler->filter('.slider-slide')->each(static fn ($n): string => (string) $n->attr('id')));
        self::assertSame(['#photo-1', '#photo-2', '#photo-3'], $crawler->filter('.slider-thumb')->each(static fn ($n): string => (string) $n->attr('href')));
        self::assertSame('true', $crawler->filter('.slider-thumb')->first()->attr('aria-current'));
        self::assertCount(3, $crawler->filter('.slider-slide a[data-lightbox-target="link"]'));
        self::assertSame('lazy', $crawler->filter('.slider-slide img')->eq(1)->attr('loading'));
        self::assertSelectorTextContains('.tags', '#Акрил');
        self::assertSelectorTextContains('.project-date', '1 березня 2026');

        // Structured data: see testStructuredDataGraph().
    }

    public function testArtworkDetails(): void
    {
        $project = self::getContainer()->get(ProjectRepositoryInterface::class)->findViewableBySlug('test-newest');
        \assert($project instanceof Project);
        $project->setMedium('Акрил, полотно');
        $project->setMediumEn('Acrylic on canvas');
        $project->setHeightCm('60');
        $project->setWidthCm('80,5');
        $project->assignWorkDate(new \DateTimeImmutable('2024-03-15'), WorkDatePrecision::Month, WorkDateSource::Manual);
        self::getFixturesEntityManager()->flush();

        $crawler = $this->client->request('GET', \sprintf(self::WORK_URL, 'test-newest'));
        self::assertSelectorTextContains('.artwork-details', 'Акрил, полотно');
        self::assertSelectorTextContains('.artwork-details', '60 × 80,5 см');
        // The date under the title is when the work was made, with its precision (month), not the publication date.
        self::assertSelectorTextContains('.project-date', 'березень 2024');
        self::assertSame('2024-03', $crawler->filter('.project-date time')->attr('datetime'));

        $artwork = $this->jsonLd($crawler)['VisualArtwork'];
        self::assertSame('Акрил, полотно', $artwork['artMedium']);
        self::assertSame('2024-03', $artwork['dateCreated']);
        self::assertSame(['@type' => 'QuantitativeValue', 'value' => 80.5, 'unitCode' => 'CMT'], $artwork['width']);
        self::assertArrayNotHasKey('depth', $artwork);

        // The English page does not borrow the Ukrainian medium.
        $this->client->request('GET', \sprintf(self::WORK_EN_URL, 'test-newest'));
        self::assertSelectorTextContains('.artwork-details', 'Acrylic on canvas');
        self::assertSelectorTextContains('.artwork-details', '60 × 80.5 cm');
        self::assertSelectorTextContains('.project-date', 'March 2024');
    }

    public function testSocialOnlyWorkIsReachableButNotIndexed(): void
    {
        $crawler = $this->client->request('GET', \sprintf(self::WORK_URL, 'test-social-only'));

        self::assertResponseIsSuccessful();
        self::assertSame('noindex', $crawler->filter('meta[name="robots"]')->attr('content'));
        self::assertResponseHeaderSame('X-Robots-Tag', 'noindex');

        $this->client->request('GET', self::SITEMAP_URL);
        self::assertStringNotContainsString('test-social-only', (string) $this->client->getResponse()->getContent());
    }

    public function testUserContentIsEscapedExactlyOnce(): void
    {
        $project = CatalogFixtureFactory::published('Кав\'ярня "Зерно" <script>alert(1)</script>', 'test-xss', '2026-03-05 10:00');
        $project->setDescription("Опис з <img src=x onerror=alert(1)>\n\nДругий абзац");
        self::getContainer()->get(ProjectService::class)->save($project);

        $this->client->request('GET', \sprintf(self::WORK_URL, 'test-xss'));
        $html = (string) $this->client->getResponse()->getContent();

        self::assertStringNotContainsString('<script>alert(1)', $html);
        self::assertStringNotContainsString('<img src=x', $html);
        self::assertStringNotContainsString('&amp;#039;', $html, 'no double escaping');
        self::assertStringNotContainsString('&amp;quot;', $html, 'no double escaping');
        self::assertStringContainsString('<title>Кав&#039;ярня &quot;Зерно&quot; &lt;script&gt;alert(1)&lt;/script&gt; — Тестова Художниця</title>', $html);
        // JSON-LD: "</script>" inside a value does not close the tag.
        self::assertStringContainsString('<script>', $html);
        self::assertSame(1, substr_count($html, '<p>Опис з'));
    }

    public function testAboutAndContactsUseSiteSettings(): void
    {
        $crawler = $this->client->request('GET', self::ABOUT_URL);
        self::assertSame(['Перший абзац.Другий рядок.', 'Другий абзац.'], $crawler->filter('.prose p')->each(static fn ($n): string => $n->text()));
        self::assertCount(1, $crawler->filter('.prose p br'));

        $this->client->request('GET', self::CONTACTS_URL);
        self::assertSelectorExists('a[href="mailto:artist@test.local"]');
        self::assertSelectorExists(\sprintf('.social-links a[href="%s"] svg.social-icon', Urls::INSTAGRAM_PROFILE_URL));
        self::assertSelectorNotExists('.social-links a[href*="x.com"]', 'hidden links are not shown');
    }

    public function testSitemapAndRobots(): void
    {
        $this->client->request('GET', self::SITEMAP_URL);
        self::assertResponseHeaderSame('Content-Type', 'application/xml; charset=UTF-8');

        $xml = simplexml_load_string((string) $this->client->getResponse()->getContent());
        self::assertNotFalse($xml);
        $xml->registerXPathNamespace('s', 'http://www.sitemaps.org/schemas/sitemap/0.9');
        $locs = array_map('strval', $xml->xpath('//s:loc') ?: []);

        self::assertContains(self::BASE_URL.\sprintf(self::WORK_URL, 'test-newest'), $locs);
        self::assertContains(self::BASE_URL.\sprintf(self::WORK_EN_URL, 'test-newest'), $locs);
        $xml->registerXPathNamespace('x', 'http://www.w3.org/1999/xhtml');
        self::assertCount(3, $xml->xpath(\sprintf('//s:url[s:loc="%s"]/x:link', self::BASE_URL.\sprintf(self::WORK_EN_URL, 'test-newest'))) ?: [], 'uk, en, x-default');
        self::assertContains(self::BASE_URL.\sprintf(self::CATEGORY_URL, 'test-painting'), $locs);
        foreach (['test-private', 'test-archived', 'test-draft', 'test-social-only', 'test-hidden'] as $hidden) {
            self::assertEmpty(array_filter($locs, static fn (string $l): bool => str_contains($l, $hidden)), $hidden);
        }

        $this->client->request('GET', self::ROBOTS_URL);
        $robots = (string) $this->client->getResponse()->getContent();
        self::assertStringContainsString('Disallow: '.Urls::ADMIN_DASHBOARD_URL, $robots);
        self::assertStringContainsString('Sitemap: '.self::BASE_URL.self::SITEMAP_URL, $robots);
    }

    public function testPaginationLinksAndCanonical(): void
    {
        for ($i = 1; $i <= 12; ++$i) {
            self::getFixturesEntityManager()->persist(CatalogFixtureFactory::published("Ще {$i}", "test-more-{$i}", '2025-12-'.str_pad((string) $i, 2, '0', \STR_PAD_LEFT).' 10:00', null, 'PUBLIC', false, [], 1));
        }
        self::getFixturesEntityManager()->flush();

        $crawler = $this->client->request('GET', self::PORTFOLIO_URL);
        self::assertCount(12, $crawler->filter('.card'));
        self::assertSame(\sprintf(self::PORTFOLIO_PAGE_URL, 2), $crawler->filter('.pagination a[rel="next"]')->attr('href'));

        $crawler = $this->client->request('GET', \sprintf(self::PORTFOLIO_PAGE_URL, 2));
        self::assertResponseIsSuccessful();
        self::assertCount(4, $crawler->filter('.card'));
        self::assertSame(self::BASE_URL.\sprintf(self::PORTFOLIO_PAGE_URL, 2), $crawler->filter('link[rel="canonical"]')->attr('href'));
        self::assertSame(self::PORTFOLIO_URL, $crawler->filter('.pagination a[rel="prev"]')->attr('href'), 'page 1 has no ?page=1');
        self::assertStringContainsString('сторінка 2', $crawler->filter('title')->text());
    }

    public function testRootRedirectsByAcceptLanguage(): void
    {
        $this->client->request('GET', self::ROOT_URL, server: ['HTTP_ACCEPT_LANGUAGE' => 'en-GB,en;q=0.9']);
        self::assertResponseRedirects(self::HOME_EN_URL, 302);
        self::assertStringContainsString('Accept-Language', (string) $this->client->getResponse()->headers->get('Vary'));

        $this->client->request('GET', self::ROOT_URL, server: ['HTTP_ACCEPT_LANGUAGE' => 'de-DE']);
        self::assertResponseRedirects(self::HOME_URL, 302);
    }

    public function testEnglishPageIsTranslatedWithHreflang(): void
    {
        $crawler = $this->client->request('GET', \sprintf(self::WORK_EN_URL, 'test-newest'));

        self::assertResponseIsSuccessful();
        self::assertSame('en', $crawler->filter('html')->attr('lang'));
        self::assertSame('Newest — Test Artist', $crawler->filter('title')->text());
        self::assertSelectorTextContains('.project-date', 'March 1, 2026');
        self::assertSelectorTextContains('.site-nav', 'Portfolio');
        self::assertSame('en_US', $crawler->filter('meta[property="og:locale"]')->attr('content'));
        self::assertSame(self::BASE_URL.\sprintf(self::WORK_EN_URL, 'test-newest'), $crawler->filter('link[rel="canonical"]')->attr('href'));
        self::assertSame(self::BASE_URL.\sprintf(self::WORK_URL, 'test-newest'), $crawler->filter('link[hreflang="uk"]')->attr('href'));
        self::assertSame(self::BASE_URL.\sprintf(self::WORK_URL, 'test-newest'), $crawler->filter('link[hreflang="x-default"]')->attr('href'));
        self::assertSame(self::BASE_URL.\sprintf(self::WORK_URL, 'test-newest'), $crawler->filter('a.lang-switch')->attr('href'));
        self::assertSame('UA', $crawler->filter('a.lang-switch')->text());
    }

    public function testUntranslatedContentFallsBackToUkrainian(): void
    {
        $crawler = $this->client->request('GET', self::PORTFOLIO_EN_URL);

        self::assertSame(['Newest', 'Рекомендована', 'У прихованій категорії', 'Найстаріша'], $crawler->filter('.card-title')->each(static fn ($n): string => $n->text()));
        self::assertSelectorTextContains('h1', 'Portfolio');
    }

    /**
     * @return iterable<string, array{string, int, string}> URL, number of crumbs, home page of its language
     */
    public static function pagesWithBreadcrumbs(): iterable
    {
        yield 'portfolio' => [self::PORTFOLIO_URL, 2, self::HOME_URL];
        yield 'category' => [\sprintf(self::CATEGORY_URL, 'test-painting'), 3, self::HOME_URL];
        yield 'tag' => [\sprintf(self::TAG_URL, 'test-acrylic'), 3, self::HOME_URL];
        yield 'work' => [\sprintf(self::WORK_URL, 'test-newest'), 4, self::HOME_URL];
        yield 'work en' => [\sprintf(self::WORK_EN_URL, 'test-newest'), 4, self::HOME_EN_URL];
        yield 'about' => [self::ABOUT_URL, 2, self::HOME_URL];
        yield 'about en' => [self::ABOUT_EN_URL, 2, self::HOME_EN_URL];
        yield 'contacts' => [self::CONTACTS_URL, 2, self::HOME_URL];
        yield 'contacts en' => [self::CONTACTS_EN_URL, 2, self::HOME_EN_URL];
    }

    /**
     * Every inner page shows the same breadcrumbs, in the same place, as its BreadcrumbList for search engines.
     */
    #[DataProvider('pagesWithBreadcrumbs')]
    public function testBreadcrumbsAreTheSameEverywhere(string $url, int $count, string $home): void
    {
        $crawler = $this->client->request('GET', $url);
        self::assertResponseIsSuccessful();

        $nav = $crawler->filter('main .page-header > nav.breadcrumbs:first-child');
        self::assertCount(1, $nav, 'breadcrumbs open the page header');
        $items = $nav->filter('li');
        self::assertCount($count, $items);

        $list = $this->jsonLd($crawler)['BreadcrumbList'] ?? null;
        self::assertIsArray($list, 'structured data has a BreadcrumbList');

        $visible = $items->each(static fn ($li): array => [trim($li->text()), $li->filter('a')->count() > 0 ? $li->filter('a')->attr('href') : null]);
        $expected = array_map(static fn (array $e): array => [$e['name'], $e['item']], $list['itemListElement']);
        $expected[\count($expected) - 1][1] = null; // the current page is not a link

        self::assertSame($expected, $visible);
        self::assertSame(self::BASE_URL.$home, $visible[0][1], 'the first crumb is the home page of the same language');
        self::assertCount(1, $nav->filter('[aria-current="page"]'));
    }

    public function testHomeHasNoBreadcrumbs(): void
    {
        $crawler = $this->client->request('GET', self::HOME_URL);
        self::assertCount(0, $crawler->filter('.breadcrumbs'));
    }

    public function testStructuredDataGraph(): void
    {
        $home = $this->jsonLd($this->client->request('GET', self::HOME_EN_URL));
        self::assertSame(['WebSite', 'Person'], array_keys($home));
        self::assertSame('Test Artist', $home['Person']['name']);
        self::assertSame([Urls::INSTAGRAM_PROFILE_URL], $home['Person']['sameAs']);
        self::assertSame($home['Person']['@id'], $home['WebSite']['publisher']['@id']);

        $project = $this->jsonLd($this->client->request('GET', \sprintf(self::WORK_URL, 'test-newest')));
        self::assertSame(['VisualArtwork', 'Person', 'BreadcrumbList'], array_keys($project));
        self::assertSame($project['Person']['@id'], $project['VisualArtwork']['creator']['@id']);
        self::assertCount(3, $project['VisualArtwork']['image']);
        self::assertSame('ImageObject', $project['VisualArtwork']['image'][0]['@type']);
        self::assertSame(
            ['Тестова Художниця', 'Портфоліо', 'Дизайн (тест)', 'Найновіша'],
            array_column($project['BreadcrumbList']['itemListElement'], 'name'),
        );

        $portfolio = $this->jsonLd($this->client->request('GET', \sprintf(self::CATEGORY_URL, 'test-painting')));
        self::assertSame('CollectionPage', $portfolio['CollectionPage']['@type']);
        self::assertSame(2, $portfolio['CollectionPage']['mainEntity']['numberOfItems']);

        self::assertArrayHasKey('ProfilePage', $this->jsonLd($this->client->request('GET', self::ABOUT_EN_URL)));
        self::assertArrayHasKey('ContactPage', $this->jsonLd($this->client->request('GET', self::CONTACTS_EN_URL)));
    }

    public function testPublicPagesRejectNonGetMethods(): void
    {
        $this->client->request('POST', \sprintf(self::WORK_URL, 'test-newest'));

        self::assertResponseStatusCodeSame(405);
    }

    /**
     * Nodes of all JSON-LD scripts of a page (pages emit their own graph; the layout adds the BreadcrumbList), by @var.
     *
     * @return array<string, array<string, mixed>>
     */
    private function jsonLd(Crawler $crawler): array
    {
        $nodes = [];
        foreach ($crawler->filter('script[type="application/ld+json"]') as $script) {
            $json = json_decode((string) $script->textContent, true, flags: \JSON_THROW_ON_ERROR);
            self::assertIsArray($json);
            self::assertSame('https://schema.org', $json['@context']);
            $nodes = [...$nodes, ...$json['@graph']];
        }

        return array_column($nodes, null, '@type');
    }
}
