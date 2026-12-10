<?php

declare(strict_types=1);

namespace Artman\Pinterest;

use Artman\SocialPublishing\Exception\SocialApiException;
use Artman\SocialPublishing\Exception\SocialException;
use Artman\SocialPublishing\Service\SocialAccountService;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\Cache\ItemInterface;

/**
 * Boards of the connected account for the form. Cached for 10 minutes so that opening the entity
 * form does not hit the API every time.
 */
final readonly class PinterestBoards
{
    private const int TTL = 600;

    public function __construct(
        private PinterestApi $api,
        private SocialAccountService $accounts,
        private ?CacheInterface $cache = null,
    ) {
    }

    /**
     * @return list<PinterestBoard>
     *
     * @throws SocialException    the account is not connected
     * @throws SocialApiException
     */
    public function list(): array
    {
        $credentials = $this->accounts->credentials(PinterestIntegration::KEY);
        if (null === $this->cache) {
            return $this->api->listBoards($credentials->accessToken);
        }

        $rows = $this->cache->get('pinterest_boards_'.hash('xxh3', $credentials->externalAccountId), function (ItemInterface $item) use ($credentials): array {
            $item->expiresAfter(self::TTL);

            return array_map(static fn (PinterestBoard $b): array => [$b->id, $b->name], $this->api->listBoards($credentials->accessToken));
        });

        return array_map(static fn (array $row): PinterestBoard => new PinterestBoard($row[0], $row[1]), $rows);
    }
}
