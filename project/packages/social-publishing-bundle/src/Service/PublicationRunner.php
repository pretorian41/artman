<?php

declare(strict_types=1);

namespace Artman\SocialPublishing\Service;

use Artman\SocialPublishing\Entity\Publication;
use Artman\SocialPublishing\Exception\SocialApiException;
use Artman\SocialPublishing\Exception\SocialException;
use Artman\SocialPublishing\Integration\IntegrationRegistry;
use Artman\SocialPublishing\Integration\PublishContext;
use Artman\SocialPublishing\Integration\PublishImage;
use Artman\SocialPublishing\Integration\PublishRequest;
use Artman\SocialPublishing\Integration\UpdatableIntegrationInterface;
use Artman\SocialPublishing\Repository\PublicationRepositoryInterface;
use Artman\SocialPublishing\Subject\SubjectProviderInterface;
use Artman\SocialPublishing\Text;
use Psr\Log\LoggerInterface;
use Symfony\Component\Uid\Uuid;

/**
 * Executes a single publication in a worker.
 *
 * Guarantees:
 * - idempotency: a publication is claimed by only one worker and only from PENDING
 *   (atomic claimForProcessing); a redelivered message does nothing;
 * - PUBLISHED is set only after the platform has returned an external ID;
 * - temporary errors — automatic retry with exponential backoff (up to MAX_AUTO_RETRIES),
 *   permanent ones — immediately FAILED with an explanation for the administrator;
 * - unknown outcome (no response to a create request) and worker crash — FAILED without auto-retry:
 *   the post may have appeared, and a retry would create a duplicate;
 * - intermediate integration steps are saved (PublishContext), so a retry resumes instead of starting over;
 * - an error on one platform does not affect another (separate messages, publications and queues).
 */
final readonly class PublicationRunner
{
    public function __construct(
        private IntegrationRegistry $integrations,
        private PublicationRepositoryInterface $publications,
        private SubjectProviderInterface $subjects,
        private SocialAccountService $accounts,
        private PublicationQueue $queue,
        private LoggerInterface $logger,
    ) {
    }

    public function run(string $publicationId): void
    {
        $publication = Uuid::isValid($publicationId) ? $this->publications->claimForProcessing(Uuid::fromString($publicationId)) : null;
        if (null === $publication) {
            $this->logger->info('Skip publication: not pending (already processed, cancelled or deleted)', ['publicationId' => $publicationId]);

            return;
        }

        $context = [
            'publicationId' => $publicationId,
            'platform' => $publication->getPlatform(),
            'operation' => $publication->isNewPost() ? 'create' : 'update',
            'attempt' => $publication->getRetryCount() + 1,
        ];

        try {
            $integration = $this->integrations->get($publication->getPlatform());
            $request = $this->buildRequest($publication);
            $credentials = $this->accounts->credentials($publication->getPlatform());

            if ($publication->isNewPost()) {
                $checkpoint = new PublishContext($publication->getCheckpoints(), function (string $key, ?string $value) use ($publication): void {
                    $publication->setCheckpoint($key, $value);
                    $this->publications->save($publication);
                });
                $result = $integration->publish($request, $credentials, $checkpoint);
            } elseif ($integration instanceof UpdatableIntegrationInterface) {
                $result = $integration->update((string) $publication->getExternalId(), $request, $credentials);
            } else {
                throw new SocialException(Text::social('publication.update_unsupported', ['platform' => $integration->label()]));
            }
        } catch (SocialException $e) {
            // Business rule violated (entity became private, account disconnected…) — retrying will not help.
            $publication->failAttempt($e->text, retryable: false);
            $this->publications->save($publication);
            $this->logger->warning('Publication failed: '.$e->getMessage(), $context);

            return;
        } catch (SocialApiException $e) {
            $this->handleApiError($publication, $e, $context);

            return;
        } catch (\Throwable $e) {
            // Unexpected error (bug, invalid API response, integration bundle removed): do not retry blindly.
            $publication->failAttempt(Text::social('publication.unexpected_error', ['class' => $e::class]), retryable: false);
            $this->publications->save($publication);
            $this->logger->error('Publication failed with unexpected error', $context + ['exception' => $e]);

            return;
        }

        $publication->markPublished($result->externalId, $result->externalUrl);
        $this->publications->save($publication);
        $this->logger->info('Publication published', $context + ['externalId' => $result->externalId]);
    }

    /**
     * @param array<string, mixed> $context
     */
    private function handleApiError(Publication $publication, SocialApiException $e, array $context): void
    {
        $willRetry = $publication->failAttempt($e->text, $e->retryable);
        $this->publications->save($publication);

        if ($willRetry) {
            $this->queue->enqueueRetry($publication);
            $this->logger->warning('Publication attempt failed, will retry', $context + [
                'error' => $e->getMessage(),
                'retryInMs' => PublicationQueue::retryDelayMs($publication->getRetryCount()),
            ]);

            return;
        }

        $this->logger->error('Publication failed', $context + ['error' => $e->getMessage(), 'authError' => $e->authError]);
    }

    /**
     * @throws SocialException
     * @throws SocialApiException temporary: the photos are still being processed
     */
    private function buildRequest(Publication $publication): PublishRequest
    {
        $subject = $publication->getSubject();
        if (!$this->subjects->isPublishable($subject)) {
            throw SocialException::subjectNotPublishable();
        }

        $content = $this->subjects->content($subject);
        $platform = $this->integrations->label($publication->getPlatform());

        $images = [];
        foreach ($publication->getImageIds() as $imageId) {
            $image = $content->image($imageId) ?? throw new SocialException(Text::social('publication.images_removed'));
            if (null === $image->url) {
                throw SocialApiException::temporary($platform, Text::social('publication.image_processing', ['file' => $image->filename]));
            }
            $images[] = new PublishImage($image->url, $image->altText ?? $content->title);
        }

        return new PublishRequest(
            publicationId: $publication->getId()->toRfc4122(),
            variant: $publication->getVariant(),
            images: $images,
            payload: $publication->getPayload(),
            link: $content->link,
        );
    }
}
