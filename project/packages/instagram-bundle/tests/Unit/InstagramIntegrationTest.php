<?php

declare(strict_types=1);

namespace Artman\Instagram\Tests\Unit;

use Artman\Instagram\Hashtags;
use Artman\Instagram\InstagramConfig;
use Artman\Instagram\InstagramIntegration;
use Artman\Instagram\InstagramOAuthProvider;
use Artman\Instagram\InstagramPublisher;
use Artman\SocialPublishing\Exception\SocialException;
use Artman\SocialPublishing\Http\ApiClient;
use Artman\SocialPublishing\Subject\SubjectContent;
use Artman\SocialPublishing\Subject\SubjectImage;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\HttpClient\MockHttpClient;

final class InstagramIntegrationTest extends TestCase
{
    private const string SITE_URL = 'https://site.test';
    private const string WORK_URL = 'https://site.test/uk/works/sunset';
    private const string CDN_IMAGE_URL = 'https://cdn.test/%d.jpg';

    private InstagramIntegration $integration;

    protected function setUp(): void
    {
        $config = new InstagramConfig('app', 'secret');
        $api = new ApiClient(new MockHttpClient(), 'Instagram');
        $this->integration = new InstagramIntegration(new InstagramOAuthProvider($config, $api), new InstagramPublisher($config, $api, new MockClock()));
    }

    public function testEmptyOptionsTakeEverythingFromTheWork(): void
    {
        $drafts = $this->integration->drafts($this->content(), []);

        self::assertCount(1, $drafts);
        self::assertSame('', $drafts[0]->variant);
        self::assertSame(['portrait', 'square'], $drafts[0]->imageIds, 'Unsuitable "panorama" is skipped');
        self::assertSame("Захід сонця\n\nОлія, полотно\n\n#живопис #oil", $drafts[0]->payload['caption']);
    }

    public function testCoverGoesFirstAndCustomTextsAreUsed(): void
    {
        $draft = $this->integration->drafts($this->content(), [
            'images' => ['portrait', 'square'],
            'cover' => 'square',
            'caption' => 'Нова робота',
            'hashtags' => 'акрил, #акрил art',
        ])[0];

        self::assertSame(['square', 'portrait'], $draft->imageIds);
        self::assertSame("Нова робота\n\n#акрил #art", $draft->payload['caption']);
    }

    public function testRejectsUnsupportedAspectRatio(): void
    {
        $this->expectException(SocialException::class);
        $this->expectExceptionMessage('content.bad_ratio');

        $this->integration->drafts($this->content(), ['images' => ['panorama']]);
    }

    public function testRejectsTooManyHashtags(): void
    {
        $tags = implode(' ', array_map(static fn (int $i): string => 'tag'.$i, range(1, 31)));

        $this->expectExceptionMessage('content.too_many_hashtags');
        $this->integration->drafts($this->content(), ['hashtags' => $tags]);
    }

    public function testRejectsTooLongCaption(): void
    {
        $this->expectExceptionMessage('content.caption_too_long');
        $this->integration->drafts($this->content(), ['caption' => str_repeat('я', 2200)]);
    }

    public function testRejectsMoreThanTenImages(): void
    {
        $images = array_map(static fn (int $i): SubjectImage => new SubjectImage('i'.$i, $i.'.jpg', 1000, 1000, null), range(1, 11));

        $this->expectExceptionMessage('content.too_many_images');
        $this->integration->drafts(new SubjectContent('T', '', [], self::SITE_URL, $images), ['images' => array_map(static fn (SubjectImage $i): string => $i->id, $images)]);
    }

    public function testWithoutSuitablePhotosNothingCanBePublished(): void
    {
        $this->expectExceptionMessage('content.no_images');
        $this->integration->drafts(new SubjectContent('T', '', [], self::SITE_URL, [new SubjectImage('p', 'p.jpg', 3000, 1000, null)]), []);
    }

    public function testDeletedPhotoIsDroppedFromSelection(): void
    {
        self::assertSame(['square'], $this->integration->drafts($this->content(), ['images' => ['gone', 'square']])[0]->imageIds);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function hashtags(): iterable
    {
        yield 'mixed separators and duplicates' => ['акрил, #живопис  art #Акрил', '#акрил #живопис #art'];
        yield 'punctuation stripped' => ['#hello-world! ok', '#helloworld #ok'];
        yield 'empty' => ['  , # ', ''];
    }

    #[DataProvider('hashtags')]
    public function testHashtagNormalization(string $input, string $expected): void
    {
        self::assertSame($expected, Hashtags::normalize($input));
    }

    private function content(): SubjectContent
    {
        return new SubjectContent('Захід сонця', 'Олія, полотно', ['живопис', 'oil'], self::WORK_URL, [
            new SubjectImage('portrait', 'portrait.jpg', 1080, 1350, \sprintf(self::CDN_IMAGE_URL, 1)),
            new SubjectImage('panorama', 'panorama.jpg', 3000, 1000, \sprintf(self::CDN_IMAGE_URL, 2)),
            new SubjectImage('square', 'square.jpg', 1080, 1080, \sprintf(self::CDN_IMAGE_URL, 3)),
        ]);
    }
}
