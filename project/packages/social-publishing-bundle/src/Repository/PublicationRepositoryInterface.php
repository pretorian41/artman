<?php

declare(strict_types=1);

namespace Artman\SocialPublishing\Repository;

use Artman\SocialPublishing\Entity\Publication;
use Artman\SocialPublishing\Subject\PublishableSubjectInterface;
use Symfony\Component\Uid\Uuid;

interface PublicationRepositoryInterface
{
    /** Variant prefix for publications created before channels existed: synchronization leaves them alone. */
    public const string LEGACY_VARIANT_PREFIX = 'legacy:';

    public function findById(Uuid $id): ?Publication;

    /**
     * @return list<Publication> newest first
     */
    public function findBySubject(PublishableSubjectInterface $subject): array;

    /**
     * The entity's non-cancelled publications on the platform that are managed by a channel.
     *
     * @return array<string, Publication> key — variant
     */
    public function findCurrent(PublishableSubjectInterface $subject, string $platform): array;

    /**
     * Atomically claims a PENDING publication with a single UPDATE … WHERE status = 'PENDING'.
     * Returns null if the publication was already claimed by another worker, cancelled or deleted —
     * this protects against duplicates when a message is redelivered.
     */
    public function claimForProcessing(Uuid $id): ?Publication;

    /**
     * Moves SCHEDULED publications whose time has come to PENDING and calls $enqueue for each one
     * in the same transaction as the status update. Rows are selected with SKIP LOCKED: parallel
     * runs split them between themselves instead of waiting for each other.
     *
     * @param callable(Publication): void $enqueue
     *
     * @return int number of enqueued publications
     */
    public function enqueueDue(\DateTimeImmutable $now, callable $enqueue, int $limit = 50): int;

    /**
     * PROCESSING longer than the threshold — the worker most likely crashed mid-publication.
     *
     * @return list<Publication>
     */
    public function findStuckProcessing(\DateTimeImmutable $startedBefore): array;

    /** SCHEDULED ones that should have been enqueued before $before (a sign that the scheduler is not running). */
    public function countOverdueScheduled(\DateTimeImmutable $before): int;

    /**
     * @return array<string, int> count per status (key — PublicationStatus::value)
     */
    public function countByStatus(): array;

    public function save(Publication $publication): void;
}
