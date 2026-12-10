<?php

declare(strict_types=1);

namespace App\Tests\Unit\CodeStyle;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Finder\Finder;

/**
 * Code comments are written in English (application, packages, configuration, templates, assets).
 * Ukrainian is allowed only in data: translation values, test fixtures and expected strings.
 */
final class EnglishCommentsTest extends TestCase
{
    private const string PROJECT_DIR = __DIR__.'/../../..';

    /** PHP code: src, migrations, tests, config and every package (without their own vendor/). */
    private const array PHP_DIRS = ['src', 'migrations', 'tests', 'config', 'packages'];

    private const array TWIG_DIRS = ['templates', 'packages'];

    private const array YAML_DIRS = ['config', 'translations', 'tests/DataFixtures', 'packages'];

    public function testPhpComments(): void
    {
        $found = [];
        foreach ($this->files(self::PHP_DIRS, '*.php') as $path => $code) {
            foreach (token_get_all($code) as $token) {
                if (\is_array($token) && \in_array($token[0], [\T_COMMENT, \T_DOC_COMMENT], true) && self::hasCyrillic($token[1])) {
                    $found[] = "{$path}:{$token[2]}";
                }
            }
        }

        self::assertSame([], $found);
    }

    public function testTwigComments(): void
    {
        $found = [];
        foreach ($this->files(self::TWIG_DIRS, '*.twig') as $path => $code) {
            preg_match_all('/\{#.*?#\}/s', $code, $comments);
            foreach ($comments[0] as $comment) {
                if (self::hasCyrillic($comment)) {
                    $found[] = $path;
                }
            }
        }

        self::assertSame([], $found);
    }

    public function testJavaScriptAndCssComments(): void
    {
        $found = [];
        foreach ([...$this->files(['assets'], '*.js'), ...$this->files(['assets'], '*.css')] as $path => $code) {
            preg_match_all('#/\*.*?\*/|(?:^|\s)//[^\n]*#s', $code, $comments);
            foreach ($comments[0] as $comment) {
                if (self::hasCyrillic($comment)) {
                    $found[] = $path;
                }
            }
        }

        self::assertSame([], $found);
    }

    public function testYamlComments(): void
    {
        $found = [];
        foreach ($this->files(self::YAML_DIRS, '*.yaml') as $path => $code) {
            foreach (explode("\n", $code) as $index => $line) {
                // Full-line comments only: "#" inside values (hashtags) is data.
                if (str_starts_with(ltrim($line), '#') && self::hasCyrillic($line)) {
                    $found[] = $path.':'.($index + 1);
                }
            }
        }

        self::assertSame([], $found);
    }

    /**
     * @param list<string> $dirs relative to the project directory
     *
     * @return array<string, string> relative path => contents
     */
    private function files(array $dirs, string $pattern): array
    {
        $files = [];
        foreach ($dirs as $dir) {
            $finder = new Finder()->files()->in(self::PROJECT_DIR.'/'.$dir)->name($pattern)->notPath('#(^|/)(vendor|var)/#');
            foreach ($finder as $file) {
                $files[$dir.'/'.$file->getRelativePathname()] = $file->getContents();
            }
        }

        return $files;
    }

    private static function hasCyrillic(string $text): bool
    {
        return 1 === preg_match('/\p{Cyrillic}/u', $text);
    }
}
