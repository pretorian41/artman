<?php

declare(strict_types=1);

namespace Artman\BulkImport\Message;

/** Turn a queued WorkImport into a draft (bulk_import.transport, a dedicated worker). */
final readonly class ImportWork
{
    public function __construct(
        public string $importId,
    ) {
    }
}
