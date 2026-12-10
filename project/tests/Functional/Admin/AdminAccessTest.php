<?php

declare(strict_types=1);

namespace App\Tests\Functional\Admin;

use App\Application\User\AdminUserService;
use App\Tests\Support\Urls;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class AdminAccessTest extends WebTestCase
{
    private const string LOGIN_URL = '/admin/login';
    private const string PROJECTS_URL = '/admin/project';
    private const string PROJECT_IMAGES_URL = '/admin/project-image';
    private const string CATEGORY_NEW_URL = '/admin/category/new';
    private const string UI_KIT_URL = '/admin/_ea_ui_kit';

    /**
     * @return iterable<array{string}>
     */
    public static function protectedUrls(): iterable
    {
        yield [Urls::ADMIN_DASHBOARD_URL];
        yield [self::PROJECTS_URL];
        yield [self::PROJECT_IMAGES_URL];
        yield [self::CATEGORY_NEW_URL];
        yield [self::UI_KIT_URL];
    }

    #[DataProvider('protectedUrls')]
    public function testAnonymousUserIsRedirectedToLogin(string $url): void
    {
        $client = self::createClient();
        $client->request('GET', $url);

        self::assertResponseRedirects(self::LOGIN_URL);
    }

    public function testAdminCanLogInWithFormAndWrongPasswordIsRejected(): void
    {
        $client = self::createClient();
        self::getContainer()->get(AdminUserService::class)->createOrUpdate('editor@test.local', 'correct-horse-battery');

        $client->request('GET', self::LOGIN_URL);
        self::assertResponseIsSuccessful();

        $client->submitForm('Увійти', ['_username' => 'editor@test.local', '_password' => 'wrong-password-123']);
        self::assertResponseRedirects(self::LOGIN_URL);
        $client->followRedirect();
        self::assertSelectorExists('.alert-danger, .invalid-feedback, .alert');

        $client->submitForm('Увійти', ['_username' => 'editor@test.local', '_password' => 'correct-horse-battery']);
        self::assertResponseRedirects(Urls::ADMIN_DASHBOARD_URL);
        $client->followRedirect();
        self::assertResponseIsSuccessful();
    }
}
