<?php

declare(strict_types=1);

namespace Artman\Instagram;

use Artman\TranslatableText\TranslatableText;

/** Integration texts: the `instagram` translation domain. */
final class Text
{
    public const string DOMAIN = 'instagram';
    public const string PLATFORM = 'Instagram';

    /**
     * @param array<string, string|int|float|bool|TranslatableText|null> $parameters
     */
    public static function instagram(string $id, array $parameters = []): TranslatableText
    {
        return new TranslatableText($id, $parameters, self::DOMAIN);
    }
}
