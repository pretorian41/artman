<?php

declare(strict_types=1);

namespace App\Application\Media\Message;

use App\Application\Media\ImageProcessorInterface;
use App\Application\Media\MediaStorageInterface;
use App\Application\Media\ResponsiveVariants;
use App\Domain\Catalog\Repository\ProjectImageRepositoryInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Component\Uid\Uuid;

/**
 * Idempotent: deleted, unprocessed or already complete images are skipped.
 */
#[AsMessageHandler]
final readonly class GenerateImageVariantsHandler
{
    public function __construct(
        private ProjectImageRepositoryInterface $images,
        private MediaStorageInterface $storage,
        private ImageProcessorInterface $processor,
    ) {
    }

    public function __invoke(GenerateImageVariants $message): void
    {
        $image = Uuid::isValid($message->imageId) ? $this->images->findById(Uuid::fromString($message->imageId)) : null;
        if (null === $image || !$image->isProcessed() || [] !== $image->getVariants()) {
            return;
        }

        ResponsiveVariants::generate($image, $this->processor, $this->storage);
        $this->images->save($image);
    }
}
