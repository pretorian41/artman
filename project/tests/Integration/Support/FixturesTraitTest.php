<?php

declare(strict_types=1);

namespace App\Tests\Integration\Support;

use App\Tests\Support\IntegrationTestCase;
use DAMA\DoctrineTestBundle\Doctrine\DBAL\StaticDriver;

final class FixturesTraitTest extends IntegrationTestCase
{
    public function testTestRunsInsideDamaTransaction(): void
    {
        // Without this, loadOrm() refuses to write to the DB.
        self::assertTrue(StaticDriver::isKeepStaticConnections());
    }

    public function testMissingFixtureFileIsReported(): void
    {
        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('tests/DataFixtures/missing.yaml');

        self::loadOrm(['missing.yaml']);
    }
}
