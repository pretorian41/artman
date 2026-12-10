<?php

declare(strict_types=1);

namespace App\Domain\Catalog\Entity;

use App\Domain\Catalog\Enum\ProjectStatus;
use App\Domain\Catalog\Enum\ProjectVisibility;
use App\Domain\Catalog\Exception\CatalogException;
use Artman\BulkImport\Date\WorkDatePrecision;
use Artman\BulkImport\Date\WorkDateSource;
use Artman\BulkImport\Target\ImportedDraftInterface;
use Artman\SocialPublishing\Subject\PublishableSubjectInterface;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;

use function Symfony\Component\Clock\now;

use Symfony\Component\Uid\Uuid;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * A creative work (project) — the main unit of content.
 *
 * Descriptive fields (title, description, SEO, category, visibility) are changed via setters.
 * Status changes only through the domain methods publish()/archive()/moveToDraft(),
 * and image order only through addImage()/removeImage()/reorderImages().
 *
 * Published to social networks (PublishableSubjectInterface): their content is prepared by
 * App\Application\Social\ProjectSocialSubjects.
 */
#[ORM\Entity]
#[ORM\Table(name: 'project')]
#[ORM\UniqueConstraint(name: 'uniq_project_slug', columns: ['slug'])]
#[ORM\Index(name: 'idx_project_public_listing', columns: ['status', 'visibility', 'published_at'])]
#[ORM\Index(name: 'idx_project_draft_work_date', columns: ['status', 'work_date'])]
#[ORM\HasLifecycleCallbacks]
class Project implements PublishableSubjectInterface, ImportedDraftInterface
{
    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME)]
    private Uuid $id;

    #[ORM\Column(length: 200)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 200)]
    private string $title;

    #[ORM\Column(length: 220)]
    #[Assert\Length(max: 220)]
    #[Assert\Regex(pattern: '/^[a-z0-9]+(?:-[a-z0-9]+)*$/', message: 'slug.invalid')]
    private string $slug = '';

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $description = null;

    #[ORM\ManyToOne(targetEntity: Category::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?Category $category = null;

    /** @var Collection<int, Tag> */
    #[ORM\ManyToMany(targetEntity: Tag::class, cascade: ['persist'])]
    #[ORM\JoinTable(name: 'project_tag')]
    #[ORM\OrderBy(['name' => \SortDirection::Ascending])]
    private Collection $tags;

    /** @var Collection<int, ProjectImage> */
    #[ORM\OneToMany(targetEntity: ProjectImage::class, mappedBy: 'project', cascade: ['persist', 'remove'], orphanRemoval: true)]
    #[ORM\OrderBy(['position' => \SortDirection::Ascending])]
    private Collection $images;

    #[ORM\Column(length: 20, enumType: ProjectStatus::class)]
    private ProjectStatus $status = ProjectStatus::Draft;

    #[ORM\Column(length: 20, enumType: ProjectVisibility::class)]
    private ProjectVisibility $visibility = ProjectVisibility::Public;

    #[ORM\Column]
    private bool $isFeatured = false;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE)]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE)]
    private \DateTimeImmutable $updatedAt;

    /** Date of the first publication; does not change on republishing. */
    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $publishedAt = null;

    #[ORM\Column(length: 200, nullable: true)]
    #[Assert\Length(max: 200)]
    private ?string $seoTitle = null;

    #[ORM\Column(length: 320, nullable: true)]
    #[Assert\Length(max: 320)]
    private ?string $seoDescription = null;

    #[ORM\Column(length: 200, nullable: true)]
    #[Assert\Length(max: 200)]
    private ?string $titleEn = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $descriptionEn = null;

    #[ORM\Column(length: 200, nullable: true)]
    #[Assert\Length(max: 200)]
    private ?string $seoTitleEn = null;

    #[ORM\Column(length: 320, nullable: true)]
    #[Assert\Length(max: 320)]
    private ?string $seoDescriptionEn = null;

    /** When the work was created (not published): groups drafts by year in the admin. */
    #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $workDate = null;

    #[ORM\Column(length: 10, nullable: true, enumType: WorkDatePrecision::class)]
    private ?WorkDatePrecision $workDatePrecision = null;

    #[ORM\Column(length: 10, nullable: true, enumType: WorkDateSource::class)]
    private ?WorkDateSource $workDateSource = null;

    /** Technique and materials ("Acrylic on canvas"): the work page and artMedium in JSON-LD. */
    #[ORM\Column(length: 200, nullable: true)]
    #[Assert\Length(max: 200)]
    private ?string $medium = null;

    #[ORM\Column(length: 200, nullable: true)]
    #[Assert\Length(max: 200)]
    private ?string $mediumEn = null;

    /** Physical size in centimetres (empty for digital works); DECIMAL is kept as a numeric string. */
    #[ORM\Column(type: Types::DECIMAL, precision: 6, scale: 1, nullable: true)]
    #[Assert\Range(min: 0.1, max: 10000)]
    private ?string $heightCm = null;

    #[ORM\Column(type: Types::DECIMAL, precision: 6, scale: 1, nullable: true)]
    #[Assert\Range(min: 0.1, max: 10000)]
    private ?string $widthCm = null;

    #[ORM\Column(type: Types::DECIMAL, precision: 6, scale: 1, nullable: true)]
    #[Assert\Range(min: 0.1, max: 10000)]
    private ?string $depthCm = null;

    public function __construct(string $title = '')
    {
        $this->id = Uuid::v7();
        $this->title = trim($title);
        $this->tags = new ArrayCollection();
        $this->images = new ArrayCollection();
        $this->createdAt = $this->updatedAt = now();
    }

    // ---- Publication state ----------------------------------------------

    public function publish(): void
    {
        if (ProjectStatus::Published === $this->status) {
            return;
        }
        if ($this->images->isEmpty()) {
            throw CatalogException::projectWithoutImagesCannotBePublished();
        }

        $this->status = ProjectStatus::Published;
        $this->publishedAt ??= now();
        $this->touch();
    }

    public function archive(): void
    {
        if (ProjectStatus::Archived === $this->status) {
            return;
        }
        if (ProjectStatus::Draft === $this->status) {
            throw CatalogException::invalidStatusTransition($this->status->value, ProjectStatus::Archived->value);
        }

        $this->status = ProjectStatus::Archived;
        $this->touch();
    }

    public function moveToDraft(): void
    {
        $this->status = ProjectStatus::Draft;
        $this->touch();
    }

    /** Shown in the public portfolio. */
    public function isListedPublicly(): bool
    {
        return ProjectStatus::Published === $this->status && ProjectVisibility::Public === $this->visibility;
    }

    /** Can be published to social networks. */
    public function isSocialPublishable(): bool
    {
        return ProjectStatus::Published === $this->status
            && \in_array($this->visibility, [ProjectVisibility::Public, ProjectVisibility::SocialOnly], true);
    }

    // ---- Gallery --------------------------------------------------------

    public function addImage(ProjectImage $image): void
    {
        if ($image->getProject() !== $this) {
            throw new \InvalidArgumentException('Image belongs to another project.');
        }
        if ($this->images->contains($image)) {
            return;
        }

        $image->moveTo($this->images->count());
        $this->images->add($image);
        $this->touch();
    }

    public function removeImage(ProjectImage $image): void
    {
        if (!$this->images->removeElement($image)) {
            return;
        }

        $this->renumberImages($this->getImages());
        $this->touch();
    }

    /**
     * @param list<string> $imageIds new order (string UUIDs), must contain all of the project's images
     */
    public function reorderImages(array $imageIds): void
    {
        $byId = [];
        foreach ($this->images as $image) {
            $byId[$image->getId()->toRfc4122()] = $image;
        }

        $normalizedIds = [];
        foreach ($imageIds as $imageId) {
            $normalizedIds[] = Uuid::isValid($imageId) ? Uuid::fromString($imageId)->toRfc4122() : $imageId;
        }

        if (\count($normalizedIds) !== \count($byId) || [] !== array_diff(array_keys($byId), $normalizedIds) || \count(array_unique($normalizedIds)) !== \count($normalizedIds)) {
            throw CatalogException::imageOrderMismatch();
        }

        $this->renumberImages(array_map(static fn (string $id): ProjectImage => $byId[$id], $normalizedIds));
        $this->touch();
    }

    /**
     * @return list<ProjectImage> images in gallery order
     */
    public function getImages(): array
    {
        $images = $this->images->toArray();
        usort($images, static fn (ProjectImage $a, ProjectImage $b): int => $a->getPosition() <=> $b->getPosition());

        return $images;
    }

    public function getCoverImage(): ?ProjectImage
    {
        return $this->getImages()[0] ?? null;
    }

    /**
     * @param list<ProjectImage> $ordered
     */
    private function renumberImages(array $ordered): void
    {
        foreach ($ordered as $position => $image) {
            $image->moveTo($position);
        }
    }

    // ---- Tags -----------------------------------------------------------

    /**
     * @return list<Tag>
     */
    public function getTags(): array
    {
        return array_values($this->tags->toArray());
    }

    public function addTag(Tag $tag): void
    {
        if (!$this->tags->contains($tag)) {
            $this->tags->add($tag);
            $this->touch();
        }
    }

    public function removeTag(Tag $tag): void
    {
        if ($this->tags->removeElement($tag)) {
            $this->touch();
        }
    }

    // ---- Descriptive fields ---------------------------------------------

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getTitle(): string
    {
        return $this->title;
    }

    public function setTitle(?string $title): void
    {
        $this->title = trim((string) $title);
    }

    public function getSlug(): string
    {
        return $this->slug;
    }

    public function setSlug(?string $slug): void
    {
        $this->slug = trim((string) $slug);
    }

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function setDescription(?string $description): void
    {
        $this->description = $description;
    }

    public function getCategory(): ?Category
    {
        return $this->category;
    }

    public function setCategory(?Category $category): void
    {
        $this->category = $category;
    }

    public function getStatus(): ProjectStatus
    {
        return $this->status;
    }

    public function getVisibility(): ProjectVisibility
    {
        return $this->visibility;
    }

    /**
     * Changing visibility does not remove already published content from social networks (spec 4.4).
     */
    public function setVisibility(?ProjectVisibility $visibility): void
    {
        $this->visibility = $visibility ?? ProjectVisibility::Public;
    }

    public function isFeatured(): bool
    {
        return $this->isFeatured;
    }

    public function setIsFeatured(bool $isFeatured): void
    {
        $this->isFeatured = $isFeatured;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): \DateTimeImmutable
    {
        return $this->updatedAt;
    }

    public function getPublishedAt(): ?\DateTimeImmutable
    {
        return $this->publishedAt;
    }

    /**
     * A recognized or requested date; $date is normalized to the first day of its month/year for coarser precision.
     */
    public function assignWorkDate(?\DateTimeImmutable $date, WorkDatePrecision $precision, WorkDateSource $source): void
    {
        if (null === $date) {
            $this->workDate = $this->workDatePrecision = $this->workDateSource = null;

            return;
        }

        $this->workDate = match ($precision) {
            WorkDatePrecision::Day => $date->setTime(0, 0),
            WorkDatePrecision::Month => $date->modify('first day of this month')->setTime(0, 0),
            WorkDatePrecision::Year => $date->setDate((int) $date->format('Y'), 1, 1)->setTime(0, 0),
        };
        $this->workDatePrecision = $precision;
        $this->workDateSource = $source;
    }

    public function getWorkDate(): ?\DateTimeImmutable
    {
        return $this->workDate;
    }

    /** Admin form: a date set by hand is exact and replaces a recognized one. */
    public function setWorkDate(?\DateTimeImmutable $workDate): void
    {
        if ($workDate?->format('Y-m-d') === $this->workDate?->format('Y-m-d')) {
            return;
        }
        $this->assignWorkDate($workDate, WorkDatePrecision::Day, WorkDateSource::Manual);
    }

    public function getWorkDatePrecision(): ?WorkDatePrecision
    {
        return $this->workDatePrecision;
    }

    public function getWorkDateSource(): ?WorkDateSource
    {
        return $this->workDateSource;
    }

    public function getMedium(): ?string
    {
        return $this->medium;
    }

    public function setMedium(?string $medium): void
    {
        $this->medium = self::nullIfBlank($medium);
    }

    public function getMediumEn(): ?string
    {
        return $this->mediumEn;
    }

    public function setMediumEn(?string $mediumEn): void
    {
        $this->mediumEn = self::nullIfBlank($mediumEn);
    }

    public function getHeightCm(): ?string
    {
        return $this->heightCm;
    }

    public function setHeightCm(int|float|string|null $heightCm): void
    {
        $this->heightCm = self::centimetres($heightCm);
    }

    public function getWidthCm(): ?string
    {
        return $this->widthCm;
    }

    public function setWidthCm(int|float|string|null $widthCm): void
    {
        $this->widthCm = self::centimetres($widthCm);
    }

    public function getDepthCm(): ?string
    {
        return $this->depthCm;
    }

    public function setDepthCm(int|float|string|null $depthCm): void
    {
        $this->depthCm = self::centimetres($depthCm);
    }

    private static function nullIfBlank(?string $value): ?string
    {
        $value = null === $value ? null : trim($value);

        return '' === $value ? null : $value;
    }

    /** A size as the DECIMAL(6,1) column stores it ("60.0"); empty input clears it. */
    private static function centimetres(int|float|string|null $value): ?string
    {
        if (null === $value || '' === trim((string) $value)) {
            return null;
        }

        return number_format((float) str_replace(',', '.', (string) $value), 1, '.', '');
    }

    public function getWorkYear(): ?int
    {
        return null === $this->workDate ? null : (int) $this->workDate->format('Y');
    }

    public function getSeoTitle(): ?string
    {
        return $this->seoTitle;
    }

    public function setSeoTitle(?string $seoTitle): void
    {
        $this->seoTitle = $seoTitle;
    }

    public function getSeoDescription(): ?string
    {
        return $this->seoDescription;
    }

    public function setSeoDescription(?string $seoDescription): void
    {
        $this->seoDescription = $seoDescription;
    }

    public function getTitleEn(): ?string
    {
        return $this->titleEn;
    }

    public function setTitleEn(?string $titleEn): void
    {
        $titleEn = null === $titleEn ? null : trim($titleEn);
        $this->titleEn = '' === $titleEn ? null : $titleEn;
    }

    public function getDescriptionEn(): ?string
    {
        return $this->descriptionEn;
    }

    public function setDescriptionEn(?string $descriptionEn): void
    {
        $descriptionEn = null === $descriptionEn ? null : trim($descriptionEn);
        $this->descriptionEn = '' === $descriptionEn ? null : $descriptionEn;
    }

    public function getSeoTitleEn(): ?string
    {
        return $this->seoTitleEn;
    }

    public function setSeoTitleEn(?string $seoTitleEn): void
    {
        $seoTitleEn = null === $seoTitleEn ? null : trim($seoTitleEn);
        $this->seoTitleEn = '' === $seoTitleEn ? null : $seoTitleEn;
    }

    public function getSeoDescriptionEn(): ?string
    {
        return $this->seoDescriptionEn;
    }

    public function setSeoDescriptionEn(?string $seoDescriptionEn): void
    {
        $seoDescriptionEn = null === $seoDescriptionEn ? null : trim($seoDescriptionEn);
        $this->seoDescriptionEn = '' === $seoDescriptionEn ? null : $seoDescriptionEn;
    }

    #[ORM\PreUpdate]
    public function touch(): void
    {
        $this->updatedAt = now();
    }

    public function __toString(): string
    {
        return $this->title;
    }
}
