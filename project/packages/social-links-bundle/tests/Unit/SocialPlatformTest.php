<?php

declare(strict_types=1);

namespace Artman\SocialLinks\Tests\Unit;

use Artman\SocialLinks\Platform\SocialIcons;
use Artman\SocialLinks\Platform\SocialPlatform;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class SocialPlatformTest extends TestCase
{
    /**
     * @return iterable<string, array{string, SocialPlatform}>
     */
    public static function urls(): iterable
    {
        yield 'instagram' => ['https://www.instagram.com/artist/', SocialPlatform::Instagram];
        yield 'pinterest locale' => ['https://uk.pinterest.com/artist/', SocialPlatform::Pinterest];
        yield 'pinterest short' => ['https://pin.it/abc', SocialPlatform::Pinterest];
        yield 'twitter is x' => ['https://twitter.com/artist', SocialPlatform::X];
        yield 'youtube short' => ['https://youtu.be/xyz', SocialPlatform::YouTube];
        yield 'telegram' => ['https://t.me/artist', SocialPlatform::Telegram];
        yield 'behance upper case' => ['HTTPS://WWW.BEHANCE.NET/artist', SocialPlatform::Behance];
        yield 'substack subdomain' => ['https://artist.substack.com', SocialPlatform::Substack];
        yield 'mastodon is a website' => ['https://mastodon.social/@artist', SocialPlatform::Website];
        yield 'look-alike host' => ['https://notinstagram.com/artist', SocialPlatform::Website];
        yield 'garbage' => ['not a url', SocialPlatform::Website];
    }

    #[DataProvider('urls')]
    public function testDetect(string $url, SocialPlatform $expected): void
    {
        self::assertSame($expected, SocialPlatform::detect($url));
    }

    public function testAccepts(): void
    {
        self::assertTrue(SocialPlatform::Instagram->accepts('https://instagram.com/a'));
        self::assertFalse(SocialPlatform::Instagram->accepts('https://facebook.com/a'));
        self::assertTrue(SocialPlatform::Mastodon->accepts('https://mastodon.social/@a'), 'any instance');
        self::assertTrue(SocialPlatform::Website->accepts('https://example.com'));
    }

    public function testEveryBrandHasLabelAndOwnIcon(): void
    {
        foreach (SocialPlatform::cases() as $platform) {
            if (SocialPlatform::Website === $platform) {
                self::assertNull($platform->label());
                self::assertSame(SocialIcons::LINK, $platform->iconPath());
                continue;
            }
            self::assertNotNull($platform->label(), $platform->value);
            self::assertNotSame(SocialIcons::LINK, $platform->iconPath(), $platform->value.' has a brand icon');
            self::assertMatchesRegularExpression('/^M[0-9.\-a-zA-Z ,]+$/', $platform->iconPath());
        }
    }
}
