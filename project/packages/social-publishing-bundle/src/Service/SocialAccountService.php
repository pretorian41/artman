<?php

declare(strict_types=1);

namespace Artman\SocialPublishing\Service;

use Artman\SocialPublishing\Entity\SocialAccount;
use Artman\SocialPublishing\Exception\SocialApiException;
use Artman\SocialPublishing\Exception\SocialException;
use Artman\SocialPublishing\Integration\AccountCredentials;
use Artman\SocialPublishing\Integration\IntegrationRegistry;
use Artman\SocialPublishing\OAuth\OAuthProviderInterface;
use Artman\SocialPublishing\OAuth\OAuthTokens;
use Artman\SocialPublishing\Repository\SocialAccountRepositoryInterface;
use Artman\SocialPublishing\Security\TokenCipherInterface;
use Artman\SocialPublishing\Text;
use Psr\Log\LoggerInterface;

/**
 * Connecting accounts via OAuth, storing and refreshing tokens.
 * Tokens are decrypted only here and are never logged.
 */
final readonly class SocialAccountService
{
    /** Refresh the token in advance so that a scheduled publication does not fail on an expired one. */
    private const string REFRESH_AHEAD = 'P7D';

    public function __construct(
        private IntegrationRegistry $integrations,
        private SocialAccountRepositoryInterface $accounts,
        private TokenCipherInterface $cipher,
        private LoggerInterface $logger,
    ) {
    }

    public function provider(string $platform): OAuthProviderInterface
    {
        return $this->integrations->get($platform)->oauth();
    }

    public function isConfigured(string $platform): bool
    {
        return $this->integrations->has($platform) && $this->provider($platform)->isConfigured();
    }

    public function account(string $platform): ?SocialAccount
    {
        return $this->accounts->findByPlatform($platform);
    }

    /**
     * Completes OAuth: exchanges the code for tokens and saves the account (new or updates the existing one).
     *
     * @throws SocialApiException
     */
    public function connect(string $platform, #[\SensitiveParameter] string $code, string $redirectUri): SocialAccount
    {
        $connected = $this->provider($platform)->exchangeCode($code, $redirectUri);

        $account = $this->accounts->findByPlatform($platform);
        if (null === $account) {
            $account = new SocialAccount($platform, $connected->externalAccountId, $connected->username);
        } else {
            $account->reconnect($connected->externalAccountId, $connected->username);
        }
        $this->storeTokens($account, $connected->tokens);
        $this->accounts->save($account);

        $this->logger->info('Social account connected', ['platform' => $platform, 'username' => $connected->username]);

        return $account;
    }

    public function disconnect(string $platform): void
    {
        $account = $this->accounts->findByPlatform($platform);
        if (null !== $account) {
            $this->accounts->remove($account);
            $this->logger->info('Social account disconnected', ['platform' => $platform]);
        }
    }

    /**
     * Credentials for publishing; the token is refreshed in advance if needed.
     *
     * @throws SocialException    the account is not connected
     * @throws SocialApiException the token has expired and could not be refreshed
     */
    public function credentials(string $platform): AccountCredentials
    {
        $account = $this->accounts->findByPlatform($platform) ?? throw SocialException::accountNotConnected($this->integrations->label($platform));

        if ($account->isAccessTokenExpiring(new \DateInterval('PT1H'))) {
            $this->refresh($account);
        }
        if ($account->isAccessTokenExpired()) {
            throw SocialApiException::unauthorized($this->integrations->label($platform), Text::social('account.token_expired'));
        }

        return new AccountCredentials($account->getExternalAccountId(), $this->cipher->decrypt($account->getEncryptedAccessToken()));
    }

    /**
     * For the Scheduler: refresh tokens that expire within 7 days.
     *
     * @return int number of refreshed tokens
     */
    public function refreshExpiringTokens(): int
    {
        $refreshed = 0;
        foreach ($this->accounts->findAll() as $account) {
            if (!$account->isAccessTokenExpiring(new \DateInterval(self::REFRESH_AHEAD))) {
                continue;
            }
            try {
                $this->refresh($account);
                ++$refreshed;
            } catch (SocialApiException $e) {
                // The error is already recorded on the account; publications will fail with the same explanation.
                $this->logger->warning('Social token refresh failed', ['platform' => $account->getPlatform(), 'error' => $e->getMessage()]);
            }
        }

        return $refreshed;
    }

    /**
     * @throws SocialApiException
     */
    private function refresh(SocialAccount $account): void
    {
        $platform = $account->getPlatform();
        $provider = $this->provider($platform);
        if (!$provider->supportsRefresh()) {
            return;
        }

        $refreshToken = $account->getEncryptedRefreshToken();
        try {
            $tokens = $provider->refresh(
                $this->cipher->decrypt($account->getEncryptedAccessToken()),
                null === $refreshToken ? null : $this->cipher->decrypt($refreshToken),
            );
        } catch (SocialApiException $e) {
            $account->recordError(Text::social('account.token_refresh_failed', ['error' => $e->text]));
            $this->accounts->save($account);

            throw $e;
        }

        $this->storeTokens($account, $tokens);
        $this->accounts->save($account);
        $this->logger->info('Social token refreshed', ['platform' => $platform, 'expiresAt' => $tokens->accessTokenExpiresAt?->format(\DATE_ATOM)]);
    }

    private function storeTokens(SocialAccount $account, OAuthTokens $tokens): void
    {
        $account->storeTokens(
            $this->cipher->encrypt($tokens->accessToken),
            $tokens->accessTokenExpiresAt,
            null === $tokens->refreshToken ? null : $this->cipher->encrypt($tokens->refreshToken),
            $tokens->refreshTokenExpiresAt,
            $tokens->scopes,
        );
    }
}
