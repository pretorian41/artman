<?php

declare(strict_types=1);

namespace App\Application\Media;

/**
 * Local photo storage. Paths are relative to the storage root,
 * e.g. "originals/ab/abcdef….jpg".
 */
interface MediaStorageInterface
{
    public const string ORIGINALS = 'originals';
    public const string OPTIMIZED = 'optimized';
    public const string THUMBNAILS = 'thumbnails';

    public function store(string $localFile, string $path): void;

    public function delete(string $path): void;

    public function exists(string $path): bool;

    /**
     * Absolute filesystem path for local processing (Imagick).
     */
    public function absolutePath(string $path): string;
}
