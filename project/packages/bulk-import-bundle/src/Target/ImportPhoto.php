<?php

declare(strict_types=1);

namespace Artman\BulkImport\Target;

final readonly class ImportPhoto
{
    public function __construct(
        /** Absolute path of the file in the collection (read-only: copy it, never move). */
        public string $file,
        /** Path as given in the request, relative to the collection. */
        public string $path,
        /** SHA-256 of the file; store it to recognize the same photo in later imports. */
        public string $sha256,
    ) {
    }

    public function filename(): string
    {
        return basename($this->path);
    }
}
