<?php

declare(strict_types=1);

namespace Artman\Instagram\Tests\Unit;

use Artman\Instagram\InstagramConfig;
use Artman\Instagram\InstagramOAuthProvider;
use Artman\Instagram\MetaApiErrorParser;
use Artman\SocialPublishing\Http\ApiClient;
use Artman\SocialPublishing\Test\FakeHttpApi;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;

final class InstagramOAuthProviderTest extends TestCase
{
    private const string SHORT_LIVED_TOKEN_URL = 'api.instagram.com/oauth/access_token';
    private const string LONG_LIVED_TOKEN_URL = 'graph.instagram.com/access_token';
    private const string ME_URL = '/me';
    private const string REDIRECT_URI = 'https://site.test/callback';
    private const string AUTHORIZE_URL = 'https://www.instagram.com/oauth/authorize?';

    public function testExchangesCodeForLongLivedToken(): void
    {
        $http = new MockHttpClient();
        $api = new FakeHttpApi($http)
            ->on('POST', self::SHORT_LIVED_TOKEN_URL, ['data' => [['access_token' => 'SHORT', 'user_id' => 1, 'permissions' => 'instagram_business_basic']]])
            ->on('GET', self::LONG_LIVED_TOKEN_URL, ['access_token' => 'LONG', 'expires_in' => 5184000])
            ->on('GET', self::ME_URL, ['user_id' => '17841', 'username' => 'artist']);
        $provider = new InstagramOAuthProvider(new InstagramConfig('app-id', 'app-secret'), new ApiClient($http, 'Instagram', new MetaApiErrorParser()));

        $account = $provider->exchangeCode('CODE', self::REDIRECT_URI);

        self::assertSame('17841', $account->externalAccountId);
        self::assertSame('artist', $account->username);
        self::assertSame('LONG', $account->tokens->accessToken);
        self::assertNotNull($account->tokens->accessTokenExpiresAt);
        self::assertSame('CODE', FakeHttpApi::formBody($api->requests[0])['code']);
    }

    public function testAuthorizationUrlAndConfiguration(): void
    {
        $provider = new InstagramOAuthProvider(new InstagramConfig('app-id', ''), new ApiClient(new MockHttpClient(), 'Instagram'));

        self::assertFalse($provider->isConfigured());
        self::assertStringContainsString('INSTAGRAM_APP_SECRET', $provider->configurationHint());
        $url = $provider->authorizationUrl('STATE', self::REDIRECT_URI);
        self::assertStringStartsWith(self::AUTHORIZE_URL, $url);
        self::assertStringContainsString('state=STATE', $url);
        self::assertStringContainsString('instagram_business_content_publish', urldecode($url));
    }
}
