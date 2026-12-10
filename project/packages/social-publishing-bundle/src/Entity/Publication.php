<?php

declare(strict_types=1);

namespace Artman\SocialPublishing\Entity;

use Artman\SocialPublishing\Enum\PublicationStatus;
use Artman\SocialPublishing\Exception\SocialException;
use Artman\SocialPublishing\Integration\PublicationDraft;
use Artman\SocialPublishing\Subject\PublishableSubjectInterface;
use Artman\SocialPublishing\Text;
use Artman\TranslatableText\TranslatableText;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;

use function Symfony\Component\Clock\now;

use Symfony\Component\Uid\Uuid;

/**
 * A single publication of an entity on a platform: its own content snapshot, status and result.
 *
 * (entity, platform, variant) is unique among non-cancelled publications — guaranteed by the database,
 * so a double save event or a double click will not create a second post.
 *
 * The content (payload + photos) is the desired version. contentHash is its fingerprint, publishedContentHash is
 * the fingerprint of the version currently on the platform. Different fingerprints in PUBLISHED = the post is outdated.
 *
 * The status is changed only by domain methods (see PublicationStatus).
 */
#[ORM\Entity]
#[ORM\Table(name: 'publication')]
#[ORM\Index(name: 'idx_publication_due', columns: ['status', 'scheduled_at'])]
#[ORM\Index(name: 'idx_publication_subject', columns: ['subject_id', 'platform'])]
#[ORM\UniqueConstraint(name: 'uniq_publication_variant', columns: ['subject_id', 'platform', 'variant'], options: ['where' => "((status)::text <> 'CANCELLED'::text)"])]
class Publication
{
    /** Automatic retries after the first failed attempt (then FAILED and a manual retry). */
    public const int MAX_AUTO_RETRIES = 3;

    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME)]
    private Uuid $id;

    #[ORM\ManyToOne(targetEntity: PublishableSubjectInterface::class)]
    #[ORM\JoinColumn(name: 'subject_id', nullable: false, onDelete: 'CASCADE')]
    private PublishableSubjectInterface $subject;

    /** SocialIntegrationInterface::key(). */
    #[ORM\Column(length: 30)]
    private string $platform;

    #[ORM\Column(length: 64)]
    private string $variant;

    #[ORM\Column(length: 20, enumType: PublicationStatus::class)]
    private PublicationStatus $status;

    // ---- Content ------------------------------------------------------------

    /** @var array<string, mixed> data for the platform API (PublicationDraft::$payload) */
    #[ORM\Column(type: Types::JSON)]
    private array $payload;

    /** @var non-empty-list<string> photo IDs in publication order (the first is the cover) */
    #[ORM\Column(type: Types::JSON)]
    private array $imageIds;

    #[ORM\Column(length: 40)]
    private string $contentHash;

    #[ORM\Column(length: 40, nullable: true)]
    private ?string $publishedContentHash = null;

    // ---- Execution ----------------------------------------------------------

    #[ORM\Column(length: 100, nullable: true)]
    private ?string $externalId = null;

    #[ORM\Column(length: 500, nullable: true)]
    private ?string $externalUrl = null;

    /** @var array<string, string> intermediate IDs of a multi-step publication (PublishContext) */
    #[ORM\Column(type: Types::JSON)]
    private array $checkpoints = [];

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE)]
    private \DateTimeImmutable $scheduledAt;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $publishedAt = null;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $processingStartedAt = null;

    /**
     * Last error: TranslatableText::toArray(), translated at display time.
     *
     * @var array<mixed>|null
     */
    #[ORM\Column(type: Types::JSON, nullable: true)]
    private ?array $error = null;

    #[ORM\Column]
    private int $retryCount = 0;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE)]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE)]
    private \DateTimeImmutable $updatedAt;

    /**
     * @param ?\DateTimeImmutable $scheduledAt null or in the past — publish as soon as possible
     */
    public function __construct(PublishableSubjectInterface $subject, string $platform, PublicationDraft $draft, ?\DateTimeImmutable $scheduledAt = null)
    {
        $now = now();
        $this->id = Uuid::v7();
        $this->subject = $subject;
        $this->platform = $platform;
        $this->variant = $draft->variant;
        $this->applyDraft($draft);
        $this->scheduledAt = null !== $scheduledAt && $scheduledAt > $now ? $scheduledAt : $now;
        $this->status = $this->scheduledAt > $now ? PublicationStatus::Scheduled : PublicationStatus::Pending;
        $this->createdAt = $this->updatedAt = $now;
    }

    /**
     * Stable content fingerprint: the same for the same photos and payload regardless of key order.
     *
     * @param list<string>         $imageIds
     * @param array<string, mixed> $payload
     */
    public static function hashContent(array $imageIds, array $payload): string
    {
        $normalize = static function (mixed $value) use (&$normalize): mixed {
            if (!\is_array($value)) {
                return $value;
            }
            if (!array_is_list($value)) {
                ksort($value);
            }

            return array_map($normalize, $value);
        };

        return sha1(json_encode([$imageIds, $normalize($payload)], \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES));
    }

    // ---- New content version ------------------------------------------------

    /**
     * Applies a new content version from the channel settings.
     *
     * @param bool $platformCanUpdate the integration can edit a published post
     *
     * @throws SocialException the publication is being executed right now
     */
    public function revise(PublicationDraft $draft, bool $platformCanUpdate, ?\DateTimeImmutable $scheduledAt = null): Revision
    {
        if ($draft->variant !== $this->variant) {
            throw new \InvalidArgumentException('Draft variant does not match the publication.');
        }

        if (self::hashContent($draft->imageIds, $draft->payload) === $this->contentHash) {
            return $this->reschedule($scheduledAt) ? Revision::Updated : Revision::Unchanged;
        }

        switch ($this->status) {
            case PublicationStatus::Scheduled:
            case PublicationStatus::Pending:
                // PENDING is already in the queue: the worker reads the new content at execution time.
                $this->applyDraft($draft);
                $this->reschedule($scheduledAt);
                $this->touch();

                return Revision::Updated;
            case PublicationStatus::Processing:
                throw new SocialException(Text::social('publication.busy'));
            case PublicationStatus::Failed:
                $this->applyDraft($draft);
                $this->requeue($scheduledAt);

                return Revision::Requeued;
            case PublicationStatus::Published:
                $this->applyDraft($draft);
                if (!$platformCanUpdate) {
                    $this->touch();

                    return Revision::Outdated;
                }
                $this->requeue($scheduledAt);

                return Revision::Requeued;
            case PublicationStatus::Cancelled:
                throw SocialException::invalidTransition($this->status->value, 'revise');
        }
    }

    // ---- Status transitions -------------------------------------------------

    /** The time has come: SCHEDULED → PENDING (then a message in the queue). */
    public function markDue(): void
    {
        $this->assertStatus('mark_due', PublicationStatus::Scheduled);
        $this->status = PublicationStatus::Pending;
        $this->touch();
    }

    /**
     * A worker claimed the publication. In the database this transition is done by an atomic UPDATE
     * (PublicationRepositoryInterface::claimForProcessing) — the rule is the same.
     */
    public function startProcessing(): void
    {
        $this->assertStatus('start_processing', PublicationStatus::Pending);
        $this->status = PublicationStatus::Processing;
        $this->processingStartedAt = now();
        $this->touch();
    }

    /** Only after confirmation by the platform (external ID received). */
    public function markPublished(string $externalId, ?string $externalUrl): void
    {
        $this->assertStatus('mark_published', PublicationStatus::Processing);
        $this->status = PublicationStatus::Published;
        $this->externalId = $externalId;
        $this->externalUrl = $externalUrl ?? $this->externalUrl;
        $this->publishedContentHash = $this->contentHash;
        $this->publishedAt = now();
        $this->error = null;
        $this->checkpoints = [];
        $this->processingStartedAt = null;
        $this->touch();
    }

    /**
     * Failed attempt: a temporary error puts the publication back in the queue until the limit is exhausted.
     *
     * @return bool true — will be retried, false — the publication is FAILED
     */
    public function failAttempt(TranslatableText $error, bool $retryable): bool
    {
        $this->assertStatus('fail_attempt', PublicationStatus::Processing);
        $this->error = $error->toArray();
        $this->processingStartedAt = null;

        if ($retryable && $this->retryCount < self::MAX_AUTO_RETRIES) {
            ++$this->retryCount;
            $this->status = PublicationStatus::Pending;
            $this->touch();

            return true;
        }

        $this->status = PublicationStatus::Failed;
        $this->touch();

        return false;
    }

    /** The publication cannot be executed (the entity became private, the worker stopped mid-attempt, etc.). */
    public function fail(TranslatableText $error): void
    {
        $this->assertStatus('fail', PublicationStatus::Pending, PublicationStatus::Processing);
        $this->status = PublicationStatus::Failed;
        $this->error = $error->toArray();
        $this->processingStartedAt = null;
        $this->touch();
    }

    /** Manual retry of a FAILED publication: a fresh limit of automatic retries. */
    public function retry(): void
    {
        $this->assertStatus('retry', PublicationStatus::Failed);
        $this->status = PublicationStatus::Pending;
        $this->retryCount = 0;
        $this->touch();
    }

    /**
     * Cancels a not yet executed action. A cancelled update returns the publication to PUBLISHED:
     * the post stays on the platform (in the old version).
     */
    public function cancel(): void
    {
        if (!$this->status->isCancellable()) {
            throw SocialException::invalidTransition($this->status->value, 'cancel');
        }
        $this->status = null === $this->externalId ? PublicationStatus::Cancelled : PublicationStatus::Published;
        $this->touch();
    }

    public function setCheckpoint(string $key, ?string $value): void
    {
        if (null === $value) {
            unset($this->checkpoints[$key]);
        } else {
            $this->checkpoints[$key] = $value;
        }
        $this->touch();
    }

    private function applyDraft(PublicationDraft $draft): void
    {
        $this->payload = $draft->payload;
        $this->imageIds = $draft->imageIds;
        $this->contentHash = self::hashContent($draft->imageIds, $draft->payload);
    }

    private function requeue(?\DateTimeImmutable $scheduledAt): void
    {
        $now = now();
        $this->scheduledAt = null !== $scheduledAt && $scheduledAt > $now ? $scheduledAt : $now;
        $this->status = $this->scheduledAt > $now ? PublicationStatus::Scheduled : PublicationStatus::Pending;
        $this->retryCount = 0;
        $this->error = null;
        $this->touch();
    }

    /** New date for a publication that has not been enqueued yet. */
    private function reschedule(?\DateTimeImmutable $scheduledAt): bool
    {
        if (PublicationStatus::Scheduled !== $this->status || null === $scheduledAt || $scheduledAt == $this->scheduledAt) {
            return false;
        }
        $now = now();
        $this->scheduledAt = $scheduledAt > $now ? $scheduledAt : $now;
        if ($this->scheduledAt <= $now) {
            $this->status = PublicationStatus::Pending;
        }
        $this->touch();

        return true;
    }

    private function assertStatus(string $action, PublicationStatus ...$allowed): void
    {
        if (!\in_array($this->status, $allowed, true)) {
            throw SocialException::invalidTransition($this->status->value, $action);
        }
    }

    private function touch(): void
    {
        $this->updatedAt = now();
    }

    // ---- Reading ------------------------------------------------------------

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getSubject(): PublishableSubjectInterface
    {
        return $this->subject;
    }

    public function getPlatform(): string
    {
        return $this->platform;
    }

    public function getVariant(): string
    {
        return $this->variant;
    }

    public function getStatus(): PublicationStatus
    {
        return $this->status;
    }

    /**
     * @return array<string, mixed>
     */
    public function getPayload(): array
    {
        return $this->payload;
    }

    /**
     * @return non-empty-list<string>
     */
    public function getImageIds(): array
    {
        return $this->imageIds;
    }

    public function getContentHash(): string
    {
        return $this->contentHash;
    }

    /** The next action will create a new post (false — it will update the existing one). */
    public function isNewPost(): bool
    {
        return null === $this->externalId;
    }

    /** The post is published, but the content has changed since, and the platform cannot edit it. */
    public function isOutdated(): bool
    {
        return PublicationStatus::Published === $this->status && $this->publishedContentHash !== $this->contentHash;
    }

    public function getExternalId(): ?string
    {
        return $this->externalId;
    }

    public function getExternalUrl(): ?string
    {
        return $this->externalUrl;
    }

    /**
     * @return array<string, string>
     */
    public function getCheckpoints(): array
    {
        return $this->checkpoints;
    }

    public function getScheduledAt(): \DateTimeImmutable
    {
        return $this->scheduledAt;
    }

    public function getPublishedAt(): ?\DateTimeImmutable
    {
        return $this->publishedAt;
    }

    public function getProcessingStartedAt(): ?\DateTimeImmutable
    {
        return $this->processingStartedAt;
    }

    public function getError(): ?TranslatableText
    {
        return null === $this->error ? null : TranslatableText::fromArray($this->error);
    }

    public function getRetryCount(): int
    {
        return $this->retryCount;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): \DateTimeImmutable
    {
        return $this->updatedAt;
    }

    public function __toString(): string
    {
        return \sprintf('%s — %s', $this->platform, $this->subject);
    }
}
