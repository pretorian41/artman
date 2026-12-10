<?php

declare(strict_types=1);

namespace Artman\BulkImport\Entity;

use Artman\BulkImport\Enum\WorkImportStatus;
use Artman\BulkImport\Target\ImportedDraftInterface;
use Artman\TranslatableText\TranslatableText;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;

use function Symfony\Component\Clock\now;

use Symfony\Component\Uid\Uuid;

/**
 * One bulk-import request: photos of one work (paths inside the import directory) with a shared description
 * and tags. The import worker turns it into a draft (ImportTargetInterface); the record stays as the import log.
 *
 * externalId (the client's own ID) makes resubmitting the same request harmless.
 */
#[ORM\Entity]
#[ORM\Table(name: 'work_import')]
#[ORM\Index(name: 'idx_work_import_status', columns: ['status', 'created_at'])]
#[ORM\UniqueConstraint(name: 'uniq_work_import_external_id', columns: ['external_id'])]
class WorkImport
{
    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME)]
    private Uuid $id;

    #[ORM\Column(length: 190, nullable: true)]
    private ?string $externalId;

    /** @var non-empty-list<string> paths relative to the import directory; the first photo is the cover */
    #[ORM\Column(type: Types::JSON)]
    private array $paths;

    #[ORM\Column(length: 200, nullable: true)]
    private ?string $title;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $description;

    /** @var list<string> */
    #[ORM\Column(type: Types::JSON)]
    private array $tags;

    /** Date from the request as given: "2019", "2019-06" or "2019-06-12". */
    #[ORM\Column(length: 10, nullable: true)]
    private ?string $requestedDate;

    #[ORM\Column(length: 20, enumType: WorkImportStatus::class)]
    private WorkImportStatus $status = WorkImportStatus::Queued;

    #[ORM\ManyToOne(targetEntity: ImportedDraftInterface::class)]
    #[ORM\JoinColumn(name: 'draft_id', nullable: true, onDelete: 'SET NULL')]
    private ?ImportedDraftInterface $draft = null;

    /** @var list<string> photos skipped because they are already in the portfolio */
    #[ORM\Column(type: Types::JSON)]
    private array $skippedPaths = [];

    /** @var array<mixed>|null TranslatableText::toArray() */
    #[ORM\Column(type: Types::JSON, nullable: true)]
    private ?array $error = null;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE)]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $finishedAt = null;

    /**
     * @param non-empty-list<string> $paths
     * @param list<string>           $tags
     */
    public function __construct(array $paths, ?string $title = null, ?string $description = null, array $tags = [], ?string $requestedDate = null, ?string $externalId = null)
    {
        $this->id = Uuid::v7();
        $this->paths = $paths;
        $this->title = $title;
        $this->description = $description;
        $this->tags = $tags;
        $this->requestedDate = $requestedDate;
        $this->externalId = $externalId;
        $this->createdAt = now();
    }

    /**
     * @param list<string> $skippedPaths
     */
    public function complete(ImportedDraftInterface $draft, array $skippedPaths): void
    {
        $this->finish(WorkImportStatus::Done);
        $this->draft = $draft;
        $this->skippedPaths = $skippedPaths;
    }

    /** Every photo is already in the portfolio: nothing is created. */
    public function markDuplicate(?ImportedDraftInterface $existing): void
    {
        $this->finish(WorkImportStatus::Duplicate);
        $this->draft = $existing;
        $this->skippedPaths = $this->paths;
    }

    public function fail(TranslatableText $error): void
    {
        $this->finish(WorkImportStatus::Failed);
        $this->error = $error->toArray();
    }

    /** Resubmitting a failed request (same externalId) tries again with the request as it was. */
    public function requeue(): void
    {
        if (WorkImportStatus::Failed !== $this->status) {
            throw new \LogicException(\sprintf('Only a FAILED import can be requeued, %s is %s.', $this->id, $this->status->value));
        }
        $this->status = WorkImportStatus::Queued;
        $this->error = null;
        $this->finishedAt = null;
    }

    private function finish(WorkImportStatus $status): void
    {
        if (WorkImportStatus::Processing !== $this->status) {
            throw new \LogicException(\sprintf('Import %s is %s, not PROCESSING.', $this->id, $this->status->value));
        }
        $this->status = $status;
        $this->finishedAt = now();
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getExternalId(): ?string
    {
        return $this->externalId;
    }

    /**
     * @return non-empty-list<string>
     */
    public function getPaths(): array
    {
        return $this->paths;
    }

    public function getTitle(): ?string
    {
        return $this->title;
    }

    public function getDescription(): ?string
    {
        return $this->description;
    }

    /**
     * @return list<string>
     */
    public function getTags(): array
    {
        return $this->tags;
    }

    public function getRequestedDate(): ?string
    {
        return $this->requestedDate;
    }

    public function getStatus(): WorkImportStatus
    {
        return $this->status;
    }

    public function getDraft(): ?ImportedDraftInterface
    {
        return $this->draft;
    }

    /**
     * @return list<string>
     */
    public function getSkippedPaths(): array
    {
        return $this->skippedPaths;
    }

    public function getError(): ?TranslatableText
    {
        return null === $this->error ? null : TranslatableText::fromArray($this->error);
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getFinishedAt(): ?\DateTimeImmutable
    {
        return $this->finishedAt;
    }

    public function __toString(): string
    {
        return $this->title ?? basename($this->paths[0]);
    }
}
