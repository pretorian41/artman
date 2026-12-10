<?php

declare(strict_types=1);

namespace Artman\SocialPublishing\Service;

use Artman\SocialPublishing\Entity\Publication;
use Artman\SocialPublishing\Message\PublishPublication;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\DelayStamp;
use Symfony\Component\Messenger\Stamp\TransportNamesStamp;

/**
 * Enqueues PENDING publications to Messenger.
 *
 * With transport_pattern (e.g. "social_%s") each platform has its own transport and worker:
 * the limits or outages of one social network do not delay another.
 */
final readonly class PublicationQueue
{
    /** Exponential backoff for automatic retries: 1, 4, 16 min. */
    public const int RETRY_BASE_DELAY_MS = 60_000;
    public const int RETRY_MULTIPLIER = 4;

    public function __construct(
        private MessageBusInterface $bus,
        private ?string $transportPattern = null,
    ) {
    }

    public function enqueue(Publication $publication, int $delayMs = 0): void
    {
        $stamps = [];
        if (null !== $this->transportPattern) {
            $stamps[] = new TransportNamesStamp([\sprintf($this->transportPattern, $publication->getPlatform())]);
        }
        if ($delayMs > 0) {
            $stamps[] = new DelayStamp($delayMs);
        }

        $this->bus->dispatch(new PublishPublication($publication->getId()->toRfc4122(), $publication->getPlatform()), $stamps);
    }

    /** Retry after the retryCount-th failed attempt. The worker skips a publication cancelled in the meantime. */
    public function enqueueRetry(Publication $publication): void
    {
        $this->enqueue($publication, self::retryDelayMs($publication->getRetryCount()));
    }

    public static function retryDelayMs(int $retryCount): int
    {
        return self::RETRY_BASE_DELAY_MS * self::RETRY_MULTIPLIER ** max(0, $retryCount - 1);
    }
}
