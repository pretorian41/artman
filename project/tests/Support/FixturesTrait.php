<?php

declare(strict_types=1);

namespace App\Tests\Support;

use DAMA\DoctrineTestBundle\Doctrine\DBAL\StaticDriver;
use Doctrine\ORM\EntityManagerInterface;
use Nelmio\Alice\FilesLoaderInterface;

/**
 * Loads Alice YAML fixtures from tests/DataFixtures into the DB.
 *
 *     $objects = self::loadOrm(['Project/published.yaml']);
 *     $project = $objects['project_1'];
 *
 * No purge/truncate is performed: each test is wrapped in a transaction
 * by DAMA\DoctrineTestBundle, which is rolled back after the test. So only the fixtures
 * a given test needs are loaded, and the DB is not redeployed.
 *
 * Important: PostgreSQL sequences (identity) are not rolled back, so do not hardcode
 * numeric ids in tests; take objects from the loadOrm() result by fixture keys.
 */
trait FixturesTrait
{
    private const string FIXTURES_DIR = __DIR__.'/../DataFixtures';

    /**
     * @param list<string>         $files      paths relative to tests/DataFixtures
     * @param array<string, mixed> $parameters extra parameters for fixtures (<{param}>)
     *
     * @return array<string, object> objects keyed by fixture keys
     */
    protected static function loadOrm(array $files, ?string $entityManagerName = null, array $parameters = []): array
    {
        // Guard against writing fixtures to the DB without rollback (e.g. if the DAMA extension is disabled).
        if (!StaticDriver::isKeepStaticConnections()) {
            throw new \LogicException('Fixtures must be loaded inside a DAMA test transaction; check that DAMA\DoctrineTestBundle PHPUnit extension is enabled.');
        }

        $entityManager = self::getFixturesEntityManager($entityManagerName);

        /** @var FilesLoaderInterface $loader */
        $loader = self::getContainer()->get(FilesLoaderInterface::class);
        $objects = $loader->loadFiles(array_map(self::locateFixtureFile(...), $files), $parameters)->getObjects();

        foreach ($objects as $object) {
            $entityManager->persist($object);
        }
        $entityManager->flush();
        // The test must read data from the DB, not from the identity map.
        $entityManager->clear();

        return $objects;
    }

    protected static function getFixturesEntityManager(?string $entityManagerName = null): EntityManagerInterface
    {
        /** @var EntityManagerInterface $entityManager */
        $entityManager = self::getContainer()->get('doctrine')->getManager($entityManagerName);

        return $entityManager;
    }

    private static function locateFixtureFile(string $path): string
    {
        $realPath = realpath(self::FIXTURES_DIR.'/'.$path);

        if (false === $realPath || !is_file($realPath)) {
            throw new \LogicException(\sprintf('Fixture file "tests/DataFixtures/%s" does not exist.', $path));
        }

        return $realPath;
    }
}
