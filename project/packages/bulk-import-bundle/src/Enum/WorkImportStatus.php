<?php

declare(strict_types=1);

namespace Artman\BulkImport\Enum;

/**
 *     QUEUED ──► PROCESSING ──► DONE        (draft created)
 *                     ├──────► DUPLICATE   (every photo is already in the portfolio)
 *                     └──────► FAILED      (file missing, unsupported format…).
 */
enum WorkImportStatus: string
{
    case Queued = 'QUEUED';
    case Processing = 'PROCESSING';
    case Done = 'DONE';
    case Duplicate = 'DUPLICATE';
    case Failed = 'FAILED';

    public function isFinished(): bool
    {
        return \in_array($this, [self::Done, self::Duplicate, self::Failed], true);
    }
}
