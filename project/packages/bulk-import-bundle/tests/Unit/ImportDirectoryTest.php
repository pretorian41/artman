<?php

declare(strict_types=1);

namespace Artman\BulkImport\Tests\Unit;

use Artman\BulkImport\Service\ImportDirectory;
use Artman\BulkImport\Tests\Fixtures\Collection;
use PHPUnit\Framework\TestCase;

final class ImportDirectoryTest extends TestCase
{
    public function testResolvesOnlyReadableFilesInsideTheCollection(): void
    {
        $collection = new Collection();
        $collection->photo('2019/a.jpg');
        mkdir($collection->dir.'/folder');
        $outside = tempnam(sys_get_temp_dir(), 'outside');
        symlink((string) $outside, $collection->dir.'/link-out.jpg');
        $directory = new ImportDirectory($collection->dir);

        try {
            self::assertSame(realpath($collection->absolute('2019/a.jpg')), $directory->resolve('2019/a.jpg'));
            self::assertSame(realpath($collection->absolute('2019/a.jpg')), $directory->resolve(' 2019/../2019/a.jpg '));
            foreach (['../'.basename($collection->dir).'/2019/a.jpg/..', '/etc/passwd', '../../etc/passwd', 'missing.jpg', 'folder', '', "2019/a.jpg\0", 'link-out.jpg'] as $path) {
                self::assertNull($directory->resolve($path), $path);
            }
            self::assertFalse(new ImportDirectory('')->isConfigured());
            self::assertNull(new ImportDirectory('/nonexistent')->resolve('a.jpg'));
        } finally {
            @unlink((string) $outside);
            $collection->remove();
        }
    }
}
