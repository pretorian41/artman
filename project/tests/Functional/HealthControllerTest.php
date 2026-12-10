<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class HealthControllerTest extends WebTestCase
{
    private const string HEALTH_URL = '/health';
    private const string HOME_URL = '/uk';

    public function testHealthEndpointReportsOk(): void
    {
        $client = self::createClient();
        $client->request('GET', self::HEALTH_URL);

        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('Content-Type', 'application/json');

        /** @var array{status: string, checks: array<string, bool>, warnings: list<string>} $payload */
        $payload = json_decode((string) $client->getResponse()->getContent(), true, flags: \JSON_THROW_ON_ERROR);

        self::assertSame('ok', $payload['status']);
        self::assertTrue($payload['checks']['database']);
        self::assertTrue($payload['checks']['storage']);
        self::assertSame([], $payload['warnings']);
    }

    public function testHomePageIsRendered(): void
    {
        $client = self::createClient();
        $client->request('GET', self::HOME_URL);

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Yana Art');
    }
}
