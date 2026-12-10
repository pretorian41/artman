<?php

declare(strict_types=1);

namespace App\Tests\Unit\Infrastructure\Media;

use App\Infrastructure\Media\LocalMediaStorage;
use App\Infrastructure\Media\PublicMediaUrlGenerator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class LocalMediaStorageTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir().'/artman-storage-'.bin2hex(random_bytes(4));
    }

    protected function tearDown(): void
    {
        exec('rm -rf '.escapeshellarg($this->root));
    }

    public function testStoreAndDelete(): void
    {
        $source = tempnam(sys_get_temp_dir(), 'src');
        file_put_contents($source, 'data');
        $storage = new LocalMediaStorage($this->root);

        $storage->store($source, 'originals/ab/file.jpg');

        self::assertTrue($storage->exists('originals/ab/file.jpg'));
        self::assertSame('data', file_get_contents($this->root.'/originals/ab/file.jpg'));
        self::assertSame([], glob($this->root.'/originals/ab/*.tmp'), 'no temp files left');

        $storage->delete('originals/ab/file.jpg');
        self::assertFalse($storage->exists('originals/ab/file.jpg'));

        unlink($source);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function unsafePaths(): iterable
    {
        yield 'traversal' => ['originals/../../etc/passwd'];
        yield 'absolute' => ['/etc/passwd'];
        yield 'unknown root' => ['public/file.jpg'];
        yield 'root only' => ['originals'];
        yield 'empty segment' => ['originals//file.jpg'];
        yield 'null byte' => ["originals/a\0.jpg"];
        yield 'backslash' => ['originals\\..\\x'];
    }

    #[DataProvider('unsafePaths')]
    public function testUnsafePathsAreRejected(string $path): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new LocalMediaStorage($this->root)->absolutePath($path);
    }

    public function testPublicUrlsOnlyForDerivedImages(): void
    {
        $generator = new PublicMediaUrlGenerator('https://example.com/');

        self::assertSame('https://example.com/media/optimized/ab/x.jpg', $generator->publicUrl('optimized/ab/x.jpg'));
        self::assertSame('https://example.com/media/thumbnails/ab/x.webp', $generator->publicUrl('thumbnails/ab/x.webp'));

        $this->expectException(\InvalidArgumentException::class);
        $generator->publicUrl('originals/ab/x.jpg');
    }
}
