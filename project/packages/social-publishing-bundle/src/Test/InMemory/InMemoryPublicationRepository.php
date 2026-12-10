<?php

declare(strict_types=1);

namespace Artman\SocialPublishing\Test\InMemory;

use Artman\SocialPublishing\Entity\Publication;
use Artman\SocialPublishing\Enum\PublicationStatus;
use Artman\SocialPublishing\Repository\PublicationRepositoryInterface;
use Artman\SocialPublishing\Subject\PublishableSubjectInterface;
use Symfony\Component\Uid\Uuid;

/**
 * For core unit tests; the app tests the Doctrine implementation (atomic claim, SKIP LOCKED) on PostgreSQL.
 */
final class InMemoryPublicationRepository implements PublicationRepositoryInterface
{
    /** @var array<string, Publication> */
    public array $items = [];

    public function findById(Uuid $id): ?Publication
    {
        return $this->items[$id->toRfc4122()] ?? null;
    }

    public function findBySubject(PublishableSubjectInterface $subject): array
    {
        return array_values(array_filter($this->items, static fn (Publication $p): bool => $p->getSubject() === $subject));
    }

    public function findCurrent(PublishableSubjectInterface $subject, string $platform): array
    {
        $current = [];
        foreach ($this->items as $publication) {
            if ($publication->getSubject() === $subject && $publication->getPlatform() === $platform
                && PublicationStatus::Cancelled !== $publication->getStatus()
                && !str_starts_with($publication->getVariant(), self::LEGACY_VARIANT_PREFIX)) {
                $current[$publication->getVariant()] = $publication;
            }
        }

        return $current;
    }

    public function claimForProcessing(Uuid $id): ?Publication
    {
        $publication = $this->findById($id);
        if (null === $publication || PublicationStatus::Pending !== $publication->getStatus()) {
            return null;
        }
        $publication->startProcessing();

        return $publication;
    }

    public function enqueueDue(\DateTimeImmutable $now, callable $enqueue, int $limit = 50): int
    {
        $count = 0;
        foreach ($this->items as $publication) {
            if ($count < $limit && PublicationStatus::Scheduled === $publication->getStatus() && $publication->getScheduledAt() <= $now) {
                $enqueue($publication);
                ++$count;
            }
        }

        return $count;
    }

    public function findStuckProcessing(\DateTimeImmutable $startedBefore): array
    {
        return array_values(array_filter($this->items, static fn (Publication $p): bool => PublicationStatus::Processing === $p->getStatus() && $p->getProcessingStartedAt() < $startedBefore));
    }

    public function countOverdueScheduled(\DateTimeImmutable $before): int
    {
        return \count(array_filter($this->items, static fn (Publication $p): bool => PublicationStatus::Scheduled === $p->getStatus() && $p->getScheduledAt() < $before));
    }

    public function countByStatus(): array
    {
        $counts = array_fill_keys(array_map(static fn (PublicationStatus $s): string => $s->value, PublicationStatus::cases()), 0);
        foreach ($this->items as $publication) {
            ++$counts[$publication->getStatus()->value];
        }

        return $counts;
    }

    public function save(Publication $publication): void
    {
        $this->items[$publication->getId()->toRfc4122()] = $publication;
    }

    /**
     * @return list<Publication>
     */
    public function byPlatform(string $platform): array
    {
        return array_values(array_filter($this->items, static fn (Publication $p): bool => $p->getPlatform() === $platform));
    }
}
