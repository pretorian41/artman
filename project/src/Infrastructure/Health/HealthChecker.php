<?php

declare(strict_types=1);

namespace App\Infrastructure\Health;

use Artman\SocialPublishing\Repository\PublicationRepositoryInterface;
use Doctrine\DBAL\Connection;

use function Symfony\Component\Clock\now;

/**
 * Application health check for the health endpoint and external monitoring.
 *
 * - check(): critical dependencies (DB, storage). Failure → HTTP 503, the deploy is rolled back.
 * - warnings(): background processes (worker, scheduler, failed queue). They do not fail the deploy,
 *   but switch the status to "degraded" — the uptime monitor catches this by keyword.
 */
final readonly class HealthChecker
{
    /** A message waiting in the queue longer than this means the worker is down or falling behind. */
    private const string QUEUE_STALE_AFTER = 'PT15M';
    /** A SCHEDULED publication overdue longer than this means the scheduler is down. */
    private const string SCHEDULER_STALE_AFTER = 'PT10M';

    public function __construct(
        private Connection $connection,
        private string $mediaStorageDir,
        private ?PublicationRepositoryInterface $publications = null,
    ) {
    }

    /**
     * @return array<string, bool>
     */
    public function check(): array
    {
        return [
            'database' => $this->isDatabaseAvailable(),
            'storage' => is_dir($this->mediaStorageDir) && is_writable($this->mediaStorageDir),
        ];
    }

    /**
     * @return list<string> warning codes: queue_stalled, failed_messages, scheduler_stalled
     */
    public function warnings(): array
    {
        $warnings = [];

        try {
            // Messenger stores dates in UTC without a time zone.
            $staleBefore = now()->setTimezone(new \DateTimeZone('UTC'))->sub(new \DateInterval(self::QUEUE_STALE_AFTER))->format('Y-m-d H:i:s');
            $stalled = (int) $this->connection->fetchOne(
                "SELECT count(*) FROM messenger_messages WHERE queue_name = 'async' AND delivered_at IS NULL AND available_at < ?",
                [$staleBefore],
            );
            if ($stalled > 0) {
                $warnings[] = 'queue_stalled';
            }
            if ((int) $this->connection->fetchOne("SELECT count(*) FROM messenger_messages WHERE queue_name = 'failed'") > 0) {
                $warnings[] = 'failed_messages';
            }
        } catch (\Throwable) {
            // The table may be missing (tests with the in-memory transport) — not a background process problem.
        }

        try {
            if (null !== $this->publications && $this->publications->countOverdueScheduled(now()->sub(new \DateInterval(self::SCHEDULER_STALE_AFTER))) > 0) {
                $warnings[] = 'scheduler_stalled';
            }
        } catch (\Throwable) {
        }

        return $warnings;
    }

    private function isDatabaseAvailable(): bool
    {
        try {
            $this->connection->executeQuery('SELECT 1');

            return true;
        } catch (\Throwable) {
            return false;
        }
    }
}
