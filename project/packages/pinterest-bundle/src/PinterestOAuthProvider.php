<?php

declare(strict_types=1);

namespace Artman\Pinterest;

use Artman\SocialPublishing\Exception\SocialApiException;
use Artman\SocialPublishing\Http\ApiClient;
use Artman\SocialPublishing\OAuth\ConnectedAccount;
use Artman\SocialPublishing\OAuth\OAuthProviderInterface;
use Artman\SocialPublishing\OAuth\OAuthTokens;
use Artman\SocialPublishing\Text as SocialText;

use function Symfony\Component\Clock\now;

/**
 * The access token lives 30 days, the refresh token 1 year (refreshed via grant_type=refresh_token).
 */
final readonly class PinterestOAuthProvider implements OAuthProviderInterface
{
    public function __construct(
        private PinterestConfig $config,
        private ApiClient $api,
    ) {
    }

    public function isConfigured(): bool
    {
        return $this->config->isConfigured();
    }

    public function configurationHint(): string
    {
        return 'PINTEREST_APP_ID, PINTEREST_APP_SECRET';
    }

    public function authorizationUrl(string $state, string $redirectUri): string
    {
        return 'https://www.pinterest.com/oauth/?'.http_build_query([
            'client_id' => $this->config->appId,
            'redirect_uri' => $redirectUri,
            'response_type' => 'code',
            'scope' => PinterestConfig::SCOPES,
            'state' => $state,
        ]);
    }

    public function exchangeCode(#[\SensitiveParameter] string $code, string $redirectUri): ConnectedAccount
    {
        $tokens = $this->tokenRequest(['grant_type' => 'authorization_code', 'code' => $code, 'redirect_uri' => $redirectUri], [$code]);

        $user = $this->api->request('GET', $this->config->apiUrl('user_account'), [
            'auth_bearer' => $tokens->accessToken,
        ], [$tokens->accessToken]);
        $username = $user['username'] ?? null;
        if (!\is_string($username) || '' === $username) {
            throw SocialApiException::permanent(Text::PLATFORM, Text::pinterest('api.no_username'));
        }

        return new ConnectedAccount($username, $username, $tokens);
    }

    public function supportsRefresh(): bool
    {
        return true;
    }

    public function refresh(#[\SensitiveParameter] string $accessToken, #[\SensitiveParameter] ?string $refreshToken): OAuthTokens
    {
        if (null === $refreshToken) {
            throw SocialApiException::unauthorized(Text::PLATFORM, Text::pinterest('api.no_refresh_token'));
        }

        return $this->tokenRequest(['grant_type' => 'refresh_token', 'refresh_token' => $refreshToken], [$refreshToken, $accessToken]);
    }

    /**
     * @param array<string, string> $body
     * @param list<string>          $secrets
     */
    private function tokenRequest(array $body, array $secrets): OAuthTokens
    {
        $data = $this->api->request('POST', PinterestConfig::OAUTH_BASE.'/oauth/token', [
            'auth_basic' => [$this->config->appId, $this->config->appSecret],
            'body' => $body,
        ], [...$secrets, $this->config->appSecret]);

        $accessToken = $data['access_token'] ?? null;
        if (!\is_string($accessToken) || '' === $accessToken) {
            throw SocialApiException::permanent(Text::PLATFORM, SocialText::social('api.missing_field', ['platform' => Text::PLATFORM, 'field' => 'access_token']));
        }

        return new OAuthTokens(
            $accessToken,
            self::expiresAt($data['expires_in'] ?? null),
            \is_string($data['refresh_token'] ?? null) ? $data['refresh_token'] : null,
            self::expiresAt($data['refresh_token_expires_in'] ?? null),
            \is_string($data['scope'] ?? null) ? $data['scope'] : null,
        );
    }

    private static function expiresAt(mixed $seconds): ?\DateTimeImmutable
    {
        return is_numeric($seconds) ? now()->modify(\sprintf('+%d seconds', (int) $seconds)) : null;
    }
}
