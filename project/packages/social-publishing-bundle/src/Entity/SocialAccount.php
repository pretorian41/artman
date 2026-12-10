<?php

declare(strict_types=1);

namespace Artman\SocialPublishing\Entity;

use Artman\TranslatableText\TranslatableText;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;

use function Symfony\Component\Clock\now;

use Symfony\Component\Uid\Uuid;

/**
 * A social network account connected via OAuth (one per platform).
 *
 * Tokens are stored only encrypted (TokenCipherInterface); the entity neither decrypts them
 * nor returns them in plain text — that is done by Service\SocialAccountService.
 */
#[ORM\Entity]
#[ORM\Table(name: 'social_account')]
#[ORM\UniqueConstraint(name: 'uniq_social_account_platform', columns: ['platform'])]
class SocialAccount
{
    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME)]
    private Uuid $id;

    /** SocialIntegrationInterface::key(). */
    #[ORM\Column(length: 30)]
    private string $platform;

    /** Account ID on the platform (Instagram user id; Pinterest username). */
    #[ORM\Column(length: 100)]
    private string $externalAccountId;

    #[ORM\Column(length: 150)]
    private string $username;

    #[ORM\Column(type: Types::TEXT)]
    private string $encryptedAccessToken;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $encryptedRefreshToken = null;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $accessTokenExpiresAt = null;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $refreshTokenExpiresAt = null;

    #[ORM\Column(length: 500, nullable: true)]
    private ?string $scopes = null;

    /**
     * Last token refresh error (shown in the admin): TranslatableText::toArray().
     *
     * @var array<mixed>|null
     */
    #[ORM\Column(type: Types::JSON, nullable: true)]
    private ?array $lastError = null;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE)]
    private \DateTimeImmutable $connectedAt;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE)]
    private \DateTimeImmutable $updatedAt;

    public function __construct(string $platform, string $externalAccountId, string $username)
    {
        $this->id = Uuid::v7();
        $this->platform = $platform;
        $this->externalAccountId = $externalAccountId;
        $this->username = $username;
        $this->encryptedAccessToken = '';
        $this->connectedAt = $this->updatedAt = now();
    }

    /** Reconnection (the same or another account of the platform). */
    public function reconnect(string $externalAccountId, string $username): void
    {
        $this->externalAccountId = $externalAccountId;
        $this->username = $username;
        $this->connectedAt = now();
        $this->lastError = null;
        $this->touch();
    }

    public function storeTokens(
        string $encryptedAccessToken,
        ?\DateTimeImmutable $accessTokenExpiresAt,
        ?string $encryptedRefreshToken = null,
        ?\DateTimeImmutable $refreshTokenExpiresAt = null,
        ?string $scopes = null,
    ): void {
        $this->encryptedAccessToken = $encryptedAccessToken;
        $this->accessTokenExpiresAt = $accessTokenExpiresAt;
        // Some platforms do not return a new refresh token on refresh — then we keep the old one.
        if (null !== $encryptedRefreshToken) {
            $this->encryptedRefreshToken = $encryptedRefreshToken;
            $this->refreshTokenExpiresAt = $refreshTokenExpiresAt;
        }
        if (null !== $scopes) {
            $this->scopes = mb_substr($scopes, 0, 500);
        }
        $this->lastError = null;
        $this->touch();
    }

    public function recordError(TranslatableText $error): void
    {
        $this->lastError = $error->toArray();
        $this->touch();
    }

    /** The access token expires sooner than $margin from now (or has already expired). */
    public function isAccessTokenExpiring(\DateInterval $margin): bool
    {
        return null !== $this->accessTokenExpiresAt && $this->accessTokenExpiresAt <= now()->add($margin);
    }

    public function isAccessTokenExpired(): bool
    {
        return null !== $this->accessTokenExpiresAt && $this->accessTokenExpiresAt <= now();
    }

    private function touch(): void
    {
        $this->updatedAt = now();
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getPlatform(): string
    {
        return $this->platform;
    }

    public function getExternalAccountId(): string
    {
        return $this->externalAccountId;
    }

    public function getUsername(): string
    {
        return $this->username;
    }

    public function getEncryptedAccessToken(): string
    {
        return $this->encryptedAccessToken;
    }

    public function getEncryptedRefreshToken(): ?string
    {
        return $this->encryptedRefreshToken;
    }

    public function getAccessTokenExpiresAt(): ?\DateTimeImmutable
    {
        return $this->accessTokenExpiresAt;
    }

    public function getRefreshTokenExpiresAt(): ?\DateTimeImmutable
    {
        return $this->refreshTokenExpiresAt;
    }

    public function getScopes(): ?string
    {
        return $this->scopes;
    }

    public function getLastError(): ?TranslatableText
    {
        return null === $this->lastError ? null : TranslatableText::fromArray($this->lastError);
    }

    public function getConnectedAt(): \DateTimeImmutable
    {
        return $this->connectedAt;
    }

    public function getUpdatedAt(): \DateTimeImmutable
    {
        return $this->updatedAt;
    }

    public function __toString(): string
    {
        return \sprintf('%s @%s', $this->platform, $this->username);
    }
}
