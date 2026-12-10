<?php

declare(strict_types=1);

namespace App\Tests\Unit\Translation;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Finder\Finder;

/**
 * All human-facing texts live in translations/ (app and packages). Guard: code strings, templates and JS (outside comments)
 * must contain no Cyrillic. Internal texts (logs, internal exceptions) are in English.
 */
final class NoHardcodedTextTest extends TestCase
{
    /** The transliteration table is not human-facing text. */
    private const array ALLOWED_PHP = ['src/Application/Catalog/SlugGenerator.php'];

    public function testPhpStringLiterals(): void
    {
        $found = [];
        foreach ([...$this->files('src', '*.php'), ...$this->packageFiles('src', '*.php')] as $path => $code) {
            if (\in_array($path, self::ALLOWED_PHP, true)) {
                continue;
            }
            foreach (token_get_all($code) as $token) {
                if (\is_array($token) && \in_array($token[0], [\T_CONSTANT_ENCAPSED_STRING, \T_ENCAPSED_AND_WHITESPACE], true) && self::hasCyrillic($token[1])) {
                    $found[] = "{$path}:{$token[2]} {$token[1]}";
                }
            }
        }

        self::assertSame([], $found);
    }

    public function testTwigTemplates(): void
    {
        $found = [];
        foreach ([...$this->files('templates', '*.twig'), ...$this->packageFiles('templates', '*.twig')] as $path => $code) {
            $code = preg_replace('/\{#.*?#\}/s', '', $code) ?? $code;
            foreach (explode("\n", $code) as $i => $line) {
                if (self::hasCyrillic($line)) {
                    $found[] = $path.': '.trim($line);
                }
            }
        }

        self::assertSame([], $found);
    }

    public function testJavaScript(): void
    {
        $found = [];
        foreach ($this->files('assets', '*.js', exclude: 'vendor') as $path => $code) {
            $code = preg_replace(['#/\*.*?\*/#s', '#(^|\s)//.*$#m'], '', $code) ?? $code;
            if (self::hasCyrillic($code)) {
                $found[] = $path;
            }
        }

        self::assertSame([], $found);
    }

    /**
     * @return iterable<string, string> relative path => contents
     */
    private function files(string $dir, string $pattern, ?string $exclude = null): iterable
    {
        $root = \dirname(__DIR__, 3);
        $finder = new Finder()->files()->in($root.'/'.$dir)->name($pattern);
        if (null !== $exclude) {
            $finder->exclude($exclude);
        }
        foreach ($finder as $file) {
            yield $dir.'/'.$file->getRelativePathname() => $file->getContents();
        }
    }

    /**
     * The same for packages (packages/<package>/<dir>).
     *
     * @return array<string, string>
     */
    private function packageFiles(string $dir, string $pattern): array
    {
        $files = [];
        foreach (glob(\dirname(__DIR__, 3).'/packages/*/'.$dir, \GLOB_ONLYDIR) ?: [] as $path) {
            $relative = 'packages/'.basename(\dirname($path)).'/'.$dir;
            foreach ($this->files($relative, $pattern) as $file => $code) {
                $files[$file] = $code;
            }
        }

        return $files;
    }

    private static function hasCyrillic(string $text): bool
    {
        return 1 === preg_match('/\p{Cyrillic}/u', $text);
    }
}
