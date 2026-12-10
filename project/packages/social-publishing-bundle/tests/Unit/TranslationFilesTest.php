<?php

declare(strict_types=1);

namespace Artman\SocialPublishing\Tests\Unit;

use Artman\SocialPublishing\Test\TranslationFilesTestCase;

final class TranslationFilesTest extends TranslationFilesTestCase
{
    protected static function translationsDir(): string
    {
        return \dirname(__DIR__, 2).'/translations';
    }
}
