<?php

declare(strict_types=1);

namespace Artman\BulkImport\Service;

/**
 * The directory with the photo collection (mounted read-only into the containers). Requests refer to files by paths
 * relative to it; anything resolving outside (../, absolute paths, symlinks out of the tree) is rejected.
 * Files are only read — the importer copies them into media storage.
 */
final readonly class ImportDirectory
{
    public function __construct(
        /** bulk_import.directory */
        private string $root,
    ) {
    }

    public function isConfigured(): bool
    {
        return '' !== $this->root && is_dir($this->root);
    }

    /**
     * Absolute path of an existing readable file inside the directory, or null.
     */
    public function resolve(string $relativePath): ?string
    {
        // Checked before trim(), which would silently strip a NUL byte.
        if (str_contains($relativePath, "\0")) {
            return null;
        }
        $relativePath = trim($relativePath);
        if ('' === $relativePath || str_starts_with($relativePath, '/') || !$this->isConfigured()) {
            return null;
        }

        $root = realpath($this->root);
        $file = realpath($root.'/'.$relativePath);
        if (false === $root || false === $file || !str_starts_with($file, $root.\DIRECTORY_SEPARATOR) || !is_file($file) || !is_readable($file)) {
            return null;
        }

        return $file;
    }
}
