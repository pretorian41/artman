# artman/social-publishing-bundle

Core for publishing application entities to social networks. Specific platforms are separate bundles
(`artman/instagram-bundle`, `artman/pinterest-bundle`) that implement `SocialIntegrationInterface`.

What the core provides:

- **Channels in the entity form.** `SocialChannelsType`: a checkbox and fields for each installed integration, a shared date.
- **Synchronization on the save event.** `PublishableSubjectSaved` → `PublicationSynchronizer`:
  - creates, updates and cancels publications;
  - updates published posts if the platform supports it (`UpdatableIntegrationInterface`);
  - otherwise marks the publication as outdated.
- **Queue and worker.** `PublishPublication` → `PublicationRunner`:
  - atomic claim;
  - retries with a 1 / 4 / 16 min backoff;
  - a separate queue per platform.
- **Duplicate protection.**
  - A partial unique index on (entity, platform, variant).
  - A request with an unknown outcome is not retried automatically.
  - Checkpoints for multi-step APIs (`PublishContext`).
- **OAuth accounts.** Tokens are encrypted (libsodium) and refreshed automatically (`RefreshSocialTokens`).
- **Testing tools.**
  - `Test\FakeHttpApi`, `Test\IntegrationTestKernel`, `Test\InMemory\*`;
  - `Test\TranslationFilesTestCase` for integration bundles.

## Installation

```php
// config/bundles.php
Artman\SocialPublishing\SocialPublishingBundle::class => ['all' => true],
```

```yaml
# config/packages/social_publishing.yaml
social_publishing:
    subject_class: App\Entity\Project        # Doctrine entity, implements PublishableSubjectInterface
    token_key: '%env(SOCIAL_TOKEN_KEY)%'     # openssl rand -base64 32
    transport_pattern: 'social_%s'           # queue per platform; null — routing via framework.messenger.routing
```

```yaml
# config/services.yaml — the entity's content for social networks
Artman\SocialPublishing\Subject\SubjectProviderInterface: '@App\Social\ProjectSubjects'
```

Messenger transports `social_<integration key>` and a worker for each: `messenger:consume social_instagram`.
Scheduler: `DispatchDuePublications` (every minute), `RecoverStuckPublications` (every 5 min), `RefreshSocialTokens` (daily).

After the entity changes, the application dispatches the event (in the same transaction):

```php
$dispatcher->dispatch(new PublishableSubjectSaved($project, ChannelSelection::fromFormData($form->get('social')->getData())));
$dispatcher->dispatch(new PublishableSubjectSaved($project)); // changed outside the form: the channels stay the same
```

Form: a `SocialChannelsType` field (`mapped: false`, `subject` option), theme `@SocialPublishing/form/theme.html.twig`.

## New integration

1. A service implementing `SocialIntegrationInterface` (or `UpdatableIntegrationInterface`) tagged `social_publishing.integration`.
2. A form type for the channel fields based on `AbstractChannelOptionsType` (`subject_content` option).
3. `drafts()` — the platform's rules (throws `SocialException` with a text in the integration's domain), `publish()` — the API.
4. `ApiClient` with its own `ApiErrorParserInterface` on the `social_publishing.http_client` HTTP client.
5. Translations in `translations/<domain>+intl-icu.<locale>.yaml`.

## Tests

```bash
composer install && vendor/bin/phpunit
```
