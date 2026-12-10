<?php

declare(strict_types=1);

namespace Artman\BulkImport\Tests\Fixtures;

/**
 * A temporary photo collection with generated JPEGs (optionally with EXIF DateTimeOriginal).
 */
final class Collection
{
    public readonly string $dir;

    public function __construct()
    {
        $this->dir = sys_get_temp_dir().'/artman-bulk-import-collection-'.bin2hex(random_bytes(4));
        mkdir($this->dir, 0o775, true);
    }

    /** Writes a JPEG at $path (relative) and returns $path; $seed makes the file content unique. */
    public function photo(string $path, string $seed = '', ?string $exifDateTime = null): string
    {
        $image = new \Imagick();
        $image->newImage(40, 30, 'rgb('.(crc32($path.$seed) % 256).',100,50)');
        $image->setImageFormat('jpeg');
        $blob = $image->getImageBlob();
        if (null !== $exifDateTime) {
            $blob = self::withExifDate($blob, $exifDateTime);
        }

        return $this->file($path, $blob);
    }

    public function file(string $path, string $contents): string
    {
        $target = $this->dir.'/'.$path;
        if (!is_dir(\dirname($target))) {
            mkdir(\dirname($target), 0o775, true);
        }
        file_put_contents($target, $contents);

        return $path;
    }

    public function absolute(string $path): string
    {
        return $this->dir.'/'.$path;
    }

    public function remove(): void
    {
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($this->dir, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($files as $file) {
            $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname());
        }
        rmdir($this->dir);
    }

    /** APP1/EXIF: IFD0 → Exif IFD pointer (0x8769) → DateTimeOriginal (0x9003, ASCII[20]). */
    private static function withExifDate(string $jpeg, string $dateTime): string
    {
        $tiff = 'II*'."\x00".pack('V', 8)
            .pack('v', 1).pack('vvVV', 0x8769, 4, 1, 26).pack('V', 0)
            .pack('v', 1).pack('vvVV', 0x9003, 2, 20, 44).pack('V', 0)
            .str_pad($dateTime, 19)."\x00";
        $payload = "Exif\x00\x00".$tiff;

        return substr($jpeg, 0, 2)."\xFF\xE1".pack('n', \strlen($payload) + 2).$payload.substr($jpeg, 2);
    }
}
