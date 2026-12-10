<?php

declare(strict_types=1);

namespace App\Application\Media;

use App\Application\Catalog\ProjectService;
use App\Application\Media\Message\ProcessProjectImage;
use App\Domain\Catalog\Entity\Project;
use App\Domain\Catalog\Entity\ProjectImage;
use App\Domain\Catalog\Repository\ProjectRepositoryInterface;
use Artman\TranslatableText\TranslatableText;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Messenger\MessageBusInterface;

/**
 * Accepts a file (independently of HTTP/EasyAdmin), validates it, stores the original
 * and queues generation of the derived images.
 */
final readonly class ProjectImageUploader
{
    /** Content is checked by file signature, not by extension or client-provided header. */
    public const array ALLOWED_MIME_TYPES = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
    ];

    /** Protection against "decompression bombs". */
    private const int MAX_PIXELS = 80_000_000;

    public function __construct(
        private ProjectRepositoryInterface $projects,
        private MediaStorageInterface $storage,
        private MessageBusInterface $bus,
        #[Autowire('%app.media.max_upload_bytes%')]
        private int $maxUploadBytes,
        private ProjectService $projectService,
    ) {
    }

    /**
     * @throws InvalidImageException
     */
    public function upload(Project $project, string $localFile, string $originalFilename): ProjectImage
    {
        $info = $this->inspect($localFile);

        $key = bin2hex(random_bytes(16));
        $path = \sprintf('%s/%s/%s.%s', MediaStorageInterface::ORIGINALS, substr($key, 0, 2), $key, $info['extension']);

        $this->storage->store($localFile, $path);

        try {
            $image = new ProjectImage(
                $project,
                $this->sanitizeFilename($originalFilename),
                $path,
                $info['mime'],
                $info['size'],
                $info['width'],
                $info['height'],
            );
            $image->setSha256(hash_file('sha256', $localFile) ?: null);
            $project->addImage($image);
            $this->projects->save($project);
        } catch (\Throwable $e) {
            $this->storage->delete($path);

            throw $e;
        }

        $this->bus->dispatch(new ProcessProjectImage($image->getId()->toRfc4122()));
        $this->projectService->changed($project);

        return $image;
    }

    /**
     * @return array{mime: string, extension: string, size: int, width: int, height: int}
     */
    private function inspect(string $localFile): array
    {
        if (!is_file($localFile) || !is_readable($localFile)) {
            throw new InvalidImageException(new TranslatableText('image.unreadable'));
        }

        $size = (int) filesize($localFile);
        if (0 === $size) {
            throw new InvalidImageException(new TranslatableText('image.empty'));
        }
        if ($size > $this->maxUploadBytes) {
            throw new InvalidImageException(new TranslatableText('image.too_large', ['max_mb' => intdiv($this->maxUploadBytes, 1024 * 1024)]));
        }

        $mime = new \finfo(\FILEINFO_MIME_TYPE)->file($localFile);
        if (!\is_string($mime) || !isset(self::ALLOWED_MIME_TYPES[$mime])) {
            throw new InvalidImageException(new TranslatableText('image.unsupported_type'));
        }

        $dimensions = @getimagesize($localFile);
        if (false === $dimensions || $dimensions[0] < 1 || $dimensions[1] < 1) {
            throw new InvalidImageException(new TranslatableText('image.corrupted'));
        }
        if ($dimensions[0] * $dimensions[1] > self::MAX_PIXELS) {
            throw new InvalidImageException(new TranslatableText('image.too_many_pixels'));
        }

        return [
            'mime' => $mime,
            'extension' => self::ALLOWED_MIME_TYPES[$mime],
            'size' => $size,
            'width' => $dimensions[0],
            'height' => $dimensions[1],
        ];
    }

    private function sanitizeFilename(string $filename): string
    {
        $filename = basename(str_replace('\\', '/', $filename));
        $filename = preg_replace('/[\x00-\x1F\x7F]/u', '', $filename) ?? '';

        return '' === $filename ? 'image' : $filename;
    }
}
