<?php

declare(strict_types=1);

namespace Artman\BulkImport\Date;

use function Symfony\Component\Clock\now;

/**
 * Date of a work, in order of trust:
 *
 * 1. the date given in the request ("2019", "2019-06", "2019-06-12");
 * 2. EXIF DateTimeOriginal of the photos (the earliest one);
 * 3. a date in the file name ("2019-06-12_sunset.jpg", "IMG_20190612_…"), otherwise a date or year in a folder
 *    name, from the deepest ("archive/2019/…"). A bare year in a file name is ignored: "DSC_2045.jpg" is a counter.
 *
 * Dates before 1950 or in the future are ignored as recognition errors.
 */
final class WorkDateDetector
{
    private const int MIN_YEAR = 1950;

    /** YYYY-MM-DD, YYYY_MM_DD, YYYY.MM.DD, YYYYMMDD (e.g. IMG_20190612_…). */
    private const string DAY_PATTERN = '/(?<!\d)((?:19|20)\d{2})[-_.]?(0[1-9]|1[0-2])[-_.]?(0[1-9]|[12]\d|3[01])(?!\d)/';
    private const string MONTH_PATTERN = '/(?<!\d)((?:19|20)\d{2})[-_.](0[1-9]|1[0-2])(?!\d)/';
    private const string YEAR_PATTERN = '/(?<!\d)((?:19|20)\d{2})(?!\d)/';

    /**
     * @param list<string> $relativePaths paths as given in the request (the first photo first)
     * @param list<string> $files         absolute paths of the same files, for EXIF
     */
    public function detect(?string $requested, array $relativePaths, array $files): ?DetectedDate
    {
        return $this->fromRequest($requested) ?? $this->fromExif($files) ?? $this->fromPaths($relativePaths);
    }

    public static function isValidRequestedDate(string $value): bool
    {
        return null !== self::parse($value, WorkDateSource::Request);
    }

    private function fromRequest(?string $requested): ?DetectedDate
    {
        return null === $requested ? null : self::parse($requested, WorkDateSource::Request);
    }

    /**
     * @param list<string> $files
     */
    private function fromExif(array $files): ?DetectedDate
    {
        $earliest = null;
        foreach ($files as $file) {
            $data = @exif_read_data($file, 'EXIF');
            $value = \is_array($data) ? ($data['DateTimeOriginal'] ?? $data['DateTimeDigitized'] ?? null) : null;
            $date = \is_string($value) ? \DateTimeImmutable::createFromFormat('!Y:m:d H:i:s', trim($value)) : false;
            if (false !== $date && self::plausible($date) && (null === $earliest || $date < $earliest)) {
                $earliest = $date;
            }
        }

        return null === $earliest ? null : new DetectedDate($earliest, WorkDatePrecision::Day, WorkDateSource::Exif);
    }

    /**
     * @param list<string> $relativePaths
     */
    private function fromPaths(array $relativePaths): ?DetectedDate
    {
        foreach ($relativePaths as $path) {
            $segments = array_reverse(explode('/', $path));
            foreach ($segments as $index => $segment) {
                $found = self::parse($segment, WorkDateSource::Path, embedded: true, allowYear: $index > 0);
                if (null !== $found) {
                    return $found;
                }
            }
        }

        return null;
    }

    /**
     * @param bool $embedded the date is part of a longer text (file name), not the whole value
     */
    private static function parse(string $value, WorkDateSource $source, bool $embedded = false, bool $allowYear = true): ?DetectedDate
    {
        $value = trim($value);
        $anchor = static fn (string $pattern): string => $embedded ? $pattern : '/^'.trim($pattern, '/').'$/';
        $patterns = [
            WorkDatePrecision::Day->value => $embedded ? self::DAY_PATTERN : '/^((?:19|20)\d{2})-(0[1-9]|1[0-2])-(0[1-9]|[12]\d|3[01])$/',
            WorkDatePrecision::Month->value => $embedded ? self::MONTH_PATTERN : '/^((?:19|20)\d{2})-(0[1-9]|1[0-2])$/',
            WorkDatePrecision::Year->value => $anchor(self::YEAR_PATTERN),
        ];
        if (!$allowYear) {
            unset($patterns[WorkDatePrecision::Year->value]);
        }

        foreach ($patterns as $precision => $pattern) {
            if (1 !== preg_match($pattern, $value, $m)) {
                continue;
            }
            $date = \DateTimeImmutable::createFromFormat('!Y-n-j', \sprintf('%d-%d-%d', $m[1], $m[2] ?? 1, $m[3] ?? 1));
            if (false !== $date && checkdate((int) ($m[2] ?? 1), (int) ($m[3] ?? 1), (int) $m[1]) && self::plausible($date)) {
                return new DetectedDate($date, WorkDatePrecision::from($precision), $source);
            }
        }

        return null;
    }

    private static function plausible(\DateTimeImmutable $date): bool
    {
        return (int) $date->format('Y') >= self::MIN_YEAR && $date <= now();
    }
}
