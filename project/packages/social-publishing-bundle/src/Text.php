<?php

declare(strict_types=1);

namespace Artman\SocialPublishing;

use Artman\TranslatableText\TranslatableText;

/**
 * Publishing core texts: the `social` translation domain (translations/social+intl-icu.*.yaml).
 */
final class Text
{
    public const string DOMAIN = 'social';

    /**
     * @param array<string, string|int|float|bool|TranslatableText|null> $parameters
     */
    public static function social(string $id, array $parameters = []): TranslatableText
    {
        return new TranslatableText($id, $parameters, self::DOMAIN);
    }
}
