<?php

declare(strict_types=1);

namespace Artman\SocialPublishing\Service;

use Artman\SocialPublishing\Entity\Publication;
use Artman\SocialPublishing\Enum\PublicationStatus;
use Artman\SocialPublishing\Exception\SocialException;
use Artman\SocialPublishing\Repository\PublicationRepositoryInterface;
use Artman\SocialPublishing\Text;
use Psr\Log\LoggerInterface;

use function Symfony\Component\Clock\now;

/**
 * Manual publication actions (cancel, retry) and tasks for the Scheduler.
 */
final readonly class PublicationService
{
    /** How long PROCESSING may last before the worker is considered "crashed". */
    public const string STUCK_AFTER = 'PT15M';

    public function __construct(
        private PublicationRepositoryInterface $publications,
        private PublicationQueue $queue,
        private LoggerInterface $logger,
    ) {
    }

    /**
     * @throws SocialException
     */
    public function cancel(Publication $publication): void
    {
        $publication->cancel();
        $this->publications->save($publication);
        $this->logger->info('Publication cancelled', ['publicationId' => (string) $publication->getId()]);
    }

    /**
     * Manual retry of a FAILED publication.
     *
     * @throws SocialException
     */
    public function retry(Publication $publication): void
    {
        $publication->retry();
        $this->publications->save($publication);
        $this->queue->enqueue($publication);
        $this->logger->info('Publication retried manually', ['publicationId' => (string) $publication->getId()]);
    }

    /** Enqueue a PENDING publication (after creation or a new content version). */
    public function enqueueIfPending(Publication $publication): void
    {
        if (PublicationStatus::Pending === $publication->getStatus()) {
            $this->queue->enqueue($publication);
        }
    }

    /**
     * For the Scheduler: SCHEDULED → PENDING + a message in the queue (atomically).
     */
    public function enqueueDue(): int
    {
        return $this->publications->enqueueDue(now(), function (Publication $publication): void {
            $publication->markDue();
            $this->queue->enqueue($publication);
        });
    }

    /**
     * For the Scheduler: PROCESSING that lasts too long — to FAILED.
     *
     * NOT retried automatically: the platform may have already published the post; a retry would create a duplicate.
     */
    public function recoverStuck(): int
    {
        $stuck = $this->publications->findStuckProcessing(now()->sub(new \DateInterval(self::STUCK_AFTER)));
        foreach ($stuck as $publication) {
            $publication->fail(Text::social('publication.interrupted'));
            $this->publications->save($publication);
            $this->logger->error('Publication stuck in PROCESSING marked as failed', ['publicationId' => (string) $publication->getId()]);
        }

        return \count($stuck);
    }
}
