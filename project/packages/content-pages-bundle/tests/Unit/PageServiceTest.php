<?php

declare(strict_types=1);

namespace Artman\ContentPages\Tests\Unit;

use Artman\ContentPages\Entity\Page;
use Artman\ContentPages\Html\RichTextSanitizer;
use Artman\ContentPages\Repository\PageRepositoryInterface;
use Artman\ContentPages\Service\PageService;
use PHPUnit\Framework\TestCase;

final class PageServiceTest extends TestCase
{
    public function testEditCreatesEveryLocaleAndSaveSanitizes(): void
    {
        $repository = new InMemoryPageRepository();
        $service = new PageService($repository, new RichTextSanitizer(), ['uk', 'en'], 'uk');

        $page = $service->edit('about');
        self::assertSame(['uk', 'en'], array_keys($page->getTranslations()));

        $page->translation('uk')->setTitle('Про мене');
        $page->translation('uk')->setBody('<p>Текст<script>x</script></p>');
        $service->save($page);

        self::assertSame($page, $repository->findByKey('about'));
        self::assertSame('<p>Текст</p>', $page->translation('uk')->getBody());
    }

    public function testViewFallsBackForContentButNotForSeo(): void
    {
        $repository = new InMemoryPageRepository();
        $service = new PageService($repository, new RichTextSanitizer(), ['uk', 'en'], 'uk');
        $page = $service->edit('about');
        $page->translation('uk')->setTitle('Про мене');
        $page->translation('uk')->setBody('<p>Текст</p>');
        $page->translation('uk')->setSeoTitle('SEO UA');
        $page->translation('en')->setLead('English lead');
        $service->save($page);

        $en = $service->view('about', 'en');
        self::assertNotNull($en);
        self::assertSame('Про мене', $en->title);
        self::assertSame('English lead', $en->lead);
        self::assertSame('<p>Текст</p>', $en->bodyHtml);
        self::assertSame('Текст', $en->bodyText);
        self::assertNull($en->seoTitle);

        self::assertNull($service->view('missing', 'uk'));
    }

    public function testEnsureCreatesOnce(): void
    {
        $repository = new InMemoryPageRepository();
        $service = new PageService($repository, new RichTextSanitizer(), ['uk', 'en'], 'uk');

        $page = $service->ensure('about');
        self::assertSame($page, $repository->findByKey('about'));
        self::assertSame($page, $service->ensure('about'));
    }

    public function testInvalidKeyIsRejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new Page('About Me');
    }
}

final class InMemoryPageRepository implements PageRepositoryInterface
{
    /** @var array<string, Page> */
    private array $pages = [];

    public function findByKey(string $key): ?Page
    {
        return $this->pages[$key] ?? null;
    }

    public function save(Page $page): void
    {
        $this->pages[$page->getKey()] = $page;
    }
}
