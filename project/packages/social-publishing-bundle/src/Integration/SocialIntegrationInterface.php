<?php

declare(strict_types=1);

namespace Artman\SocialPublishing\Integration;

use Artman\SocialPublishing\Exception\SocialApiException;
use Artman\SocialPublishing\Exception\SocialException;
use Artman\SocialPublishing\OAuth\OAuthProviderInterface;
use Artman\SocialPublishing\Subject\SubjectContent;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/**
 * Integration with a single social network. A separate bundle registers the implementation as a service,
 * and the core automatically adds its checkbox to the form, an account connection page and a queue.
 *
 * The integration only turns content into platform API calls. Statuses, retries,
 * duplicate protection and storing the result are the core's responsibility.
 */
#[AutoconfigureTag(self::TAG)]
interface SocialIntegrationInterface
{
    public const string TAG = 'social_publishing.integration';

    /** Stable key: stored in the database, used in URLs and the queue name ("instagram"). */
    public function key(): string;

    /** Human-readable name ("Instagram"). */
    public function label(): string;

    /** Font Awesome icon class for the admin. */
    public function icon(): string;

    /** The integration's translation domain (form labels, errors). */
    public function translationDomain(): string;

    public function oauth(): OAuthProviderInterface;

    /**
     * Form type for the channel fields (board, hashtags, photos…). Receives the `subject_content` option
     * (SubjectContent) — see AbstractChannelOptionsType.
     *
     * @return class-string<\Symfony\Component\Form\FormTypeInterface<mixed>>
     */
    public function optionsFormType(): string;

    /**
     * Turns the channel settings into publications. The variant is the key by which the core matches
     * a draft to an already created publication (Instagram — a single post "", Pinterest — a Pin per photo).
     *
     * @param array<string, mixed> $options channel form data
     *
     * @return list<PublicationDraft>
     *
     * @throws SocialException the content violates the platform's rules
     */
    public function drafts(SubjectContent $content, array $options): array;

    /**
     * Creates a post. Returns the result only after confirmation by the platform.
     *
     * Multi-step APIs save intermediate IDs via $context: if the worker crashes or an attempt
     * ends with a temporary error, the next attempt resumes instead of starting over.
     *
     * @throws SocialApiException
     */
    public function publish(PublishRequest $request, AccountCredentials $credentials, PublishContext $context): PublishResult;
}
