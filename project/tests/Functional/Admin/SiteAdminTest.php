<?php

declare(strict_types=1);

namespace App\Tests\Functional\Admin;

use App\Domain\User\Entity\AdminUser;
use App\Tests\Support\FixturesTrait;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Admin "Site" group: editable content pages (artman/content-pages-bundle) and the contacts page,
 * checked end to end on the public site.
 */
final class SiteAdminTest extends WebTestCase
{
    use FixturesTrait;

    private const string ABOUT_ADMIN_URL = '/admin/content-page/open/about';
    private const string HOME_ADMIN_URL = '/admin/content-page/open/home';
    private const string CONTACTS_ADMIN_URL = '/admin/site-contacts/current';
    private const string UNKNOWN_PAGE_ADMIN_URL = '/admin/content-page/open/contacts';
    private const string ABOUT_URL = '/uk/about';
    private const string ABOUT_EN_URL = '/en/about';
    private const string HOME_URL = '/uk';
    private const string CONTACTS_URL = '/uk/contacts';
    private const string SITE_API_URL = '/api/v1/site';
    private const string SOCIAL_LINKS_ADMIN_URL = '/admin/social-link';
    private const string SOCIAL_LINK_NEW_ADMIN_URL = '/admin/social-link/new';
    private const string BEHANCE_URL = 'https://www.behance.net/test';
    private const string MASTODON_URL = 'https://mastodon.social/@test';

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        self::loadOrm(['User/admin.yaml', 'Catalog/public.yaml']);
        $admin = self::getFixturesEntityManager()->getRepository(AdminUser::class)->findOneBy(['email' => 'admin@test.local']);
        \assert(null !== $admin);
        $this->client->loginUser($admin);
    }

    public function testAboutPageIsEditedAndSanitized(): void
    {
        $this->client->request('GET', self::ABOUT_ADMIN_URL);
        $crawler = $this->client->followRedirect();
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('[data-controller~="rich-text"]');

        $form = $crawler->filter('#edit-Page-form')->form([
            'Page[content][uk][title]' => 'Про художницю',
            'Page[content][uk][lead]' => 'Коротко про мене.',
            'Page[content][uk][body]' => '<h1>Шлях</h1><p onclick="x()">Малюю <strong>щодня</strong>.</p><script>alert(1)</script><p><a href="javascript:alert(1)">лінк</a></p>',
            'Page[content][uk][seoDescription]' => 'Опис для пошуку.',
        ]);
        $this->client->submit($form);
        self::assertResponseRedirects();

        $crawler = $this->client->request('GET', self::ABOUT_URL);
        self::assertSelectorTextSame('h1.page-title', 'Про художницю');
        self::assertSelectorTextSame('.page-lead', 'Коротко про мене.');
        self::assertSelectorTextSame('.prose h2', 'Шлях', 'h1 in the body is demoted: the page has its own h1');
        self::assertSelectorTextSame('.prose strong', 'щодня');
        $prose = $crawler->filter('.prose')->html();
        self::assertStringNotContainsString('script', $prose);
        self::assertStringNotContainsString('onclick', $prose);
        self::assertStringNotContainsString('javascript:', $prose);
        self::assertSelectorExists('meta[name="description"][content="Опис для пошуку."]');

        // English: texts fall back to Ukrainian, SEO texts do not.
        $this->client->request('GET', self::ABOUT_EN_URL);
        self::assertSelectorTextSame('h1.page-title', 'Про художницю');
        self::assertSelectorNotExists('meta[name="description"][content="Опис для пошуку."]');
    }

    public function testHomeIntroIsEdited(): void
    {
        $this->client->request('GET', self::HOME_ADMIN_URL);
        $crawler = $this->client->followRedirect();
        self::assertResponseIsSuccessful();
        self::assertCount(0, $crawler->filter('[name="Page[content][uk][title]"]'), 'the home page has no own title');

        $this->client->submit($crawler->filter('#edit-Page-form')->form([
            'Page[content][uk][body]' => '<p>Вітаю в <em>майстерні</em>.</p>',
        ]));
        self::assertResponseRedirects();

        $this->client->request('GET', self::HOME_URL);
        self::assertSelectorTextSame('.hero-intro em', 'майстерні');

        $this->client->request('GET', self::SITE_API_URL);
        $payload = json_decode((string) $this->client->getResponse()->getContent(), true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($payload);
        $site = $payload['data'] ?? null;
        self::assertIsArray($site);
        self::assertSame('<p>Вітаю в <em>майстерні</em>.</p>', $site['introHtml'] ?? null);
        self::assertSame('Вітаю в майстерні.', $site['intro'] ?? null);
    }

    public function testContactsDetailsAndPageAreSavedTogether(): void
    {
        $this->client->request('GET', self::CONTACTS_ADMIN_URL);
        $crawler = $this->client->followRedirect();
        self::assertResponseIsSuccessful();

        $this->client->submit($crawler->filter('#edit-SiteSettings-form')->form([
            'SiteSettings[contactEmail]' => 'studio@example.com',
            'SiteSettings[location]' => 'Львів',
            'SiteSettings[contactsPage][uk][lead]' => 'Пишіть щодо співпраці та виставок.',
        ]));
        self::assertResponseRedirects();

        $this->client->request('GET', self::CONTACTS_URL);
        self::assertSelectorTextSame('.page-lead', 'Пишіть щодо співпраці та виставок.');
        self::assertSelectorExists('a[href="mailto:studio@example.com"]');
        self::assertSelectorTextContains('.contacts', 'Львів');
    }

    public function testSocialLinksAreAddedValidatedAndOrdered(): void
    {
        $crawler = $this->client->request('GET', self::SOCIAL_LINK_NEW_ADMIN_URL);
        self::assertResponseIsSuccessful();
        $this->client->submit($crawler->filter('#new-SocialLink-form')->form([
            'SocialLink[url]' => self::BEHANCE_URL,
        ]));
        self::assertResponseRedirects();

        // An explicit platform must match the URL; Mastodon accepts any instance.
        $crawler = $this->client->request('GET', self::SOCIAL_LINK_NEW_ADMIN_URL);
        $this->client->submit($crawler->filter('#new-SocialLink-form')->form([
            'SocialLink[url]' => self::MASTODON_URL,
            'SocialLink[platform]' => 'instagram',
        ]));
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('.invalid-feedback, .form-error-message', 'Instagram');
        $crawler = $this->client->request('GET', self::SOCIAL_LINK_NEW_ADMIN_URL);
        $this->client->submit($crawler->filter('#new-SocialLink-form')->form([
            'SocialLink[url]' => self::MASTODON_URL,
            'SocialLink[platform]' => 'mastodon',
            'SocialLink[label]' => 'Fediverse',
        ]));
        self::assertResponseRedirects();

        $this->client->request('GET', self::CONTACTS_URL);
        self::assertSame(['Instagram', 'Behance', 'Fediverse'], $this->socialLabels(), 'new links go last, hidden ones are skipped');

        // Move Behance up twice (past the hidden X link, which the admin list shows): a form with a CSRF token.
        foreach ([1, 2] as $step) {
            $crawler = $this->client->request('GET', self::SOCIAL_LINKS_ADMIN_URL);
            $row = $crawler->filter('tr[data-id]')->reduce(static fn ($tr): bool => str_contains($tr->text(), 'behance.net'));
            $this->client->submit($row->filter('form[action*="/move/up"]')->form());
            self::assertResponseRedirects(null, null, "move #{$step}");
        }
        $crawler = $this->client->request('GET', self::SOCIAL_LINKS_ADMIN_URL);
        $first = $crawler->filter('tr[data-id]')->first();
        self::assertStringContainsString('behance.net', $first->text());
        self::assertCount(0, $first->filter('form[action*="/move/up"]'), 'the first link has no "up" button');

        $this->client->request('GET', self::CONTACTS_URL);
        self::assertSame(['Behance', 'Instagram', 'Fediverse'], $this->socialLabels());
    }

    public function testOnlyKnownPagesOpen(): void
    {
        $this->client->request('GET', self::UNKNOWN_PAGE_ADMIN_URL);
        self::assertResponseStatusCodeSame(404);
    }

    /**
     * @return list<string>
     */
    private function socialLabels(): array
    {
        return $this->client->getCrawler()->filter('main .social-links a')->each(static fn ($a): string => trim($a->text()));
    }
}
