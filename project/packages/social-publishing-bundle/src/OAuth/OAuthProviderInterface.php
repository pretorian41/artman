<?php

declare(strict_types=1);

namespace Artman\SocialPublishing\OAuth;

use Artman\SocialPublishing\Exception\SocialApiException;

/**
 * The platform's OAuth 2.0 Authorization Code flow (SocialIntegrationInterface::oauth()).
 */
interface OAuthProviderInterface
{
    /** Whether the platform app's client id/secret are configured. */
    public function isConfigured(): bool;

    /** Hint for the admin on which env variables to set (e.g. "INSTAGRAM_APP_ID, INSTAGRAM_APP_SECRET"). */
    public function configurationHint(): string;

    public function authorizationUrl(string $state, string $redirectUri): string;

    /**
     * @throws SocialApiException
     */
    public function exchangeCode(#[\SensitiveParameter] string $code, string $redirectUri): ConnectedAccount;

    /**
     * Whether the platform supports refreshing the token without user interaction.
     */
    public function supportsRefresh(): bool;

    /**
     * @param string  $accessToken  current access token (Instagram refreshes exactly this one)
     * @param ?string $refreshToken refresh token (Pinterest)
     *
     * @throws SocialApiException
     */
    public function refresh(#[\SensitiveParameter] string $accessToken, #[\SensitiveParameter] ?string $refreshToken): OAuthTokens;
}
