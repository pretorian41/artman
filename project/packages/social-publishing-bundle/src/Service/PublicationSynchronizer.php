<?php

declare(strict_types=1);

namespace Artman\SocialPublishing\Service;

use Artman\SocialPublishing\Entity\Publication;
use Artman\SocialPublishing\Entity\SocialChannel;
use Artman\SocialPublishing\Enum\PublicationStatus;
use Artman\SocialPublishing\Exception\SocialException;
use Artman\SocialPublishing\Integration\IntegrationRegistry;
use Artman\SocialPublishing\Integration\PublicationDraft;
use Artman\SocialPublishing\Integration\SocialIntegrationInterface;
use Artman\SocialPublishing\Integration\UpdatableIntegrationInterface;
use Artman\SocialPublishing\Repository\PublicationRepositoryInterface;
use Artman\SocialPublishing\Repository\SocialAccountRepositoryInterface;
use Artman\SocialPublishing\Repository\SocialChannelRepositoryInterface;
use Artman\SocialPublishing\Subject\PublishableSubjectInterface;
use Artman\SocialPublishing\Subject\SubjectContent;
use Artman\SocialPublishing\Subject\SubjectProviderInterface;
use Psr\Log\LoggerInterface;

/**
 * Brings the entity's publications in line with its channels (checkboxes + integration fields).
 *
 * For each platform the integration computes drafts (PublicationDraft), and the synchronizer
 * matches them against existing publications by variant:
 *
 * - the draft is not in the database yet — a new publication (PENDING → queue, or SCHEDULED);
 * - exists, not published yet — the new content goes out with the first attempt;
 * - exists, FAILED — new content and a retry;
 * - exists, PUBLISHED — the post is updated if the platform supports it (UpdatableIntegrationInterface),
 *   otherwise the publication is marked as outdated;
 * - a publication without a draft (photo removed, channel disabled) — cancelled if not yet executed;
 *   published posts are not deleted.
 */
