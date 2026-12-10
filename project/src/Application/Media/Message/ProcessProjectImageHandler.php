<?php

declare(strict_types=1);

namespace App\Application\Media\Message;

use App\Application\Media\ImageProcessorInterface;
use App\Application\Media\MediaStorageInterface;
use App\Application\Media\ResponsiveVariants;
use App\Domain\Catalog\Repository\ProjectImageRepositoryInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Component\Uid\Uuid;

/**
 * Idempotent: redelivery for an already processed or deleted image does nothing.
 */
#[AsMessageHandler]
final readonly class ProcessProjectImageHandler
{
    public function __construct(
        private ProjectImageRepositoryInterface $images,
        private MediaStorageInterface $storage,
        private ImageProcessorInterface $processor,
        private LoggerInterface $logger,
    ) {
    }

    public function __invoke(ProcessProjectImage $message): void
    {
        $image = Uuid::isValid($message->imageId) ? $this->images->findById(Uuid::fromString($message->imageId)) : null;

        if (null === $image) {
            $this->logger->info('Skip processing: image no longer exists', ['imageId' => $message->imageId]);

            return;
        }
        if ($image->isProcessed()) {
            return;
        }

        // Derived files share the same random name as the original.
        $key = pathinfo($image->getStoragePath(), \PATHINFO_FILENAME);
        $shard = substr($key, 0, 2);
        $optimizedPath = \sprintf('%s/%s/%s.jpg', MediaStorageInterface::OPTIMIZED, $shard, $key);
        $thumbnailPath = \sprintf('%s/%s/%s.webp', MediaStorageInterface::THUMBNAILS, $shard, $key);

        $size = $this->processor->process(
            $this->storage->absolutePath($image->getStoragePath()),
            $this->storage->absolutePath($optimizedPath),
            $this->storage->absolutePath($thumbnailPath),
        );

        $image->markProcessed($optimizedPath, $thumbnailPath, $size['width'], $size['height']);
        ResponsiveVariants::generate($image, $this->processor, $this->storage);
        $this->images->save($image);

        $this->logger->info('Project image processed', ['imageId' => $message->imageId]);
    }
}
