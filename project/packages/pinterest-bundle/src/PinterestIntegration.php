<?php

declare(strict_types=1);

namespace Artman\Pinterest;

use Artman\Pinterest\Form\PinterestOptionsType;
use Artman\SocialPublishing\Exception\SocialException;
use Artman\SocialPublishing\Integration\AccountCredentials;
use Artman\SocialPublishing\Integration\PublicationDraft;
use Artman\SocialPublishing\Integration\PublishContext;
use Artman\SocialPublishing\Integration\PublishRequest;
use Artman\SocialPublishing\Integration\PublishResult;
use Artman\SocialPublishing\Integration\UpdatableIntegrationInterface;
use Artman\SocialPublishing\OAuth\OAuthProviderInterface;
use Artman\SocialPublishing\Subject\SubjectContent;

/**
 * A separate Pin for each selected photo (variant = photo ID); every Pin links to the entity's page.
 *
 * Pinterest allows editing a Pin, so changing the entity's title or description updates already published Pins.
 */
final readonly class PinterestIntegration implements UpdatableIntegrationInterface
{
    public const string KEY = 'pinterest';

    public const int MAX_PINS = 10;
    public const int MAX_TITLE = 100;
    public const int MAX_DESCRIPTION = 800;

    public function __construct(
        private PinterestOAuthProvider $oauth,
        private PinterestApi $api,
    ) {
    }

    public function key(): string
    {
        return self::KEY;
    }

    public function label(): string
    {
        return Text::PLATFORM;
    }

    public function icon(): string
    {
        return 'fa-brands fa-pinterest';
    }

    public function translationDomain(): string
    {
        return Text::DOMAIN;
    }

    public function oauth(): OAuthProviderInterface
    {
        return $this->oauth;
    }

    public function optionsFormType(): string
    {
        return PinterestOptionsType::class;
    }

    public static function defaultTitle(SubjectContent $content): string
    {
        return mb_substr(trim($content->title), 0, self::MAX_TITLE);
    }

    public static function defaultDescription(SubjectContent $content): string
    {
        return mb_substr(trim($content->description), 0, self::MAX_DESCRIPTION);
    }

    /**
     * Options: board ("ID::name"), images (IDs; empty — the cover), title, description (empty — taken from the entity).
     */
    public function drafts(SubjectContent $content, array $options): array
    {
        [$boardId, $boardName] = array_pad(explode('::', self::string($options, 'board') ?? '', 2), 2, '');
        if ('' === trim($boardId)) {
            throw SocialException::invalidContent(Text::pinterest('content.no_board'));
        }

        $title = self::string($options, 'title') ?? self::defaultTitle($content);
        if ('' === $title || mb_strlen($title) > self::MAX_TITLE) {
            throw SocialException::invalidContent(Text::pinterest('content.title_length', ['max' => self::MAX_TITLE]));
        }
        $description = self::string($options, 'description') ?? self::defaultDescription($content);
        if (mb_strlen($description) > self::MAX_DESCRIPTION) {
            throw SocialException::invalidContent(Text::pinterest('content.description_too_long', ['max' => self::MAX_DESCRIPTION]));
        }

        // Photos later removed from the entity drop out of the selection (their Pins are cancelled if not yet published).
        $imageIds = array_values(array_unique(array_filter(
            \is_array($options['images'] ?? null) ? $options['images'] : [],
            static fn (mixed $id): bool => \is_string($id) && null !== $content->image($id),
        )));
        if ([] === $imageIds) {
            $cover = $content->images[0] ?? throw SocialException::invalidContent(Text::pinterest('content.no_images'));
            $imageIds = [$cover->id];
        }
        if (\count($imageIds) > self::MAX_PINS) {
            throw SocialException::invalidContent(Text::pinterest('content.too_many_pins', ['max' => self::MAX_PINS]));
        }

        $payload = ['board_id' => trim($boardId), 'board_name' => mb_substr(trim($boardName), 0, 180), 'title' => $title, 'description' => $description];
        $drafts = [];
        foreach ($imageIds as $id) {
            $drafts[] = new PublicationDraft($id, [$id], $payload);
        }

        return $drafts;
    }

    public function publish(PublishRequest $request, AccountCredentials $credentials, PublishContext $context): PublishResult
    {
        return $this->api->createPin($request, $credentials);
    }

    public function update(string $externalId, PublishRequest $request, AccountCredentials $credentials): PublishResult
    {
        return $this->api->updatePin($externalId, $request, $credentials);
    }

    /**
     * @param array<string, mixed> $options
     */
    private static function string(array $options, string $key): ?string
    {
        $value = $options[$key] ?? null;

        return \is_string($value) && '' !== trim($value) ? trim($value) : null;
    }
}
