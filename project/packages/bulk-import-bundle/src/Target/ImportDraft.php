<?php

declare(strict_types=1);

namespace Artman\BulkImport\Target;

use Artman\BulkImport\Date\DetectedDate;

/**
 * What to create: one draft work with its new photos (the first is the cover).
 */
final readonly class ImportDraft
{
    /**
     * @param non-empty-list<ImportPhoto> $photos photos not yet in the application, in request order
     * @param list<string>                $tags
     */
    public function __construct(
        public string $title,
        public ?string $description,
        public array $tags,
        public array $photos,
        public ?DetectedDate $date,
    ) {
    }
}
