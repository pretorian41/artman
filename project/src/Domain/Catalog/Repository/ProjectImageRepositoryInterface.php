<?php

declare(strict_types=1);

namespace App\Domain\Catalog\Repository;

use App\Domain\Catalog\Entity\ProjectImage;
use Symfony\Component\Uid\Uuid;

interface ProjectImageRepositoryInterface
{
    public function findById(Uuid $id): ?ProjectImage;

    /** Number of images still waiting for derived image generation. */
    public function countUnprocessed(): int;

    /**
     * @param list<string> $hashes SHA-256 of originals
     *
     * @return array<string, ProjectImage> hash => an image with this original
     */
    public function findBySha256(array $hashes): array;

    /**
     * @return list<string> IDs of processed images that have no WebP variants yet
     */
    public function findIdsWithoutVariants(): array;

    public function save(ProjectImage $image): void;
}
