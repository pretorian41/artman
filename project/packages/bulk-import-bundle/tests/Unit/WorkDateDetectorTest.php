<?php

declare(strict_types=1);

namespace Artman\BulkImport\Tests\Unit;

use Artman\BulkImport\Date\WorkDateDetector;
use Artman\BulkImport\Date\WorkDatePrecision;
use Artman\BulkImport\Date\WorkDateSource;
use Artman\BulkImport\Tests\Fixtures\Collection;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

final class WorkDateDetectorTest extends TestCase
{
    use ClockSensitiveTrait;

    private Collection $collection;

    protected function setUp(): void
    {
        self::mockTime('2026-11-29 12:00:00');
        $this->collection = new Collection();
    }

    protected function tearDown(): void
    {
        $this->collection->remove();
    }

    private function taken(string $exifDateTime): string
    {
        return $this->collection->absolute($this->collection->photo(bin2hex(random_bytes(4)).'.jpg', exifDateTime: $exifDateTime));
    }

    /**
     * @return iterable<string, array{string, ?string, ?WorkDatePrecision}>
     */
    public static function requestedDates(): iterable
    {
        yield 'year' => ['2019', '2019-01-01', WorkDatePrecision::Year];
        yield 'month' => ['2019-06', '2019-06-01', WorkDatePrecision::Month];
        yield 'day' => ['2019-06-12', '2019-06-12', WorkDatePrecision::Day];
        yield 'no such month' => ['2019-13', null, null];
        yield 'no such day' => ['2019-02-30', null, null];
        yield 'too old' => ['1890', null, null];
        yield 'future' => ['2030-01-01', null, null];
        yield 'other format' => ['12.06.2019', null, null];
    }

    #[DataProvider('requestedDates')]
    public function testRequestedDate(string $requested, ?string $expected, ?WorkDatePrecision $precision): void
    {
        $date = new WorkDateDetector()->detect($requested, [], []);

        self::assertSame($expected, $date?->date->format('Y-m-d'));
        self::assertSame($precision, $date?->precision);
        self::assertSame(null === $expected ? null : WorkDateSource::Request, $date?->source);
        self::assertSame(null !== $expected, WorkDateDetector::isValidRequestedDate($requested));
    }

    /**
     * @return iterable<string, array{string, ?string, ?WorkDatePrecision}>
     */
    public static function paths(): iterable
    {
        yield 'date in file name' => ['2019-06-12_sunset.jpg', '2019-06-12', WorkDatePrecision::Day];
        yield 'phone file name' => ['camera/IMG_20190612_101010.jpg', '2019-06-12', WorkDatePrecision::Day];
        yield 'month folder' => ['2017-05/still-life.jpg', '2017-05-01', WorkDatePrecision::Month];
        yield 'year folder' => ['archive/2018/sunset.jpg', '2018-01-01', WorkDatePrecision::Year];
        yield 'deepest folder wins' => ['2015/2016/sunset.jpg', '2016-01-01', WorkDatePrecision::Year];
        yield 'counter in file name is not a year' => ['DSC_2045.jpg', null, null];
        yield 'year only in file name is ignored' => ['portraits/anna-2019.jpg', null, null];
        yield 'nothing' => ['portraits/anna.jpg', null, null];
    }

    #[DataProvider('paths')]
    public function testDateFromPath(string $path, ?string $expected, ?WorkDatePrecision $precision): void
    {
        $date = new WorkDateDetector()->detect(null, [$path], []);

        self::assertSame($expected, $date?->date->format('Y-m-d'));
        self::assertSame($precision, $date?->precision);
    }

    public function testExifBeatsPathAndTheEarliestPhotoWins(): void
    {
        $files = [$this->taken('2020:03:04 10:00:00'), $this->taken('2019:06:12 14:30:00')];

        $date = new WorkDateDetector()->detect(null, ['2015/a.jpg', '2015/b.jpg'], $files);

        self::assertSame('2019-06-12', $date?->date->format('Y-m-d'));
        self::assertSame(WorkDateSource::Exif, $date->source);
    }

    public function testRequestBeatsExif(): void
    {
        $date = new WorkDateDetector()->detect('2018', ['a.jpg'], [$this->taken('2019:06:12 14:30:00')]);

        self::assertSame(WorkDateSource::Request, $date?->source);
        self::assertSame('2018', $date->date->format('Y'));
    }

    public function testImplausibleExifFallsBackToPath(): void
    {
        $date = new WorkDateDetector()->detect(null, ['2016/a.jpg'], [$this->taken('0000:00:00 00:00:00'), $this->collection->absolute($this->collection->photo('plain.jpg'))]);

        self::assertSame(WorkDateSource::Path, $date?->source);
        self::assertSame('2016', $date->date->format('Y'));
    }
}
