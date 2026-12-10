<?php

declare(strict_types=1);

namespace Artman\Pinterest\Tests\Unit;

use Artman\Pinterest\PinterestApi;
use Artman\Pinterest\PinterestConfig;
use Artman\Pinterest\PinterestIntegration;
use Artman\Pinterest\PinterestOAuthProvider;
use Artman\SocialPublishing\Exception\SocialException;
use Artman\SocialPublishing\Http\ApiClient;
use Artman\SocialPublishing\Integration\PublicationDraft;
use Artman\SocialPublishing\Integration\UpdatableIntegrationInterface;
use Artman\SocialPublishing\Subject\SubjectContent;
use Artman\SocialPublishing\Subject\SubjectImage;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;

final class PinterestIntegrationTest extends TestCase
{
    private const string SITE_URL = 'https://site.test';
    private const string WORK_URL = 'https://site.test/uk/works/sunflowers';
    private const string CDN_IMAGE_URL = 'https://cdn.test/%s.jpg';

    private PinterestIntegration $integration;

    protected function setUp(): void
    {
        $config = new PinterestConfig('app', 'secret');
        $api = new ApiClient(new MockHttpClient(), 'Pinterest');
        $this->integration = new PinterestIntegration(new PinterestOAuthProvider($config, $api), new PinterestApi($config, $api));
    }

    public function testOnePinPerSelectedPhotoWithTextsFromTheWork(): void
    {
        $drafts = $this->integration->drafts($this->content(), ['board' => '555::Живопис', 'images' => ['a', 'b']]);

        self::assertSame(['a', 'b'], array_map(static fn (PublicationDraft $d): string => $d->variant, $drafts));
        self::assertSame(['b'], $drafts[1]->imageIds);
        self::assertSame(['board_id' => '555', 'board_name' => 'Живопис', 'title' => 'Соняшники', 'description' => 'Олія, полотно'], $drafts[0]->payload);
    }

    public function testWithoutSelectedPhotosOnlyTheCoverIsPinned(): void
    {
        $drafts = $this->integration->drafts($this->content(), ['board' => '555::Живопис', 'title' => 'Свій заголовок']);

        self::assertCount(1, $drafts);
        self::assertSame('a', $drafts[0]->variant);
        self::assertSame('Свій заголовок', $drafts[0]->payload['title']);
    }

    public function testLongWorkTitleIsShortenedForPin(): void
    {
        $content = new SubjectContent(str_repeat('я', 150), '', [], self::SITE_URL, [new SubjectImage('a', 'a.jpg', 1000, 1500, null)]);

        self::assertSame(100, mb_strlen($this->integration->drafts($content, ['board' => '1::B'])[0]->payload['title']));
    }

    public function testRequiresBoard(): void
    {
        $this->expectException(SocialException::class);
        $this->expectExceptionMessage('content.no_board');

        $this->integration->drafts($this->content(), []);
    }

    public function testRejectsTooLongCustomTexts(): void
    {
        try {
            $this->integration->drafts($this->content(), ['board' => '1::B', 'title' => str_repeat('x', 101)]);
            self::fail('Expected exception');
        } catch (SocialException $e) {
            self::assertSame('content.title_length', $e->text->id);
        }

        $this->expectExceptionMessage('content.description_too_long');
        $this->integration->drafts($this->content(), ['board' => '1::B', 'description' => str_repeat('x', 801)]);
    }

    public function testDeletedPhotoIsDroppedFromSelection(): void
    {
        $drafts = $this->integration->drafts($this->content(), ['board' => '1::B', 'images' => ['gone', 'b']]);

        self::assertSame(['b'], array_map(static fn (PublicationDraft $d): string => $d->variant, $drafts));
    }

    public function testPublishedPinsAreEditable(): void
    {
        self::assertInstanceOf(UpdatableIntegrationInterface::class, $this->integration);
    }

    private function content(): SubjectContent
    {
        return new SubjectContent('Соняшники', 'Олія, полотно', ['олія'], self::WORK_URL, [
            new SubjectImage('a', 'a.jpg', 1000, 1500, \sprintf(self::CDN_IMAGE_URL, 'a')),
            new SubjectImage('b', 'b.jpg', 1500, 1000, \sprintf(self::CDN_IMAGE_URL, 'b')),
        ]);
    }
}
