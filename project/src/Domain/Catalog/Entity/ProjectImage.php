<?php

declare(strict_types=1);

namespace App\Domain\Catalog\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;

use function Symfony\Component\Clock\now;

use Symfony\Component\Uid\Uuid;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * A project image. All paths are relative to the local storage root.
 *
 * The original is stored immediately on upload; the optimized version and
 * thumbnail appear after asynchronous processing (markProcessed()).
 */
#[ORM\Entity]
#[ORM\Table(name: 'project_image')]
#[ORM\Index(name: 'idx_project_image_sha256', columns: ['sha256'])]
#[ORM\Index(name: 'idx_project_image_project_position', columns: ['project_id', 'position'])]
class ProjectImage
{
    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME)]
    private Uuid $id;

    #[ORM\ManyToOne(targetEntity: Project::class, inversedBy: 'images')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Project $project;

    #[ORM\Column(length: 255)]
    private string $originalFilename;

    #[ORM\Column(length: 255)]
    private string $storagePath;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $thumbnailPath = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $optimizedPath = null;

    /**
     * WebP versions for responsive images: long side (px) => path. Empty for images processed before they existed
     * (app:media:generate-variants fills them in).
     *
     * @var array<int, string>
     */
    #[ORM\Column(type: Types::JSON, options: ['default' => '{}'])]
    private array $variants = [];

    /** SHA-256 of the original: the bulk import skips photos that are already in the portfolio. */
    #[ORM\Column(length: 64, nullable: true)]
    private ?string $sha256 = null;

    #[ORM\Column(length: 50)]
    private string $mimeType;

    #[ORM\Column]
    private int $fileSize;

    #[ORM\Column]
    private int $width;

    #[ORM\Column]
    private int $height;

    #[ORM\Column]
    private int $position = 0;

    #[ORM\Column(length: 255, nullable: true)]
    #[Assert\Length(max: 255)]
    private ?string $altText = null;

    #[ORM\Column(length: 255, nullable: true)]
    #[Assert\Length(max: 255)]
    private ?string $altTextEn = null;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE)]
    private \DateTimeImmutable $createdAt;

    public function __construct(
        Project $project,
        string $originalFilename,
        string $storagePath,
        string $mimeType,
        int $fileSize,
        int $width,
        int $height,
    ) {
        $this->id = Uuid::v7();
        $this->project = $project;
        $this->originalFilename = mb_substr($originalFilename, 0, 255);
        $this->storagePath = $storagePath;
        $this->mimeType = $mimeType;
        $this->fileSize = $fileSize;
        $this->width = $width;
        $this->height = $height;
        $this->createdAt = now();
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getProject(): Project
    {
        return $this->project;
    }

    public function getOriginalFilename(): string
    {
        return $this->originalFilename;
    }

    public function getStoragePath(): string
    {
        return $this->storagePath;
    }

    public function getThumbnailPath(): ?string
    {
        return $this->thumbnailPath;
    }

    public function getOptimizedPath(): ?string
    {
        return $this->optimizedPath;
    }

    public function getMimeType(): string
    {
        return $this->mimeType;
    }

    public function getFileSize(): int
    {
        return $this->fileSize;
    }

    public function getWidth(): int
    {
        return $this->width;
    }

    public function getHeight(): int
    {
        return $this->height;
    }

    public function getPosition(): int
    {
        return $this->position;
    }

    /** @internal Order changes only through Project (addImage/reorderImages). */
    public function moveTo(int $position): void
    {
        $this->position = $position;
    }

    public function getAltText(): ?string
    {
        return $this->altText;
    }

    public function setAltText(?string $altText): void
    {
        $altText = null === $altText ? null : trim($altText);
        $this->altText = '' === $altText ? null : $altText;
    }

    public function getAltTextEn(): ?string
    {
        return $this->altTextEn;
    }

    public function setAltTextEn(?string $altTextEn): void
    {
        $altTextEn = null === $altTextEn ? null : trim($altTextEn);
        $this->altTextEn = '' === $altTextEn ? null : $altTextEn;
    }

    public function getSha256(): ?string
    {
        return $this->sha256;
    }

    public function setSha256(?string $sha256): void
    {
        $this->sha256 = $sha256;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function isProcessed(): bool
    {
        return null !== $this->optimizedPath && null !== $this->thumbnailPath;
    }

    /**
     * @param int $width  width of the original after applying EXIF orientation
     * @param int $height height of the original after applying EXIF orientation
     */
    public function markProcessed(string $optimizedPath, string $thumbnailPath, int $width, int $height): void
    {
        $this->optimizedPath = $optimizedPath;
        $this->thumbnailPath = $thumbnailPath;
        $this->width = $width;
        $this->height = $height;
    }

    /**
     * @param array<int, string> $variants long side (px) => path
     */
    public function setVariants(array $variants): void
    {
        ksort($variants);
        $this->variants = $variants;
    }

    /**
     * @return array<int, string> long side (px) => path, smallest first
     */
    public function getVariants(): array
    {
        $variants = [];
        foreach ($this->variants as $maxSide => $path) {
            $variants[(int) $maxSide] = $path;
        }

        return $variants;
    }

    /**
     * @return list<string> all files of this image in storage
     */
    public function getStoredPaths(): array
    {
        return array_values(array_filter([$this->storagePath, $this->optimizedPath, $this->thumbnailPath, ...array_values($this->variants)]));
    }
}
