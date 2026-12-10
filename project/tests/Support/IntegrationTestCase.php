<?php

declare(strict_types=1);

namespace App\Tests\Support;

use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Base class for integration tests: a real container and PostgreSQL,
 * each test runs in a DAMA transaction that is rolled back.
 */
abstract class IntegrationTestCase extends KernelTestCase
{
    use FixturesTrait;

    protected function setUp(): void
    {
        parent::setUp();
        self::bootKernel();
    }

    protected static function getEntityManager(): EntityManagerInterface
    {
        return self::getFixturesEntityManager();
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $id
     *
     * @return T
     */
    protected static function getService(string $id): object
    {
        $service = self::getContainer()->get($id);
        \assert($service instanceof $id);

        return $service;
    }
}
