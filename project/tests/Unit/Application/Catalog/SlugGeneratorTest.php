<?php

declare(strict_types=1);

namespace App\Tests\Unit\Application\Catalog;

use App\Application\Catalog\SlugGenerator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class SlugGeneratorTest extends TestCase
{
    /**
     * @return iterable<array{string, string}>
     */
    public static function texts(): iterable
    {
        yield ['Живопис', 'zhyvopys'];
        yield ['Волонтерські роботи', 'volonterski-roboty'];
        yield ['Ґанок їжака', 'ganok-izhaka'];
        yield ["Пам'ять та м’ята", 'pamyat-ta-myata'];
        yield ['  Акварель & Акрил!  ', 'akvarel-akryl'];
        yield ['Logo 2026', 'logo-2026'];
    }

    #[DataProvider('texts')]
    public function testSlugify(string $text, string $expected): void
    {
        self::assertSame($expected, new SlugGenerator()->slugify($text));
    }

    public function testSlugIsLimitedAndHasNoTrailingDash(): void
    {
        $slug = new SlugGenerator()->slugify(str_repeat('довга назва ', 30));

        self::assertLessThanOrEqual(120, \strlen($slug));
        self::assertStringEndsNotWith('-', $slug);
    }

    public function testUniqueAppendsSuffix(): void
    {
        $taken = ['zhyvopys', 'zhyvopys-2'];

        $slug = new SlugGenerator()->unique('Живопис', static fn (string $s): bool => \in_array($s, $taken, true));

        self::assertSame('zhyvopys-3', $slug);
    }

    public function testUniqueUsesFallbackForUntransliterableText(): void
    {
        self::assertSame('project', new SlugGenerator()->unique('!!!', static fn (): bool => false, 'project'));
    }
}
