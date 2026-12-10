<?php

declare(strict_types=1);

namespace Artman\Instagram;

use Artman\SocialPublishing\Exception\SocialApiException;
use Artman\SocialPublishing\Http\ApiClient;
use Artman\SocialPublishing\OAuth\ConnectedAccount;
use Artman\SocialPublishing\OAuth\OAuthProviderInterface;
use Artman\SocialPublishing\OAuth\OAuthTokens;
use Artman\SocialPublishing\Text as SocialText;

use function Symfony\Component\Clock\now;

/**
 * code → short-lived token (1 h) → long-lived token (60 days, refreshed via ig_refresh_token).
 */
final readonly class InstagramOAuthProvider implements OAuthProviderInterface
{
    public function __construct(
        private InstagramConfig $config,
        private ApiClient $api,
    ) {
    }

    public function isConfigured(): bool
    {
        return $this->config->isConfigured();
    }

    public function configurationHint(): string
    {
        return 'INSTAGRAM_APP_ID, INSTAGRAM_APP_SECRET';
    }

    public function authorizationUrl(string $state, string $redirectUri): string
    {
        return 'https://www.instagram.com/oauth/authorize?'.http_build_query([
            'client_id' => $this->config->appId,
            'redirect_uri' => $redirectUri,
            'response_type' => 'code',
            'scope' => InstagramConfig::SCOPES,
            'state' => $state,
        ]);
    }

    public function exchangeCode(#[\SensitiveParameter] string $code, string $redirectUri): ConnectedAccount
    {
        $secrets = [$code, $this->config->appSecret];

        $short = $this->api->request('POST', 'https://api.instagram.com/oauth/access_token', ['body' => [
            'client_id' => $this->config->appId,
            'client_secret' => $this->config->appSecret,
            'grant_type' => 'authorization_code',
            'redirect_uri' => $redirectUri,
            'code' => $code,
        ]], $secrets);
        // The response comes either as {"access_token": …} or as {"data": [{"access_token": …}]}.
        $short = \is_array($short['data'][0] ?? null) ? $short['data'][0] : $short;
        $shortToken = self::string($short, 'access_token');
        $secrets[] = $shortToken;

        $long = $this->api->request('GET', 'https://graph.instagram.com/access_token', ['query' => [
            'grant_type' => 'ig_exchange_token',
            'client_secret' => $this->config->appSecret,
            'access_token' => $shortToken,
        ]], $secrets);
        $token = self::string($long, 'access_token');
        $secrets[] = $token;

        $me = $this->api->request('GET', $this->config->graphUrl('me'), ['query' => [
            'fields' => 'user_id,username',
            'access_token' => $token,
        ]], $secrets);

        return new ConnectedAccount(
            self::string($me, 'user_id'),
            self::string($me, 'username'),
            new OAuthTokens($token, self::expiresAt($long), scopes: \is_string($short['permissions'] ?? null) ? $short['permissions'] : InstagramConfig::SCOPES),
        );
    }

    public function supportsRefresh(): bool
    {
        return true;
    }

    public function refresh(#[\SensitiveParameter] string $accessToken, #[\SensitiveParameter] ?string $refreshToken): OAuthTokens
    {
        $data = $this->api->request('GET', 'https://graph.instagram.com/refresh_access_token', ['query' => [
            'grant_type' => 'ig_refresh_token',
            'access_token' => $accessToken,
        ]], [$accessToken]);

        return new OAuthTokens(self::string($data, 'access_token'), self::expiresAt($data));
    }

    /**
     * @param array<mixed> $data
     */
    private static function expiresAt(array $data): ?\DateTimeImmutable
    {
        $seconds = $data['expires_in'] ?? null;

        return is_numeric($seconds) ? now()->modify(\sprintf('+%d seconds', (int) $seconds)) : null;
    }

    /**
     * @param array<mixed> $data
     */
    private static function string(array $data, string $key): string
    {
        $value = $data[$key] ?? null;
        if (\is_int($value)) {
            $value = (string) $value;
        }
        if (!\is_string($value) || '' === $value) {
            throw SocialApiException::permanent(Text::PLATFORM, SocialText::social('api.missing_field', ['platform' => Text::PLATFORM, 'field' => $key]));
        }

        return $value;
    }
}
