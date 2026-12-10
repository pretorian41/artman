<?php

declare(strict_types=1);

namespace App\Application\Locale;

/**
 * Site languages. Ukrainian is the primary one: all content fields have a Ukrainian value,
 * English ones (*En) are optional and fall back to Ukrainian.
 *
 * For a third language, switch from *En fields to translation tables.
 */
enum SupportedLocale: string
{
    case Uk = 'uk';
    case En = 'en';

    public const string DEFAULT = 'uk';
    public const string ROUTE_REQUIREMENT = 'uk|en';

    public static function default(): self
    {
        return self::Uk;
    }

    /**
     * The value for this language, falling back to Ukrainian.
     */
    public function pick(?string $uk, ?string $en): ?string
    {
        if (self::En === $this && null !== $en && '' !== trim($en)) {
            return $en;
        }

        return $uk;
    }

    /** For og:locale. */
    public function ogLocale(): string
    {
        return match ($this) {
            self::Uk => 'uk_UA',
            self::En => 'en_US',
        };
    }

    /** Label in the language switcher (the URL code stays ISO 639-1: uk). */
    public function label(): string
    {
        return match ($this) {
            self::Uk => 'UA',
            self::En => 'EN',
        };
    }

    public function other(): self
    {
        return self::Uk === $this ? self::En : self::Uk;
    }
}
