<?php

declare(strict_types=1);

namespace Artman\Instagram;

use Artman\SocialPublishing\Exception\SocialApiException;
use Artman\SocialPublishing\Http\ApiClient;
use Artman\SocialPublishing\Integration\AccountCredentials;
use Artman\SocialPublishing\Integration\PublishContext;
use Artman\SocialPublishing\Integration\PublishRequest;
use Artman\SocialPublishing\Integration\PublishResult;
use Symfony\Component\Clock\ClockInterface;

/**
 * Content Publishing API: container(s) → (carousel container) → media_publish.
 *
 * Instagram downloads the photos from image_url itself, so the URLs must be public HTTPS (JPEG).
 * Photo order = carousel order; the first photo is the cover.
 *
 * A ready container is stored as a checkpoint (PublishContext): a retry after a temporary
 * error does not create the containers again, and a container in the PUBLISHED status means the post already
 * exists — republishing is then forbidden (protection against a duplicate after a worker crash).
 */
final readonly class InstagramPublisher
{
    public const string CHECKPOINT_CONTAINER = 'container';

    private const int STATUS_POLL_ATTEMPTS = 10;
    private const int STATUS_POLL_INTERVAL_SECONDS = 3;

    public function __construct(
        private InstagramConfig $config,
        private ApiClient $api,
        private ClockInterface $clock,
    ) {
    }

    /**
     * @throws SocialApiException
     */
    public function publish(PublishRequest $request, AccountCredentials $credentials, PublishContext $context): PublishResult
    {
        $containerId = $this->reusableContainer($credentials, $context);
        if (null === $containerId) {
            $containerId = $this->createContainer($credentials, $request);
            $context->set(self::CHECKPOINT_CONTAINER, $containerId);
        }
        $this->waitUntilReady($credentials, $containerId);

        // The only non-idempotent step: after it the post may already exist.
        $published = $this->api->request('POST', $this->config->graphUrl($credentials->externalAccountId.'/media_publish'), ['body' => [
            'creation_id' => $containerId,
            'access_token' => $credentials->accessToken,
        ]], [$credentials->accessToken], idempotent: false);

        $mediaId = $published['id'] ?? null;
        if (!\is_string($mediaId) || '' === $mediaId) {
            throw SocialApiException::permanent(Text::PLATFORM, Text::instagram('api.no_post_id'));
        }

        return new PublishResult($mediaId, $this->permalink($credentials, $mediaId));
    }

    /**
     * The container from the previous attempt, if it can still be published.
     *
     * @throws SocialApiException
     */
    private function reusableContainer(AccountCredentials $credentials, PublishContext $context): ?string
    {
        $containerId = $context->get(self::CHECKPOINT_CONTAINER);
        if (null === $containerId) {
            return null;
        }

        switch ($this->status($credentials, $containerId)) {
            case 'PUBLISHED':
                throw SocialApiException::permanent(Text::PLATFORM, Text::instagram('api.already_published'));
            case 'ERROR':
            case 'EXPIRED':
                $context->set(self::CHECKPOINT_CONTAINER, null);

                return null;
            default:
                return $containerId;
        }
    }

    private function createContainer(AccountCredentials $credentials, PublishRequest $request): string
    {
        $caption = $request->string('caption');
        $images = $request->images;

        if (1 === \count($images)) {
            return $this->createMedia($credentials, ['image_url' => $images[0]->url, 'caption' => $caption]);
        }

        $children = [];
        foreach ($images as $image) {
            $children[] = $this->createMedia($credentials, ['image_url' => $image->url, 'is_carousel_item' => 'true']);
        }
        foreach ($children as $childId) {
            $this->waitUntilReady($credentials, $childId);
        }

        return $this->createMedia($credentials, [
            'media_type' => 'CAROUSEL',
            'children' => implode(',', $children),
            'caption' => $caption,
        ]);
    }

    /**
     * @param array<string, string> $params
     */
    private function createMedia(AccountCredentials $credentials, array $params): string
    {
        $data = $this->api->request('POST', $this->config->graphUrl($credentials->externalAccountId.'/media'), [
            'body' => $params + ['access_token' => $credentials->accessToken],
        ], [$credentials->accessToken]);

        $id = $data['id'] ?? null;
        if (!\is_string($id) || '' === $id) {
            throw SocialApiException::temporary(Text::PLATFORM, Text::instagram('api.no_container_id'));
        }

        return $id;
    }

    private function status(AccountCredentials $credentials, string $containerId): ?string
    {
        $data = $this->api->request('GET', $this->config->graphUrl($containerId), ['query' => [
            'fields' => 'status_code',
            'access_token' => $credentials->accessToken,
        ]], [$credentials->accessToken]);

        return \is_string($data['status_code'] ?? null) ? $data['status_code'] : null;
    }

    private function waitUntilReady(AccountCredentials $credentials, string $containerId): void
    {
        for ($attempt = 1; $attempt <= self::STATUS_POLL_ATTEMPTS; ++$attempt) {
            switch ($this->status($credentials, $containerId)) {
                case 'FINISHED':
                    return;
                case 'PUBLISHED':
                    throw SocialApiException::permanent(Text::PLATFORM, Text::instagram('api.already_published'));
                case 'ERROR':
                    throw SocialApiException::permanent(Text::PLATFORM, Text::instagram('api.processing_error'));
                case 'EXPIRED':
                    throw SocialApiException::temporary(Text::PLATFORM, Text::instagram('api.container_expired'));
            }

            if ($attempt < self::STATUS_POLL_ATTEMPTS) {
                $this->clock->sleep(self::STATUS_POLL_INTERVAL_SECONDS);
            }
        }

        throw SocialApiException::temporary(Text::PLATFORM, Text::instagram('api.still_processing'));
    }

    private function permalink(AccountCredentials $credentials, string $mediaId): ?string
    {
        try {
            $data = $this->api->request('GET', $this->config->graphUrl($mediaId), ['query' => [
                'fields' => 'permalink',
                'access_token' => $credentials->accessToken,
            ]], [$credentials->accessToken]);
        } catch (SocialApiException) {
            // The post is already published — a missing link does not make the publication a failure.
            return null;
        }

        return \is_string($data['permalink'] ?? null) ? $data['permalink'] : null;
    }
}
