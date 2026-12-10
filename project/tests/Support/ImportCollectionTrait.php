<?php

declare(strict_types=1);

namespace App\Tests\Support;

/**
 * The test photo collection (IMPORT_DIR from phpunit.dist.xml): files are placed at relative paths and removed after the test.
 *
 * @phpstan-require-extends \Symfony\Bundle\FrameworkBundle\Test\KernelTestCase
 */
trait ImportCollectionTrait
{
    /** Copies a generated file into the collection at $relativePath and returns that path. */
    protected static function addToCollection(string $sourceFile, string $relativePath): string
    {
        $target = self::importDir().'/'.$relativePath;
        if (!is_dir(\dirname($target))) {
            mkdir(\dirname($target), 0o775, true);
        }
        copy($sourceFile, $target);

        return $relativePath;
    }

    protected static function removeFromCollection(string $relativePath): void
    {
        @unlink(self::importDir().'/'.$relativePath);
    }

    protected static function purgeCollection(): void
    {
        $root = self::importDir();
        if (!str_contains($root, 'import_test')) {
            throw new \LogicException('Refusing to purge a non-test import directory: '.$root);
        }
        if (!is_dir($root)) {
            return;
        }
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($files as $file) {
            $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname());
        }
    }

    private static function importDir(): string
    {
        $dir = (string) getenv('IMPORT_DIR') ?: (string) ($_SERVER['IMPORT_DIR'] ?? '');
        $dir = str_replace('%kernel.project_dir%', \dirname(__DIR__, 2), $dir);
        if (!is_dir($dir)) {
            mkdir($dir, 0o775, true);
        }

        return $dir;
    }
}
