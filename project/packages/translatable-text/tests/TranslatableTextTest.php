<?php

declare(strict_types=1);

namespace Artman\TranslatableText\Tests;

use Artman\TranslatableText\TranslatableText;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Translation\Formatter\MessageFormatter;
use Symfony\Component\Translation\Loader\ArrayLoader;
use Symfony\Component\Translation\Translator;

final class TranslatableTextTest extends TestCase
{
    public function testNestedTextIsTranslatedInTheSameLocale(): void
    {
        $text = new TranslatableText('outer', ['error' => new TranslatableText('inner', ['code' => 7]), 'platform' => 'Pinterest']);

        self::assertSame('Pinterest: Помилка 7. Спробуйте ще.', $text->trans($this->translator(), 'uk'));
        self::assertSame('Pinterest: Error 7. Try again.', $text->trans($this->translator(), 'en'));
    }

    public function testUnknownIdIsShownAsIs(): void
    {
        // This is how errors saved before translations existed are displayed.
        self::assertSame('Старий текст помилки.', new TranslatableText('Старий текст помилки.')->trans($this->translator(), 'en'));
    }

    public function testArrayRoundTripKeepsNestedTexts(): void
    {
        $text = new TranslatableText('outer', ['error' => new TranslatableText('inner', ['code' => 7], 'other'), 'flag' => true, 'none' => null]);

        $restored = TranslatableText::fromArray(json_decode(json_encode($text->toArray(), \JSON_THROW_ON_ERROR), true, flags: \JSON_THROW_ON_ERROR));

        self::assertEquals($text, $restored);
    }

    public function testLongParametersAreTruncatedAndStringFormIsForLogs(): void
    {
        $text = new TranslatableText('social.api.response', ['message' => str_repeat('я', 1500)]);

        self::assertSame(1000, mb_strlen((string) $text->parameters['message']));
        self::assertStringStartsWith('social.api.response {"message":"яя', (string) $text);
        self::assertSame('plain.key', (string) new TranslatableText('plain.key'));
    }

    private function translator(): Translator
    {
        $translator = new Translator('uk', new MessageFormatter());
        $translator->addLoader('array', new ArrayLoader());
        $translator->addResource('array', ['outer' => '{platform}: {error} Спробуйте ще.', 'inner' => 'Помилка {code}.'], 'uk', 'errors+intl-icu');
        $translator->addResource('array', ['outer' => '{platform}: {error} Try again.', 'inner' => 'Error {code}.'], 'en', 'errors+intl-icu');

        return $translator;
    }
}
