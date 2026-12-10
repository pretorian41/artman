<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Application\Media\MediaStorageInterface;

/**
 * Isolated test storage (MEDIA_STORAGE_DIR from .env.test): cleaned up after the test.
 *
 * @phpstan-require-extends \Symfony\Bundle\FrameworkBundle\Test\KernelTestCase
 */
trait MediaStorageTrait
{
    private ?TestImageFactory $testImages = null;

    protected function testImages(): TestImageFactory
    {
        return $this->testImages ??= new TestImageFactory(sys_get_temp_dir().'/artman-test-images');
    }

    protected static function mediaStorageDir(): string
    {
        return self::getContainer()->getParameter('app.media_storage_dir');
    }

    protected function purgeTestMedia(): void
    {
        $this->testImages?->cleanup();

        $root = self::mediaStorageDir();
        if (!str_contains($root, 'media_test')) {
            throw new \LogicException('Refusing to purge a non-test media directory: '.$root);
        }

        foreach ([MediaStorageInterface::ORIGINALS, MediaStorageInterface::OPTIMIZED, MediaStorageInterface::THUMBNAILS] as $dir) {
            foreach (glob($root.'/'.$dir.'/*/*') ?: [] as $file) {
                unlink($file);
            }
            foreach (glob($root.'/'.$dir.'/*', \GLOB_ONLYDIR) ?: [] as $shard) {
                @rmdir($shard);
            }
        }
    }
}
