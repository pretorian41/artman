<?php

declare(strict_types=1);

namespace Artman\Instagram;

use Artman\Instagram\Form\InstagramOptionsType;
use Artman\SocialPublishing\Exception\SocialException;
use Artman\SocialPublishing\Integration\AccountCredentials;
use Artman\SocialPublishing\Integration\PublicationDraft;
use Artman\SocialPublishing\Integration\PublishContext;
use Artman\SocialPublishing\Integration\PublishRequest;
use Artman\SocialPublishing\Integration\PublishResult;
use Artman\SocialPublishing\Integration\SocialIntegrationInterface;
use Artman\SocialPublishing\OAuth\OAuthProviderInterface;
use Artman\SocialPublishing\Subject\SubjectContent;
use Artman\SocialPublishing\Subject\SubjectImage;

/**
 * One post per entity: 1 photo — a regular post, 2–10 — a carousel.
 *
 * The Content Publishing API does not allow editing a published post, so the integration does not implement
 * UpdatableIntegrationInterface: after the entity changes, the publication is marked as outdated.
 */
final readonly class InstagramIntegration implements SocialIntegrationInterface
{
    public const string KEY = 'instagram';

    public const int MAX_IMAGES = 10;
    public const int MAX_CAPTION = 2200;
    public const int MAX_HASHTAGS = 30;
    /** Instagram accepts aspect ratios from 4:5 to 1.91:1. */
    public const float MIN_RATIO = 0.8;
    public const float MAX_RATIO = 1.91;

    public function __construct(
        private InstagramOAuthProvider $oauth,
        private InstagramPublisher $publisher,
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
        return 'fa-brands fa-instagram';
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
        return InstagramOptionsType::class;
    }

    public static function isRatioSupported(SubjectImage $image): bool
    {
        $ratio = $image->ratio();

        return $ratio >= self::MIN_RATIO - 0.005 && $ratio <= self::MAX_RATIO + 0.005;
    }

    /** Default caption (empty form field): the entity's title and description. */
    public static function defaultCaption(SubjectContent $content): string
    {
        return trim($content->title."\n\n".$content->description);
    }

    /** Default hashtags: the entity's tags. */
    public static function defaultHashtags(SubjectContent $content): string
    {
        return Hashtags::normalize(implode(' ', $content->tags));
    }

    /**
     * Options: images (IDs; empty — all eligible photos; deleted photos are ignored), cover (cover ID),
     * caption, hashtags (empty — taken from the entity).
     */
    public function drafts(SubjectContent $content, array $options): array
    {
        $imageIds = $this->imageIds($content, $options);

        $caption = self::string($options, 'caption') ?? self::defaultCaption($content);
        $hashtagsInput = self::string($options, 'hashtags');
        $hashtags = null === $hashtagsInput ? self::defaultHashtags($content) : Hashtags::normalize($hashtagsInput);

        $tagCount = Hashtags::count($hashtags);
        if ($tagCount > self::MAX_HASHTAGS) {
            throw SocialException::invalidContent(Text::instagram('content.too_many_hashtags', ['max' => self::MAX_HASHTAGS, 'count' => $tagCount]));
        }
        $fullCaption = trim($caption."\n\n".$hashtags);
        if (mb_strlen($fullCaption) > self::MAX_CAPTION) {
            throw SocialException::invalidContent(Text::instagram('content.caption_too_long', ['max' => self::MAX_CAPTION]));
        }

        return [new PublicationDraft('', $imageIds, ['caption' => $fullCaption])];
    }

    public function publish(PublishRequest $request, AccountCredentials $credentials, PublishContext $context): PublishResult
    {
        return $this->publisher->publish($request, $credentials, $context);
    }

    /**
     * @param array<string, mixed> $options
     *
     * @return non-empty-list<string>
     */
    private function imageIds(SubjectContent $content, array $options): array
    {
        // Photos later removed from the entity simply drop out of the selection.
        $selected = array_values(array_filter(
            \is_array($options['images'] ?? null) ? $options['images'] : [],
            static fn (mixed $id): bool => \is_string($id) && null !== $content->image($id),
        ));

        if ([] === $selected) {
            // Nothing selected — all eligible photos in gallery order (up to 10).
            $eligible = array_values(array_filter($content->images, self::isRatioSupported(...)));
            if ([] === $eligible) {
                throw SocialException::invalidContent(Text::instagram('content.no_images'));
            }
            $selected = array_map(static fn (SubjectImage $image): string => $image->id, \array_slice($eligible, 0, self::MAX_IMAGES));
        }

        $cover = self::string($options, 'cover');
        if (null !== $cover && \in_array($cover, $selected, true)) {
            $selected = [$cover, ...array_values(array_diff($selected, [$cover]))];
        }
        $selected = array_values(array_unique($selected));

        if (\count($selected) > self::MAX_IMAGES) {
            throw SocialException::invalidContent(Text::instagram('content.too_many_images', ['max' => self::MAX_IMAGES]));
        }
        foreach ($selected as $id) {
            $image = $content->image($id);
            if (null === $image || !self::isRatioSupported($image)) {
                throw SocialException::invalidContent(Text::instagram('content.bad_ratio', ['file' => $image?->filename, 'width' => $image?->width, 'height' => $image?->height]));
            }
        }

        return $selected;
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
