<?php

declare(strict_types=1);

namespace App\Application\Catalog;

use Symfony\Component\String\Slugger\AsciiSlugger;
use Symfony\Component\String\Slugger\SluggerInterface;

/**
 * Generates readable URL slugs from Ukrainian text and guarantees their uniqueness.
 */
final readonly class SlugGenerator
{
    private const int MAX_LENGTH = 120;

    private SluggerInterface $slugger;

    public function __construct()
    {
        $this->slugger = new AsciiSlugger('uk');
    }

    public function slugify(string $text): string
    {
        // The official Ukrainian transliteration (Cabinet of Ministers Resolution No. 55) drops the soft sign and the apostrophe.
        $text = str_replace(['ь', 'Ь', "'", '’', 'ʼ', '`'], '', $text);
        $slug = $this->slugger->slug($text)->lower()->toString();

        return rtrim(mb_substr($slug, 0, self::MAX_LENGTH), '-');
    }

    /**
     * @param callable(string): bool $exists checks whether the slug is already taken
     */
    public function unique(string $text, callable $exists, string $fallback = 'item'): string
    {
        $base = $this->slugify($text);
        if ('' === $base) {
            $base = $fallback;
        }

        $slug = $base;
        for ($suffix = 2; $exists($slug); ++$suffix) {
            $slug = $base.'-'.$suffix;
        }

        return $slug;
    }
}
