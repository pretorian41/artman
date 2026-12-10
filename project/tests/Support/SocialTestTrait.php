<?php

declare(strict_types=1);

namespace App\Tests\Support;

use Artman\SocialPublishing\Entity\SocialAccount;
use Artman\SocialPublishing\Security\TokenCipherInterface;
use Artman\SocialPublishing\Test\FakeHttpApi;
use Doctrine\ORM\EntityManagerInterface;

use function Symfony\Component\Clock\now;

use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Transport\InMemory\InMemoryTransport;

trait SocialTestTrait
{
    protected static function fakeSocialApi(): FakeHttpApi
    {
        /** @var MockHttpClient $client */
        $client = self::getContainer()->get('test.social_http_client');

        return new FakeHttpApi($client);
    }

    protected static function connectAccount(string $platform, string $accessToken = 'access-token', ?\DateTimeImmutable $expiresAt = null, ?string $refreshToken = null): SocialAccount
    {
        /** @var TokenCipherInterface $cipher */
        $cipher = self::getContainer()->get(TokenCipherInterface::class);

        $account = new SocialAccount($platform, 'instagram' === $platform ? '17841400000000001' : 'artist', 'artist');
        $account->storeTokens(
            $cipher->encrypt($accessToken),
            $expiresAt ?? now()->modify('+30 days'),
            null === $refreshToken ? null : $cipher->encrypt($refreshToken),
            null === $refreshToken ? null : now()->modify('+300 days'),
        );

        $em = self::getContainer()->get('doctrine')->getManager();
        \assert($em instanceof EntityManagerInterface);
        $em->persist($account);
        $em->flush();

        return $account;
    }

    /**
     * Messages in the platform queue (social_<platform> transport).
     *
     * @return list<Envelope>
     */
    protected static function queued(string $platform): array
    {
        return iterator_to_array(self::socialTransport($platform)->getSent(), false);
    }

    protected static function resetQueues(): void
    {
        foreach (['instagram', 'pinterest'] as $platform) {
            self::socialTransport($platform)->reset();
        }
    }

    private static function socialTransport(string $platform): InMemoryTransport
    {
        $transport = self::getContainer()->get('messenger.transport.social_'.$platform);
        \assert($transport instanceof InMemoryTransport);

        return $transport;
    }
}
