<?php

declare(strict_types=1);

namespace Artman\Pinterest;

use Artman\SocialPublishing\Exception\SocialApiException;
use Artman\SocialPublishing\Http\ApiClient;
use Artman\SocialPublishing\Integration\AccountCredentials;
use Artman\SocialPublishing\Integration\PublishRequest;
use Artman\SocialPublishing\Integration\PublishResult;

/**
 * Pinterest API v5: creating a Pin (POST /pins with media_source.image_url — Pinterest downloads the photo itself),
 * editing it (PATCH /pins/{id}) and listing boards.
 */
final readonly class PinterestApi
{
    private const int MAX_ALT_TEXT = 500;

    public function __construct(
        private PinterestConfig $config,
        private ApiClient $api,
    ) {
    }

    /**
     * @throws SocialApiException
     */
    public function createPin(PublishRequest $request, AccountCredentials $credentials): PublishResult
    {
        $image = $request->images[0];
        $payload = $this->pinFields($request) + ['media_source' => ['source_type' => 'image_url', 'url' => $image->url]];

        $pin = $this->api->request('POST', $this->config->apiUrl('pins'), [
            'auth_bearer' => $credentials->accessToken,
            'json' => $payload,
        ], [$credentials->accessToken], idempotent: false);

        $id = $pin['id'] ?? null;
        if (!\is_string($id) || '' === $id) {
            throw SocialApiException::permanent(Text::PLATFORM, Text::pinterest('api.no_pin_id'));
        }

        return new PublishResult($id, self::pinUrl($id));
    }

    /**
     * A Pin's photo cannot be changed — only the text, link, board and alt.
     *
     * @throws SocialApiException
     */
    public function updatePin(string $pinId, PublishRequest $request, AccountCredentials $credentials): PublishResult
    {
        $this->api->request('PATCH', $this->config->apiUrl('pins/'.rawurlencode($pinId)), [
            'auth_bearer' => $credentials->accessToken,
            'json' => $this->pinFields($request),
        ], [$credentials->accessToken]);

        return new PublishResult($pinId, self::pinUrl($pinId));
    }

    /**
     * @return list<PinterestBoard> sorted by name
     *
     * @throws SocialApiException
     */
    public function listBoards(#[\SensitiveParameter] string $accessToken): array
    {
        $boards = [];
        $bookmark = null;

        // At most 5 pages of 100 boards — plenty for a single account.
        for ($page = 0; $page < 5; ++$page) {
            $data = $this->api->request('GET', $this->config->apiUrl('boards'), [
                'auth_bearer' => $accessToken,
                'query' => array_filter(['page_size' => 100, 'bookmark' => $bookmark]),
            ], [$accessToken]);

            foreach (\is_array($data['items'] ?? null) ? $data['items'] : [] as $item) {
                if (\is_array($item) && \is_string($item['id'] ?? null) && \is_string($item['name'] ?? null)) {
                    $boards[] = new PinterestBoard($item['id'], $item['name']);
                }
            }

            $bookmark = $data['bookmark'] ?? null;
            if (!\is_string($bookmark) || '' === $bookmark) {
                break;
            }
        }

        usort($boards, static fn (PinterestBoard $a, PinterestBoard $b): int => strcasecmp($a->name, $b->name));

        return $boards;
    }

    /**
     * @return array<string, string>
     */
    private function pinFields(PublishRequest $request): array
    {
        $fields = [
            'board_id' => $request->string('board_id'),
            'title' => $request->string('title'),
            'description' => $request->string('description'),
            'link' => $request->link,
        ];
        $alt = $request->images[0]->altText;
        if (null !== $alt && '' !== $alt) {
            $fields['alt_text'] = mb_substr($alt, 0, self::MAX_ALT_TEXT);
        }

        return $fields;
    }

    private static function pinUrl(string $id): string
    {
        return \sprintf('https://www.pinterest.com/pin/%s/', rawurlencode($id));
    }
}
