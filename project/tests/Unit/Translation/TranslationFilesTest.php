<?php

declare(strict_types=1);

namespace App\Tests\Unit\Translation;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

/**
 * Translation files: both locales have the same set of keys, ICU messages are valid.
 */
final class TranslationFilesTest extends TestCase
{
    private const array LOCALES = ['uk', 'en'];

    /**
     * @return iterable<string, array{string}>
     */
    public static function catalogues(): iterable
    {
        $names = [];
        foreach (glob(\dirname(__DIR__, 3).'/translations/*.yaml') ?: [] as $file) {
            $names[(string) preg_replace('/\.[a-z]{2}\.yaml$/', '', basename($file))] = true;
        }
        foreach (array_keys($names) as $name) {
            yield $name => [$name];
        }
    }

    #[DataProvider('catalogues')]
    public function testAllLocalesHaveTheSameKeys(string $catalogue): void
    {
        $keys = [];
        foreach (self::LOCALES as $locale) {
            $keys[$locale] = array_keys($this->messages($catalogue, $locale));
            sort($keys[$locale]);
        }

        self::assertNotEmpty($keys['uk']);
        self::assertSame([], array_values(array_diff($keys['uk'], $keys['en'])), 'missing in en');
        self::assertSame([], array_values(array_diff($keys['en'], $keys['uk'])), 'missing in uk');
    }

    #[DataProvider('catalogues')]
    public function testMessagesAreValid(string $catalogue): void
    {
        $isIcu = str_ends_with($catalogue, '+intl-icu');
        foreach (self::LOCALES as $locale) {
            foreach ($this->messages($catalogue, $locale) as $key => $message) {
                self::assertIsString($message, "{$catalogue}.{$locale}: {$key}");
                self::assertNotSame('', trim($message), "{$catalogue}.{$locale}: {$key} is empty");
                if ($isIcu) {
                    try {
                        new \MessageFormatter($locale, $message);
                    } catch (\IntlException $e) {
                        self::fail("{$catalogue}.{$locale}: {$key} is not valid ICU ({$e->getMessage()}): {$message}");
                    }
                }
            }
        }
    }

    /**
     * @return array<string, mixed> flat array "a.b.c" => message
     */
    private function messages(string $catalogue, string $locale): array
    {
        $file = \dirname(__DIR__, 3)."/translations/{$catalogue}.{$locale}.yaml";
        self::assertFileExists($file);

        return self::flatten((array) Yaml::parseFile($file));
    }

    /**
     * @param array<mixed> $tree
     *
     * @return array<string, mixed>
     */
    private static function flatten(array $tree, string $prefix = ''): array
    {
        $flat = [];
        foreach ($tree as $key => $value) {
            $path = $prefix.$key;
            $flat += \is_array($value) ? self::flatten($value, $path.'.') : [$path => $value];
        }

        return $flat;
    }
}