final readonly class PublicationSynchronizer
{
    public function __construct(
        private IntegrationRegistry $integrations,
        private SocialChannelRepositoryInterface $channels,
        private PublicationRepositoryInterface $publications,
        private SocialAccountRepositoryInterface $accounts,
        private SubjectProviderInterface $subjects,
        private PublicationService $service,
        private LoggerInterface $logger,
    ) {
    }

    /**
     * Validates the form selection without saving.
     *
     * @return array<string, SocialException> errors per platform; key "" — an error for the whole form
     */
    public function validate(PublishableSubjectInterface $subject, ChannelSelection $selection): array
    {
        $enabled = array_filter($selection->channels, static fn (array $channel): bool => $channel['enabled']);
        if ([] === $enabled) {
            return [];
        }
        if (!$this->subjects->isPublishable($subject)) {
            return ['' => SocialException::subjectNotPublishable()];
        }

        $content = $this->subjects->content($subject);
        $errors = [];
        foreach ($enabled as $platform => $channel) {
            if (!$this->integrations->has($platform)) {
                continue;
            }
            $integration = $this->integrations->get($platform);
            try {
                if (null === $this->accounts->findByPlatform($platform)) {
                    throw SocialException::accountNotConnected($integration->label());
                }
                $this->drafts($integration, $content, $channel['options']);
            } catch (SocialException $e) {
                $errors[$platform] = $e;
            }
        }

        return $errors;
    }

    /**
     * Saves the form selection (if given) and synchronizes the publications.
     *
     * Without $selection — after a change to the entity itself (text, photos, visibility): the channels stay the same,
     * the publications get a new version of the content.
     */
    public function sync(PublishableSubjectInterface $subject, ?ChannelSelection $selection = null): SyncReport
    {
        $report = new SyncReport();
        $channels = $this->channels->findBySubject($subject);

        foreach ($selection->channels ?? [] as $platform => $choice) {
            if (!$this->integrations->has($platform)) {
                continue;
            }
            $channel = $channels[$platform] ?? null;
            if (null === $channel) {
                if (!$choice['enabled']) {
                    continue;
                }
                $channel = $channels[$platform] = new SocialChannel($subject, $platform, true, $choice['options']);
            } else {
                $channel->configure($choice['enabled'], $choice['options']);
            }
            $this->channels->save($channel);
        }

        $content = null;
        foreach ($this->integrations->all() as $platform => $integration) {
            $channel = $channels[$platform] ?? null;
            $current = $this->publications->findCurrent($subject, $platform);

            if (null === $channel || !$channel->isEnabled()) {
                $this->cancelPending($current, $report);
                continue;
            }
            if (!$this->subjects->isPublishable($subject)) {
                // Do not create new posts; already scheduled ones will fail with an explanation when executed.
                continue;
            }

            try {
                $content ??= $this->subjects->content($subject);
                $this->syncChannel($subject, $integration, $content, $channel, $current, $selection?->scheduledAt, $report);
            } catch (SocialException $e) {
                // E.g. after the entity changed, its content no longer complies with the platform's rules.
                $report->errors[$platform] = $e->text;
                $this->logger->warning('Social channel sync failed: '.$e->getMessage(), ['platform' => $platform, 'subject' => $subject->getId()->toRfc4122()]);
            }
        }

        return $report;
    }

    /**
     * @param array<string, Publication> $current
     *
     * @throws SocialException
     */
    private function syncChannel(
        PublishableSubjectInterface $subject,
        SocialIntegrationInterface $integration,
        SubjectContent $content,
        SocialChannel $channel,
        array $current,
        ?\DateTimeImmutable $scheduledAt,
        SyncReport $report,
    ): void {
        $platform = $integration->key();
        if (null === $this->accounts->findByPlatform($platform)) {
            throw SocialException::accountNotConnected($integration->label());
        }

        $drafts = $this->drafts($integration, $content, $channel->getOptions());
        $canUpdate = $integration instanceof UpdatableIntegrationInterface;

        foreach ($drafts as $variant => $draft) {
            $publication = $current[$variant] ?? null;
            unset($current[$variant]);

            if (null === $publication) {
                $publication = new Publication($subject, $platform, $draft, $scheduledAt);
                $this->publications->save($publication);
                $this->service->enqueueIfPending($publication);
                ++$report->created;
                $this->logger->info('Publication created', ['publicationId' => (string) $publication->getId(), 'platform' => $platform, 'variant' => $variant]);
                continue;
            }

            // PENDING already has a message in the queue — a second one is not needed.
            $alreadyQueued = PublicationStatus::Pending === $publication->getStatus();
            $revision = $publication->revise($draft, $canUpdate, $scheduledAt);
            $this->publications->save($publication);
            $report->count($revision);
            if (!$alreadyQueued) {
                $this->service->enqueueIfPending($publication);
            }
        }

        $this->cancelPending($current, $report);
    }

    /**
     * @param array<string, mixed> $options
     *
     * @return array<string, PublicationDraft> key — variant
     *
     * @throws SocialException
     */
    private function drafts(SocialIntegrationInterface $integration, SubjectContent $content, array $options): array
    {
        $drafts = [];
        foreach ($integration->drafts($content, $options) as $draft) {
            if (isset($drafts[$draft->variant])) {
                throw new \LogicException(\sprintf('Integration "%s" returned variant "%s" twice.', $integration->key(), $draft->variant));
            }
            $drafts[$draft->variant] = $draft;
        }

        return $drafts;
    }

    /**
     * @param array<string, Publication> $publications
     */
    private function cancelPending(array $publications, SyncReport $report): void
    {
        foreach ($publications as $publication) {
            if ($publication->getStatus()->isCancellable()) {
                $publication->cancel();
                $this->publications->save($publication);
                ++$report->cancelled;
            }
        }
    }
}
