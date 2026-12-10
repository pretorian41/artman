<?php

declare(strict_types=1);

namespace Artman\BulkImport\Date;

final readonly class DetectedDate
{
    public function __construct(
        public \DateTimeImmutable $date,
        public WorkDatePrecision $precision,
        public WorkDateSource $source,
    ) {
    }
}
