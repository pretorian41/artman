<?php

declare(strict_types=1);

namespace App\Tests\Support;

/**
 * Generates test images in a temporary directory.
 */
final class TestImageFactory
{
    /** @var list<string> */
    private array $files = [];

    public function __construct(
        private readonly string $directory,
    ) {
        if (!is_dir($directory)) {
            mkdir($directory, 0o775, true);
        }
    }

    /**
     * A JPEG whose left quarter is blue and the rest red. With $exifOrientation the file
     * contains an EXIF Orientation tag, like a phone photo.
     */
    public function jpeg(int $width = 400, int $height = 200, ?int $exifOrientation = null): string
    {
        $image = new \Imagick();
        $image->newImage($width, $height, 'red');
        $draw = new \ImagickDraw();
        $draw->setFillColor('blue');
        $draw->rectangle(0, 0, intdiv($width, 4) - 1, $height - 1);
        $image->drawImage($draw);
        $image->setImageFormat('jpeg');
        $blob = $image->getImageBlob();

        if (null !== $exifOrientation) {
            $blob = self::injectExifOrientation($blob, $exifOrientation);
        }

        return $this->write('jpg', $blob);
    }

    /**
     * A JPEG with EXIF DateTimeOriginal ("2019:06:12 14:30:00"), like a camera photo.
     */
    public function jpegTakenAt(string $exifDateTime): string
    {
        $image = new \Imagick();
        $image->newImage(300, 200, 'green');
        $image->setImageFormat('jpeg');

        return $this->write('jpg', self::injectExifDateTimeOriginal($image->getImageBlob(), $exifDateTime));
    }

    public function png(int $width = 300, int $height = 300, string $color = 'transparent'): string
    {
        return $this->fromImagick($width, $height, $color, 'png');
    }

    public function webp(int $width = 300, int $height = 300): string
    {
        return $this->fromImagick($width, $height, 'green', 'webp');
    }

    public function file(string $extension, string $contents): string
    {
        return $this->write($extension, $contents);
    }

    public function cleanup(): void
    {
        foreach ($this->files as $file) {
            @unlink($file);
        }
        $this->files = [];
    }

    private function fromImagick(int $width, int $height, string $color, string $format): string
    {
        $image = new \Imagick();
        $image->newImage($width, $height, $color);
        $image->setImageFormat($format);

        return $this->write($format, $image->getImageBlob());
    }

    private function write(string $extension, string $contents): string
    {
        $path = \sprintf('%s/%s.%s', $this->directory, bin2hex(random_bytes(6)), $extension);
        file_put_contents($path, $contents);
        $this->files[] = $path;

        return $path;
    }

    /**
     * Inserts an APP1/EXIF segment: IFD0 with an Exif IFD pointer (0x8769) → DateTimeOriginal (0x9003, ASCII[20]).
     */
    private static function injectExifDateTimeOriginal(string $jpeg, string $dateTime): string
    {
        $tiff = 'II*'."\x00".pack('V', 8)               // little-endian TIFF header, IFD0 offset = 8
            .pack('v', 1).pack('vvVV', 0x8769, 4, 1, 26)  // IFD0 (8..26): ExifIFDPointer, LONG → offset 26
            .pack('V', 0)
            .pack('v', 1).pack('vvVV', 0x9003, 2, 20, 44) // Exif IFD (26..44): DateTimeOriginal, ASCII[20] at 44
            .pack('V', 0)
            .str_pad($dateTime, 19)."\x00";              // value: "YYYY:MM:DD HH:MM:SS\0"
        $payload = "Exif\x00\x00".$tiff;
        $segment = "\xFF\xE1".pack('n', \strlen($payload) + 2).$payload;

        return substr($jpeg, 0, 2).$segment.substr($jpeg, 2);
    }

    /**
     * Inserts right after SOI a minimal APP1/EXIF segment with a single Orientation tag (0x0112).
     */
    private static function injectExifOrientation(string $jpeg, int $orientation): string
    {
        $tiff = 'II*'."\x00".pack('V', 8)    // little-endian TIFF header, IFD0 offset = 8
            .pack('v', 1)                     // 1 entry
            .pack('vvVvv', 0x0112, 3, 1, $orientation, 0) // Orientation, SHORT, count 1, value
            .pack('V', 0);                    // no next IFD
        $payload = "Exif\x00\x00".$tiff;
        $segment = "\xFF\xE1".pack('n', \strlen($payload) + 2).$payload;

        return substr($jpeg, 0, 2).$segment.substr($jpeg, 2);
    }
}
