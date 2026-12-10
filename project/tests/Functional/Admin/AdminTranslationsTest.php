<?php

declare(strict_types=1);

namespace App\Tests\Functional\Admin;

use App\Domain\Catalog\Entity\Category;
use App\Domain\Catalog\Entity\Project;
use App\Domain\Catalog\Entity\ProjectImage;
use App\Domain\User\Entity\AdminUser;
use App\Tests\Support\FixturesTrait;
use App\Tests\Support\Urls;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Every admin page in both locales: no untranslated keys (menu.projects, project.flash.…, etc.).
 */
final class AdminTranslationsTest extends WebTestCase
{
    use FixturesTrait;

    private const string DRAFTS_URL = '/admin/project/drafts/by-year';
    private const string IMPORTS_URL = '/admin/work-import';
    private const string LOGIN_URL = '/admin/login';
    private const string PROJECTS_URL = '/admin/project';
    private const string PROJECT_NEW_URL = '/admin/project/new';
    private const string PROJECT_DETAIL_URL = '/admin/project/%s';
    private const string PROJECT_EDIT_URL = '/admin/project/%s/edit';
    private const string PROJECT_IMAGES_URL = '/admin/project-image';
    private const string PROJECT_IMAGE_EDIT_URL = '/admin/project-image/%s/edit';
    private const string CATEGORIES_URL = '/admin/category';
    private const string CATEGORY_NEW_URL = '/admin/category/new';
    private const string CATEGORY_EDIT_URL = '/admin/category/%s/edit';
    private const string TAGS_URL = '/admin/tag';
    private const string TAG_NEW_URL = '/admin/tag/new';
    private const string PUBLICATIONS_URL = '/admin/publication';
    private const string SOCIAL_ACCOUNTS_URL = '/admin/social-account/overview';
    private const string SITE_SETTINGS_URL = '/admin/site-settings/current';
    private const string SOCIAL_LINKS_URL = '/admin/social-link';
    private const string SOCIAL_LINK_NEW_URL = '/admin/social-link/new';
    private const string SITE_CONTACTS_URL = '/admin/site-contacts/current';
    private const string CONTENT_PAGE_URL = '/admin/content-page/open/%s';

    private const string KEY_PATTERN = '/\b(?:menu|login|dashboard|common|category|tag|project|gallery|image|settings|social_account|publication|drafts|work_import|site_contacts|content_page|content_pages|social_link|social_links)\.[a-z_]+(?:\.[a-z_]+)*\b/';

    /**
     * @return iterable<string, array{string}>
     */
    public static function locales(): iterable
    {
        yield 'uk' => ['uk'];
        yield 'en' => ['en'];
    }

    #[DataProvider('locales')]
    public function testEveryAdminPageIsTranslated(string $locale): void
    {
        $client = self::createClient();
        $fixtures = self::loadOrm(['User/admin.yaml', 'Catalog/catalog.yaml']);
        $admin = $fixtures['admin'];
        $project = $fixtures['project_with_images'];
        $image = $fixtures['image_1'];
        $category = $fixtures['category_painting'];
        \assert($admin instanceof AdminUser && $project instanceof Project && $category instanceof Category);
        $client->loginUser($admin);

        $client->request('GET', Urls::ADMIN_DASHBOARD_URL.'?_locale='.$locale);
        self::assertSelectorExists(\sprintf('html[lang="%s"]', $locale));

        $urls = [
            Urls::ADMIN_DASHBOARD_URL,
            self::PROJECTS_URL,
            self::PROJECT_NEW_URL,
            \sprintf(self::PROJECT_DETAIL_URL, $project->getId()),
            \sprintf(self::PROJECT_EDIT_URL, $project->getId()),
            self::PROJECT_IMAGES_URL,
            self::CATEGORIES_URL,
            self::CATEGORY_NEW_URL,
            \sprintf(self::CATEGORY_EDIT_URL, $category->getId()),
            self::TAGS_URL,
            self::TAG_NEW_URL,
            self::PUBLICATIONS_URL,
            self::SOCIAL_ACCOUNTS_URL,
            self::DRAFTS_URL,
            self::IMPORTS_URL,
            self::SOCIAL_LINKS_URL,
            self::SOCIAL_LINK_NEW_URL,
        ];
        if ($image instanceof ProjectImage) {
            $urls[] = \sprintf(self::PROJECT_IMAGE_EDIT_URL, $image->getId());
        }

        foreach ($urls as $url) {
            $crawler = $client->request('GET', $url);
            self::assertResponseIsSuccessful($url);
            $this->assertNoKeys($url, $crawler->filter('body')->html());
        }

        // Singleton pages: a stable URL that redirects to the edit form.
        $redirects = [
            self::SITE_SETTINGS_URL,
            self::SITE_CONTACTS_URL,
            \sprintf(self::CONTENT_PAGE_URL, 'home'),
            \sprintf(self::CONTENT_PAGE_URL, 'about'),
        ];
        foreach ($redirects as $url) {
            $client->request('GET', $url);
            self::assertResponseRedirects(null, null, $url);
            $crawler = $client->followRedirect();
            self::assertResponseIsSuccessful($url);
            $this->assertNoKeys($url, $crawler->filter('body')->html());
        }
    }

    public function testLoginPageIsTranslated(): void
    {
        $client = self::createClient();
        $crawler = $client->request('GET', self::LOGIN_URL);

        self::assertSelectorTextContains('button[type="submit"]', 'Увійти');
        $this->assertNoKeys('login', (string) $crawler->html());
    }

    private function assertNoKeys(string $page, string $html): void
    {
        // Attributes too: title, placeholder, aria-label, data-*-value.
        $text = html_entity_decode(strip_tags(preg_replace('/<(script|style)\b.*?<\/\1>/s', '', $html) ?? $html)).' '.implode(' ', $this->attributes($html));
        preg_match_all(self::KEY_PATTERN, $text, $matches);

        self::assertSame([], array_values(array_unique($matches[0])), "Untranslated keys on {$page}");
    }

    /**
     * @return list<string>
     */
    private function attributes(string $html): array
    {
        preg_match_all('/\s(?:title|placeholder|aria-label|data-[a-z-]+-text-value)="([^"]*)"/', $html, $matches);

        return array_map(html_entity_decode(...), $matches[1]);
    }
}
