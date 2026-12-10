<?php

declare(strict_types=1);

namespace Artman\SocialPublishing\Tests\Fixtures;

use Artman\SocialPublishing\Entity\SocialAccount;
use Artman\SocialPublishing\Integration\IntegrationRegistry;
use Artman\SocialPublishing\Security\SodiumTokenCipher;
use Artman\SocialPublishing\Service\PublicationQueue;
use Artman\SocialPublishing\Service\PublicationRunner;
use Artman\SocialPublishing\Service\PublicationService;
use Artman\SocialPublishing\Service\PublicationSynchronizer;
use Artman\SocialPublishing\Service\SocialAccountService;
use Artman\SocialPublishing\Test\InMemory\InMemoryAccountRepository;
use Artman\SocialPublishing\Test\InMemory\InMemoryChannelRepository;
use Artman\SocialPublishing\Test\InMemory\InMemoryPublicationRepository;
use Artman\SocialPublishing\Test\Subject\TestSubjectProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\Clock\Clock;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Clock\NativeClock;

/**
 * The core, assembled by hand on in-memory repositories, with a fixed clock.
 */
abstract class CoreTestCase extends TestCase
{
    protected const string KEY = 'A1KZtLzKpIvNC/kamRbMUWuNW7Ub/tZruQmOoWucs9E=';

    protected MockClock $clock;
    protected InMemoryPublicationRepository $publications;
    protected InMemoryChannelRepository $channels;
    protected InMemoryAccountRepository $accounts;
    protected TestSubjectProvider $subjects;
    protected FakeIntegration $fake;
    protected SodiumTokenCipher $cipher;

    protected RecordingBus $bus;

    protected function setUp(): void
    {
        $this->clock = new MockClock('2026-11-28 12:00:00 Europe/Kyiv');
        Clock::set($this->clock);

        $this->publications = new InMemoryPublicationRepository();
        $this->channels = new InMemoryChannelRepository();
        $this->accounts = new InMemoryAccountRepository();
        $this->subjects = new TestSubjectProvider();
        $this->fake = new FakeUpdatableIntegration();
        $this->cipher = new SodiumTokenCipher(self::KEY);
        $this->bus = new RecordingBus();
    }

    protected function tearDown(): void
    {
        Clock::set(new NativeClock());
    }

    protected function registry(): IntegrationRegistry
    {
        return new IntegrationRegistry([$this->fake]);
    }

    protected function queue(): PublicationQueue
    {
        return new PublicationQueue($this->bus, 'social_%s');
    }

    protected function service(): PublicationService
    {
        return new PublicationService($this->publications, $this->queue(), new NullLogger());
    }

    protected function synchronizer(): PublicationSynchronizer
    {
        return new PublicationSynchronizer($this->registry(), $this->channels, $this->publications, $this->accounts, $this->subjects, $this->service(), new NullLogger());
    }

    protected function accountService(): SocialAccountService
    {
        return new SocialAccountService($this->registry(), $this->accounts, $this->cipher, new NullLogger());
    }

    protected function runner(): PublicationRunner
    {
        return new PublicationRunner($this->registry(), $this->publications, $this->subjects, $this->accountService(), $this->queue(), new NullLogger());
    }

    protected function connect(string $platform = 'fake'): SocialAccount
    {
        $account = new SocialAccount($platform, 'acc-1', 'artist');
        $account->storeTokens($this->cipher->encrypt('secret-token'), null);
        $this->accounts->save($account);

        return $account;
    }
}
