<?php

declare(strict_types=1);

namespace App\Tests\Integration\Infrastructure\Health;

use App\Domain\Catalog\Entity\Project;
use App\Infrastructure\Health\HealthChecker;
use App\Tests\Support\IntegrationTestCase;
use Artman\SocialPublishing\Entity\Publication;
use Artman\SocialPublishing\Integration\PublicationDraft;
use Doctrine\DBAL\Connection;

final class HealthCheckerTest extends IntegrationTestCase
{
    public function testAllChecksPassWithRealDatabaseAndStorage(): void
    {
        $checks = self::getService(HealthChecker::class)->check();

        self::assertSame(['database' => true, 'storage' => true], $checks);
    }

    public function testMissingStorageDirectoryIsReported(): void
    {
        $checker = new HealthChecker(
            self::getService(Connection::class),
            sys_get_temp_dir().'/artman-missing-'.bin2hex(random_bytes(4)),
        );

        self::assertSame(['database' => true, 'storage' => false], $checker->check());
    }

    public function testNoWarningsWhenBackgroundProcessingIsHealthy(): void
    {
        self::assertSame([], self::getService(HealthChecker::class)->warnings());
    }

    public function testStalledQueueAndFailedMessagesAreReported(): void
    {
        $connection = self::getService(Connection::class);
        $insert = "INSERT INTO messenger_messages (body, headers, queue_name, created_at, available_at) VALUES ('{}', '{}', ?, now() AT TIME ZONE 'UTC' - interval '1 hour', now() AT TIME ZONE 'UTC' - interval '1 hour')";
        $connection->executeStatement($insert, ['async']);
        $connection->executeStatement($insert, ['failed']);

        self::assertSame(['queue_stalled', 'failed_messages'], self::getService(HealthChecker::class)->warnings());
    }

    public function testFreshQueuedMessageIsNotAWarning(): void
    {
        self::getService(Connection::class)->executeStatement(
            "INSERT INTO messenger_messages (body, headers, queue_name, created_at, available_at) VALUES ('{}', '{}', 'async', now() AT TIME ZONE 'UTC', now() AT TIME ZONE 'UTC')",
        );

        self::assertSame([], self::getService(HealthChecker::class)->warnings());
    }

    public function testOverdueScheduledPublicationMeansSchedulerIsDown(): void
    {
        $fixtures = self::loadOrm(['Catalog/public.yaml']);
        $fixture = $fixtures['p_featured'];
        \assert($fixture instanceof Project);
        $em = self::getEntityManager();
        $project = $em->find(Project::class, $fixture->getId());
        \assert($project instanceof Project);
        $imageId = $project->getImages()[0]->getId()->toRfc4122();
        $em->persist(new Publication($project, 'pinterest', new PublicationDraft($imageId, [$imageId], ['title' => 'T']), new \DateTimeImmutable('+1 day')));
        $em->flush();
        self::getService(Connection::class)->executeStatement("UPDATE publication SET scheduled_at = now() - interval '30 minutes'");

        self::assertSame(['scheduler_stalled'], self::getService(HealthChecker::class)->warnings());
    }
}
