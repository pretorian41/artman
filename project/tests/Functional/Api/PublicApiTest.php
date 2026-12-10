<?php

declare(strict_types=1);

namespace App\Tests\Functional\Api;

use App\Tests\Support\ApiContractTrait;
use App\Tests\Support\FixturesTrait;
use App\Tests\Support\Urls;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * /api/v1: every response is validated against the OpenAPI schema (openapi/v1.yaml).
 */
final class PublicApiTest extends WebTestCase
{
    use ApiContractTrait;
    use FixturesTrait;

    // Absolute URLs are generated against the test kernel's default host.
    private const string BASE_URL = 'http://localhost';
    private const string PROJECTS_URL = '/api/v1/projects';
    private const string PROJECT_URL = '/api/v1/projects/%s';
    private const string FEATURED_PROJECTS_URL = '/api/v1/featured-projects';
    private const string CATEGORIES_URL = '/api/v1/categories';
    private const string TAGS_URL = '/api/v1/tags';
    private const string SITE_URL = '/api/v1/site';
    private const string OPENAPI_URL = '/api/v1/openapi.yaml';
    private const string UNKNOWN_ENDPOINT_URL = '/api/v1/nothing';
    private const string UNKNOWN_VERSION_URL = '/api/v2/projects';
    private const string WORK_URL = '/uk/work/%s';
    private const string WORK_EN_URL = '/en/work/%s';

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        self::loadOrm(['Catalog/public.yaml']);
    }

    public function testProjectList(): void
    {
        $body = $this->get(self::PROJECTS_URL, 'ProjectList');

        self::assertSame(['test-newest', 'test-featured', 'test-in-hidden-category', 'test-oldest'], array_column($body['data'], 'slug'));
        self::assertSame(['page' => 1, 'perPage' => 12, 'total' => 4, 'totalPages' => 1, 'locale' => 'uk', 'filters' => ['category' => null, 'tag' => null]], $body['meta']);
        self::assertSame(['self' => self::BASE_URL.self::PROJECTS_URL.'?page=1&locale=uk', 'prev' => null, 'next' => null], $body['links']);

        $first = $body['data'][0];
        self::assertSame(self::BASE_URL.\sprintf(self::WORK_URL, 'test-newest'), $first['url']);
        self::assertSame(['slug' => 'test-design', 'name' => 'Дизайн (тест)'], $first['category']);
        // The fixture publishes at 10:00 UTC; the API returns the same instant (the offset may be anything).
        self::assertEquals(new \DateTimeImmutable('2026-03-01 10:00:00 UTC'), new \DateTimeImmutable($first['publishedAt']));
        self::assertNull($body['data'][2]['category'], 'inactive category is not exposed');
        self::assertTrue($body['data'][1]['featured']);
    }

    public function testPaginationLinksKeepFilters(): void
    {
        $body = $this->get(self::PROJECTS_URL.'?perPage=1&page=2&category=test-painting', 'ProjectList');

        self::assertSame(['test-oldest'], array_column($body['data'], 'slug'));
        self::assertSame(2, $body['meta']['totalPages']);
        self::assertSame(
            ['slug' => 'test-painting', 'name' => 'Живопис (тест)', 'description' => 'Олія, акрил та акварель.'],
            $body['meta']['filters']['category'],
        );
        self::assertSame(self::BASE_URL.self::PROJECTS_URL.'?page=1&perPage=1&category=test-painting&locale=uk', $body['links']['prev']);
        self::assertNull($body['links']['next']);
    }

    public function testPageBeyondRangeReturnsEmptyData(): void
    {
        $body = $this->get(self::PROJECTS_URL.'?page=99', 'ProjectList');

        self::assertSame([], $body['data']);
        self::assertSame(99, $body['meta']['page']);
    }

    public function testTagFilter(): void
    {
        $body = $this->get(self::PROJECTS_URL.'?tag=test-acrylic', 'ProjectList');

        self::assertSame(['test-newest', 'test-featured'], array_column($body['data'], 'slug'));
        self::assertSame(['slug' => 'test-acrylic', 'name' => 'Акрил'], $body['meta']['filters']['tag']);
    }

    public function testFeatured(): void
    {
        $body = $this->get(self::FEATURED_PROJECTS_URL.'?limit=2', 'ProjectSummaryCollection');

        self::assertSame(['test-featured', 'test-newest'], array_column($body['data'], 'slug'));
    }

    public function testProjectDetail(): void
    {
        $body = $this->get(\sprintf(self::PROJECT_URL, 'test-newest'), 'ProjectEnvelope')['data'];

        self::assertCount(3, $body['images']);
        self::assertSame([['slug' => 'test-acrylic', 'name' => 'Акрил']], $body['tags']);
        self::assertSame('Найновіша — Тестова Художниця', $body['seo']['title']);
        self::assertSame(self::BASE_URL.\sprintf(self::WORK_URL, 'test-newest'), $body['seo']['canonicalUrl']);
        self::assertSame($body['images'][0]['url'], $body['seo']['imageUrl']);
        self::assertTrue($body['seo']['indexable']);
        self::assertSame(['url', 'width', 'height'], array_keys($body['images'][0]['thumbnail']));
        self::assertSame(['medium' => null, 'heightCm' => null, 'widthCm' => null, 'depthCm' => null, 'createdOn' => null], $body['details']);
    }

    public function testSocialOnlyProjectIsReachableButNotIndexable(): void
    {
        $body = $this->get(\sprintf(self::PROJECT_URL, 'test-social-only'), 'ProjectEnvelope')['data'];

        self::assertFalse($body['seo']['indexable']);
        self::assertResponseHeaderSame('X-Robots-Tag', 'noindex');
    }

    public function testCategoriesTagsAndSite(): void
    {
        $categories = $this->get(self::CATEGORIES_URL, 'CategoryCollection')['data'];
        self::assertSame(['test-painting' => 2, 'test-design' => 1], array_column($categories, 'projectCount', 'slug'));

        $tags = $this->get(self::TAGS_URL, 'TagCollection')['data'];
        self::assertSame([['slug' => 'test-acrylic', 'name' => 'Акрил', 'projectCount' => 2]], $tags);

        $site = $this->get(self::SITE_URL, 'SiteEnvelope')['data'];
        self::assertSame('Тестова Художниця', $site['artistName']);
        self::assertSame([['network' => 'instagram', 'url' => Urls::INSTAGRAM_PROFILE_URL, 'label' => 'Instagram']], $site['social']);
        self::assertSame(['email' => 'artist@test.local', 'phone' => null, 'location' => null], $site['contacts']);
    }

    /**
     * @return iterable<string, array{string, int, ?string}>
     */
    public static function errors(): iterable
    {
        yield 'private project' => [\sprintf(self::PROJECT_URL, 'test-private'), 404, null];
        yield 'draft project' => [\sprintf(self::PROJECT_URL, 'test-draft'), 404, null];
        yield 'archived project' => [\sprintf(self::PROJECT_URL, 'test-archived'), 404, null];
        yield 'invalid slug in path' => [\sprintf(self::PROJECT_URL, 'Bad_Slug'), 404, null];
        yield 'unknown category' => [self::PROJECTS_URL.'?category=missing', 404, null];
        yield 'inactive category' => [self::PROJECTS_URL.'?category=test-hidden', 404, null];
        yield 'unknown endpoint' => [self::UNKNOWN_ENDPOINT_URL, 404, null];
        yield 'unknown version' => [self::UNKNOWN_VERSION_URL, 404, null];
        yield 'perPage too large' => [self::PROJECTS_URL.'?perPage=1000', 422, 'perPage'];
        yield 'page zero' => [self::PROJECTS_URL.'?page=0', 422, 'page'];
        yield 'page not int' => [self::PROJECTS_URL.'?page=abc', 422, 'page'];
        yield 'bad category slug' => [self::PROJECTS_URL.'?category=Bad_Slug', 422, 'category'];
        yield 'featured limit' => [self::FEATURED_PROJECTS_URL.'?limit=0', 422, 'limit'];
        yield 'unsupported locale' => [self::PROJECTS_URL.'?locale=de', 422, 'locale'];
        yield 'unsupported locale on detail' => [\sprintf(self::PROJECT_URL, 'test-newest').'?locale=fr', 422, 'locale'];
    }

    #[DataProvider('errors')]
    public function testErrorsAreProblemDetails(string $url, int $status, ?string $violatedField): void
    {
        $this->client->request('GET', $url);

        self::assertResponseStatusCodeSame($status);
        $body = self::assertResponseMatchesSchema($this->client->getResponse(), 'Problem', 'application/problem+json');
        self::assertSame($status, $body['status']);
        self::assertSame('no-store, private', $this->client->getResponse()->headers->get('Cache-Control'));
        self::assertStringNotContainsString('No route found', $body['detail'], 'internal routing details are hidden');

        if (null !== $violatedField) {
            self::assertContains($violatedField, array_column($body['violations'], 'field'));
        }
    }

    /**
     * @return iterable<string, array{string, string, string, ?string}>
     */
    public static function localizedErrors(): iterable
    {
        yield 'not found, uk' => [\sprintf(self::PROJECT_URL, 'test-private'), 'uk', 'Роботу не знайдено.', null];
        yield 'not found, en' => [\sprintf(self::PROJECT_URL, 'test-private').'?locale=en', 'en', 'Work not found.', null];
        yield 'unknown filter, en' => [self::PROJECTS_URL.'?category=missing&locale=en', 'en', 'Category or tag not found.', null];
        yield 'routing 404, en' => [self::UNKNOWN_ENDPOINT_URL.'?locale=en', 'en', 'Resource not found.', null];
        yield 'validation, uk' => [self::PROJECTS_URL.'?category=Bad_Slug', 'uk', 'Некоректні параметри запиту.', 'Некоректний slug категорії.'];
        yield 'validation, en' => [self::PROJECTS_URL.'?category=Bad_Slug&locale=en', 'en', 'Invalid request parameters.', 'Invalid category slug.'];
        yield 'unsupported locale falls back to uk' => [self::PROJECTS_URL.'?locale=de', 'uk', 'Некоректні параметри запиту.', 'Підтримувані мови: uk, en.'];
    }

    #[DataProvider('localizedErrors')]
    public function testProblemDetailsAreTranslated(string $url, string $locale, string $detail, ?string $violation): void
    {
        $this->client->request('GET', $url);

        $body = json_decode((string) $this->client->getResponse()->getContent(), true, flags: \JSON_THROW_ON_ERROR);
        self::assertResponseHeaderSame('Content-Language', $locale);
        self::assertSame($detail, $body['detail']);
        if (null !== $violation) {
            self::assertContains($violation, array_column($body['violations'], 'message'));
        }
    }

    public function testEnglishLocale(): void
    {
        $body = $this->get(\sprintf(self::PROJECT_URL, 'test-newest').'?locale=en', 'ProjectEnvelope')['data'];

        self::assertResponseHeaderSame('Content-Language', 'en');
        self::assertSame('Newest', $body['title']);
        self::assertSame('English description.', $body['description']);
        self::assertSame(self::BASE_URL.\sprintf(self::WORK_EN_URL, 'test-newest'), $body['url']);
        self::assertSame('Newest — Test Artist', $body['seo']['title']);
        self::assertSame([['slug' => 'test-acrylic', 'name' => 'Acrylic']], $body['tags']);

        $list = $this->get(self::PROJECTS_URL.'?locale=en&perPage=2', 'ProjectList');
        self::assertSame(['Newest', 'Рекомендована'], array_column($list['data'], 'title'), 'untranslated falls back to Ukrainian');
        self::assertSame('en', $list['meta']['locale']);
        self::assertStringContainsString('locale=en', (string) $list['links']['next']);

        $site = $this->get(self::SITE_URL.'?locale=en', 'SiteEnvelope')['data'];
        self::assertSame('Test Artist', $site['artistName']);
    }

    public function testMethodNotAllowed(): void
    {
        $this->client->request('POST', self::PROJECTS_URL);

        self::assertResponseStatusCodeSame(405);
        self::assertResponseHeaderSame('Allow', 'GET');
        self::assertResponseMatchesSchema($this->client->getResponse(), 'Problem', 'application/problem+json');
    }

    public function testResponsesArePublicCacheableAndSessionless(): void
    {
        $this->client->request('GET', self::PROJECTS_URL);

        self::assertStringContainsString('public', (string) $this->client->getResponse()->headers->get('Cache-Control'));
        self::assertSame([], $this->client->getResponse()->headers->getCookies());
    }

    public function testOpenApiDocumentIsServed(): void
    {
        $this->client->request('GET', self::OPENAPI_URL);

        self::assertResponseIsSuccessful();
        $response = $this->client->getResponse();
        self::assertInstanceOf(BinaryFileResponse::class, $response);
        self::assertStringStartsWith('openapi: 3.1.0', (string) file_get_contents($response->getFile()->getPathname()));
    }

    /**
     * @return array<string, mixed>
     */
    private function get(string $url, string $schema): array
    {
        $this->client->request('GET', $url);
        self::assertResponseIsSuccessful();

        return self::assertResponseMatchesSchema($this->client->getResponse(), $schema);
    }
}
