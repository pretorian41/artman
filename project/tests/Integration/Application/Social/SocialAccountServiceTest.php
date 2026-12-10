<?php

declare(strict_types=1);

namespace App\Tests\Integration\Application\Social;

use App\Tests\Support\IntegrationTestCase;
use App\Tests\Support\SocialTestTrait;
use Artman\SocialPublishing\Entity\SocialAccount;
use Artman\SocialPublishing\Exception\SocialApiException;
use Artman\SocialPublishing\Security\TokenCipherInterface;
use Artman\SocialPublishing\Service\SocialAccountService;
use Artman\SocialPublishing\Test\FakeHttpApi;

use function Symfony\Component\Clock\now;

final class SocialAccountServiceTest extends IntegrationTestCase
{
    use SocialTestTrait;

    private const string CALLBACK_URL = 'https://example.test/callback';

    // External API endpoints matched by the fake HTTP API.
    private const string INSTAGRAM_SHORT_TOKEN_ENDPOINT = 'api.instagram.com/oauth/access_token';
    private const string INSTAGRAM_LONG_TOKEN_ENDPOINT = 'graph.instagram.com/access_token';
    private const string INSTAGRAM_PROFILE_ENDPOINT = '/me';
    private const string PINTEREST_TOKEN_ENDPOINT = '/oauth/token';
    private const string PINTEREST_USER_ACCOUNT_ENDPOINT = '/user_account';

    private SocialAccountService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = self::getService(SocialAccountService::class);
    }

    public function testConnectInstagramExchangesForLongLivedTokenAndStoresItEncrypted(): void
    {
        $api = self::fakeSocialApi()
            ->on('POST', self::INSTAGRAM_SHORT_TOKEN_ENDPOINT, ['data' => [['access_token' => 'SHORT', 'user_id' => '123', 'permissions' => 'instagram_business_basic,instagram_business_content_publish']]])
            ->on('GET', self::INSTAGRAM_LONG_TOKEN_ENDPOINT, ['access_token' => 'LONG-LIVED', 'token_type' => 'bearer', 'expires_in' => 5_184_000])
            ->on('GET', self::INSTAGRAM_PROFILE_ENDPOINT, ['user_id' => '17841400000000001', 'username' => 'yana.art']);

        $account = $this->service->connect('instagram', 'AUTH-CODE', self::CALLBACK_URL);

        self::assertSame('yana.art', $account->getUsername());
        self::assertSame('17841400000000001', $account->getExternalAccountId());
        self::assertStringNotContainsString('LONG-LIVED', $account->getEncryptedAccessToken());
        self::assertSame('LONG-LIVED', self::getService(TokenCipherInterface::class)->decrypt($account->getEncryptedAccessToken()));
        self::assertGreaterThan(now()->modify('+59 days'), $account->getAccessTokenExpiresAt());

        $exchange = FakeHttpApi::formBody($api->requests[0]);
        self::assertSame('AUTH-CODE', $exchange['code']);
        self::assertSame(self::CALLBACK_URL, $exchange['redirect_uri']);
        self::assertSame('test-ig-secret', $exchange['client_secret']);

        $row = self::getEntityManager()->getConnection()->fetchAssociative('SELECT encrypted_access_token FROM social_account WHERE platform = ?', ['instagram']);
        self::assertIsArray($row);
        self::assertStringNotContainsString('LONG-LIVED', (string) $row['encrypted_access_token']);
    }

    public function testReconnectUpdatesExistingAccount(): void
    {
        self::connectAccount('pinterest', 'OLD');
        self::fakeSocialApi()
            ->on('POST', self::PINTEREST_TOKEN_ENDPOINT, ['access_token' => 'NEW', 'refresh_token' => 'REFRESH', 'expires_in' => 2_592_000, 'refresh_token_expires_in' => 31_536_000, 'scope' => 'boards:read,pins:write'])
            ->on('GET', self::PINTEREST_USER_ACCOUNT_ENDPOINT, ['username' => 'yana_pins']);

        $this->service->connect('pinterest', 'CODE', self::CALLBACK_URL);

        $accounts = self::getEntityManager()->getRepository(SocialAccount::class)->findAll();
        self::assertCount(1, $accounts);
        self::assertSame('yana_pins', $accounts[0]->getUsername());
        self::assertSame('NEW', $this->service->credentials('pinterest')->accessToken);
    }

    public function testExpiringPinterestTokenIsRefreshedBeforeUse(): void
    {
        self::connectAccount('pinterest', 'EXPIRED', now()->modify('-1 minute'), 'REFRESH-TOKEN');
        $api = self::fakeSocialApi()->on('POST', self::PINTEREST_TOKEN_ENDPOINT, ['access_token' => 'FRESH', 'expires_in' => 2_592_000]);

        self::assertSame('FRESH', $this->service->credentials('pinterest')->accessToken);

        $body = FakeHttpApi::formBody($api->requests[0]);
        self::assertSame('refresh_token', $body['grant_type']);
        self::assertSame('REFRESH-TOKEN', $body['refresh_token']);
        // No refresh token in the response, so the old one is kept.
        self::assertNotNull(self::getEntityManager()->getRepository(SocialAccount::class)->findAll()[0]->getEncryptedRefreshToken());
    }

    public function testScheduledRefreshOnlyTouchesExpiringTokens(): void
    {
        self::connectAccount('instagram', 'IG-OLD', now()->modify('+3 days'));
        self::connectAccount('pinterest', 'PIN', now()->modify('+25 days'), 'R');
        $api = self::fakeSocialApi()->on('GET', 'refresh_access_token', ['access_token' => 'IG-NEW', 'expires_in' => 5_184_000]);

        self::assertSame(1, $this->service->refreshExpiringTokens());
        self::assertCount(1, $api->requests);
        self::assertSame('IG-NEW', $this->service->credentials('instagram')->accessToken);
    }

    public function testFailedRefreshIsRecordedOnAccount(): void
    {
        self::connectAccount('instagram', 'IG-OLD', now()->modify('+3 days'));
        self::fakeSocialApi()->on('GET', 'refresh_access_token', FakeHttpApi::error(400, ['error' => ['message' => 'Session has been invalidated', 'code' => 190]]));

        self::assertSame(0, $this->service->refreshExpiringTokens());

        $account = $this->service->account('instagram');
        self::assertNotNull($account);
        self::assertStringContainsString('Session has been invalidated', (string) $account->getLastError());
    }

    public function testExpiredTokenWithoutRefreshRequiresReconnect(): void
    {
        self::connectAccount('instagram', 'IG', now()->modify('-1 day'));
        self::fakeSocialApi()->on('GET', 'refresh_access_token', FakeHttpApi::error(400, ['error' => ['message' => 'expired', 'code' => 190]]));

        $this->expectException(SocialApiException::class);
        $this->service->credentials('instagram');
    }
}
