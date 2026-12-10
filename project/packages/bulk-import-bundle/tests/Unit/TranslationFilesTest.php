<?php

declare(strict_types=1);

namespace Artman\BulkImport\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

/**
 * uk and en catalogues have the same keys; ICU messages are valid.
 */
final class TranslationFilesTest extends TestCase
{
    public function testCataloguesMatchAndAreValid(): void
    {
        foreach (['bulk_import+intl-icu', 'validators'] as $catalogue) {
            $keys = [];
            foreach (['uk', 'en'] as $locale) {
                $messages = self::flatten((array) Yaml::parseFile(\dirname(__DIR__, 2)."/translations/{$catalogue}.{$locale}.yaml"));
                $keys[$locale] = array_keys($messages);
                sort($keys[$locale]);
                foreach ($messages as $key => $message) {
                    self::assertIsString($message, "{$catalogue}.{$locale}: {$key}");
                    if (str_ends_with($catalogue, '+intl-icu')) {
                        new \MessageFormatter($locale, $message);
                    }
                }
            }
            self::assertNotEmpty($keys['uk']);
            self::assertSame($keys['uk'], $keys['en'], $catalogue);
        }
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
            $flat += \is_array($value) ? self::flatten($value, $prefix.$key.'.') : [$prefix.$key => $value];
        }

        return $flat;
    }
}
