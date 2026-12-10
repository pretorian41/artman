<?php

declare(strict_types=1);

namespace App\Infrastructure\Media;

use App\Application\Media\MediaStorageInterface;

/**
 * Local disk storage (persistent volume). The root lives outside public/.
 */
final readonly class LocalMediaStorage implements MediaStorageInterface
{
    private const array ROOT_DIRECTORIES = [self::ORIGINALS, self::OPTIMIZED, self::THUMBNAILS];

    public function __construct(
        private string $mediaStorageDir,
    ) {
    }

    public function store(string $localFile, string $path): void
    {
        $target = $this->absolutePath($path);
        $this->ensureDirectory(\dirname($target));

        // Copy to a temporary file next to the target and rename atomically.
        $tmp = $target.'.'.bin2hex(random_bytes(4)).'.tmp';
        if (!@copy($localFile, $tmp)) {
            throw new \RuntimeException(\sprintf('Cannot write media file "%s".', $path));
        }
        @chmod($tmp, 0o644);

        if (!@rename($tmp, $target)) {
            @unlink($tmp);

            throw new \RuntimeException(\sprintf('Cannot write media file "%s".', $path));
        }
    }

    public function delete(string $path): void
    {
        $file = $this->absolutePath($path);
        if (is_file($file) && !@unlink($file)) {
            throw new \RuntimeException(\sprintf('Cannot delete media file "%s".', $path));
        }
    }

    public function exists(string $path): bool
    {
        return is_file($this->absolutePath($path));
    }

    public function absolutePath(string $path): string
    {
        $this->assertSafePath($path);

        return rtrim($this->mediaStorageDir, '/').'/'.$path;
    }

    private function assertSafePath(string $path): void
    {
        $segments = explode('/', $path);

        $isSafe = '' !== $path
            && !str_contains($path, "\0")
            && !str_contains($path, '\\')
            && \in_array($segments[0], self::ROOT_DIRECTORIES, true)
            && \count($segments) >= 2
            && [] === array_intersect($segments, ['', '.', '..']);

        if (!$isSafe) {
            throw new \InvalidArgumentException(\sprintf('Unsafe media path "%s".', $path));
        }
    }

    private function ensureDirectory(string $directory): void
    {
        if (!is_dir($directory) && !@mkdir($directory, 0o775, true) && !is_dir($directory)) {
            throw new \RuntimeException(\sprintf('Cannot create directory "%s".', $directory));
        }
    }
}
