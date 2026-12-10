<?php

declare(strict_types=1);

namespace Artman\BulkImport;

use Artman\TranslatableText\TranslatableText;

/**
 * Texts of the bundle: the `bulk_import` translation domain (translations/bulk_import+intl-icu.*.yaml).
 */
final class Text
{
    public const string DOMAIN = 'bulk_import';

    /**
     * @param array<string, string|int|float|bool|TranslatableText|null> $parameters
     */
    public static function import(string $id, array $parameters = []): TranslatableText
    {
        return new TranslatableText($id, $parameters, self::DOMAIN);
    }
}
