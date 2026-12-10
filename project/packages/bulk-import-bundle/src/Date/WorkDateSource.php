<?php

declare(strict_types=1);

namespace Artman\BulkImport\Date;

/** Where the date of a work came from (shown in the admin so recognized dates can be checked). */
enum WorkDateSource: string
{
    /** Passed explicitly in the import request. */
    case Request = 'REQUEST';
    /** EXIF DateTimeOriginal of the photo. */
    case Exif = 'EXIF';
    /** Year or date found in the file path or name. */
    case Path = 'PATH';
    /** Set by the administrator. */
    case Manual = 'MANUAL';
}
