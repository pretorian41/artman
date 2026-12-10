<?php

declare(strict_types=1);

namespace Artman\Pinterest;

use Artman\TranslatableText\TranslatableText;

/** Integration texts: the `pinterest` translation domain. */
final class Text
{
    public const string DOMAIN = 'pinterest';
    public const string PLATFORM = 'Pinterest';

    /**
     * @param array<string, string|int|float|bool|TranslatableText|null> $parameters
     */
    public static function pinterest(string $id, array $parameters = []): TranslatableText
    {
        return new TranslatableText($id, $parameters, self::DOMAIN);
    }
}
