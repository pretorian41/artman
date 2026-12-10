<?php

declare(strict_types=1);

namespace Artman\SocialPublishing\Exception;

use Artman\SocialPublishing\Text;
use Artman\TranslatableText\TranslatableExceptionTrait;
use Artman\TranslatableText\TranslatableText;
use Symfony\Contracts\Translation\TranslatableInterface;

/**
 * A violated publishing business rule (invalid content, account not connected, disallowed
 * status transition). The message is safe to show to an administrator; retrying will not help.
 */
final class SocialException extends \DomainException implements TranslatableInterface
{
    use TranslatableExceptionTrait;

    /**
     * @param string $action action key: publication.action.<action>
     */
    public static function invalidTransition(string $from, string $action): self
    {
        return new self(Text::social('publication.invalid_transition', [
            'action' => Text::social('publication.action.'.$action),
            'status' => $from,
        ]));
    }

    public static function subjectNotPublishable(): self
    {
        return new self(Text::social('publication.subject_not_publishable'));
    }

    public static function accountNotConnected(string $platform): self
    {
        return new self(Text::social('publication.account_not_connected', ['platform' => $platform]));
    }

    /**
     * A violation of the platform's rules; the text lives in the integration's translation domain.
     */
    public static function invalidContent(TranslatableText $text): self
    {
        return new self($text);
    }
}
