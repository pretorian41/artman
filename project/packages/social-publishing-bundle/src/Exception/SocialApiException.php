<?php

declare(strict_types=1);

namespace Artman\SocialPublishing\Exception;

use Artman\SocialPublishing\Text;
use Artman\TranslatableText\TranslatableText;
use Symfony\Contracts\Translation\TranslatableInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * A social network API error. The message contains no tokens and is safe for the database/logs/admin.
 *
 * - retryable: temporary (network, 5xx, rate limit) — worth retrying later;
 * - authError: the token is invalid/revoked — the account must be reconnected.
 */
final class SocialApiException extends \RuntimeException implements TranslatableInterface
{
    public function __construct(
        /** Human-readable platform name (Instagram, Pinterest). */
        public readonly string $platform,
        public readonly TranslatableText $text,
        public readonly bool $retryable = false,
        public readonly bool $authError = false,
        ?\Throwable $previous = null,
    ) {
        parent::__construct((string) $text, 0, $previous);
    }

    public static function temporary(string $platform, TranslatableText $text, ?\Throwable $previous = null): self
    {
        return new self($platform, $text, retryable: true, previous: $previous);
    }

    public static function permanent(string $platform, TranslatableText $text, ?\Throwable $previous = null): self
    {
        return new self($platform, $text, previous: $previous);
    }

    public static function unauthorized(string $platform, TranslatableText $text): self
    {
        return new self($platform, Text::social('api.reconnect', ['error' => $text]), authError: true);
    }

    /**
     * A content-creating request got no response: the post may have appeared, an automatic retry
     * would create a duplicate. The administrator checks the account and retries manually.
     */
    public static function uncertain(string $platform, TranslatableText $text): self
    {
        return new self($platform, Text::social('api.uncertain', ['error' => $text]));
    }

    public function trans(TranslatorInterface $translator, ?string $locale = null): string
    {
        return $this->text->trans($translator, $locale);
    }
}
