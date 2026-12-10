<?php

declare(strict_types=1);

namespace Artman\SocialPublishing\Tests\Fixtures;

use Artman\SocialPublishing\Exception\SocialApiException;
use Artman\SocialPublishing\Exception\SocialException;
use Artman\SocialPublishing\Integration\AccountCredentials;
use Artman\SocialPublishing\Integration\PublicationDraft;
use Artman\SocialPublishing\Integration\PublishContext;
use Artman\SocialPublishing\Integration\PublishRequest;
use Artman\SocialPublishing\Integration\PublishResult;
use Artman\SocialPublishing\Integration\SocialIntegrationInterface;
use Artman\SocialPublishing\OAuth\ConnectedAccount;
use Artman\SocialPublishing\OAuth\OAuthProviderInterface;
use Artman\SocialPublishing\OAuth\OAuthTokens;
use Artman\SocialPublishing\Subject\SubjectContent;
use Artman\TranslatableText\TranslatableText;

/**
 * An integration for core tests: a variant per selected photo (like Pins), a "caption" option
 * (empty — the entity's description). Cannot edit posts — see FakeUpdatableIntegration.
 */
class FakeIntegration implements SocialIntegrationInterface, OAuthProviderInterface
{
    private const string POST_URL = 'https://fake.test/%s';
    private const string AUTHORIZATION_URL = 'https://fake.test/oauth?state=%s';

    /** @var list<array{operation: string, request: PublishRequest, externalId: ?string}> */
    public array $calls = [];

    /** @var ?\Closure(PublishRequest, PublishContext): PublishResult */
    public ?\Closure $onPublish = null;

    public function __construct(
        private readonly string $key = 'fake',
    ) {
    }

    public function key(): string
    {
        return $this->key;
    }

    public function label(): string
    {
        return ucfirst($this->key);
    }

    public function icon(): string
    {
        return 'fa fa-share';
    }

    public function translationDomain(): string
    {
        return 'fake';
    }

    public function oauth(): OAuthProviderInterface
    {
        return $this;
    }

    public function optionsFormType(): string
    {
        return FakeOptionsType::class;
    }

    public function drafts(SubjectContent $content, array $options): array
    {
        $caption = \is_string($options['caption'] ?? null) && '' !== $options['caption'] ? $options['caption'] : $content->description;
        if (mb_strlen($caption) > 50) {
            throw SocialException::invalidContent(new TranslatableText('caption_too_long', ['max' => 50], 'fake'));
        }
        $imageIds = \is_array($options['images'] ?? null) && [] !== $options['images'] ? $options['images'] : [$content->images[0]->id];

        return array_map(static fn (mixed $id): PublicationDraft => new PublicationDraft((string) $id, [(string) $id], ['caption' => $caption]), array_values($imageIds));
    }

    public function publish(PublishRequest $request, AccountCredentials $credentials, PublishContext $context): PublishResult
    {
        $this->calls[] = ['operation' => 'publish', 'request' => $request, 'externalId' => null];

        return null !== $this->onPublish ? ($this->onPublish)($request, $context) : new PublishResult('ext-'.$request->variant, \sprintf(self::POST_URL, $request->variant));
    }

    public function isConfigured(): bool
    {
        return true;
    }

    public function configurationHint(): string
    {
        return 'FAKE_APP_ID';
    }

    public function authorizationUrl(string $state, string $redirectUri): string
    {
        return \sprintf(self::AUTHORIZATION_URL, $state);
    }

    public function exchangeCode(#[\SensitiveParameter] string $code, string $redirectUri): ConnectedAccount
    {
        return new ConnectedAccount('acc-1', 'artist', new OAuthTokens('token-'.$code, null));
    }

    public function supportsRefresh(): bool
    {
        return false;
    }

    public function refresh(#[\SensitiveParameter] string $accessToken, #[\SensitiveParameter] ?string $refreshToken): OAuthTokens
    {
        throw SocialApiException::permanent('Fake', new TranslatableText('no_refresh'));
    }
}
