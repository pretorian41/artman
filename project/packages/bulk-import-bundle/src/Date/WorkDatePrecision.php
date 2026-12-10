<?php

declare(strict_types=1);

namespace Artman\BulkImport\Date;

/** How exact the date of a work is: a recognized "2019" is not 1 January 2019. */
enum WorkDatePrecision: string
{
    case Day = 'DAY';
    case Month = 'MONTH';
    case Year = 'YEAR';
}
