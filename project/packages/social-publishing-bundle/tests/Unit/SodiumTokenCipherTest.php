<?php

declare(strict_types=1);

namespace Artman\SocialPublishing\Tests\Unit;

use Artman\SocialPublishing\Security\SodiumTokenCipher;
use PHPUnit\Framework\TestCase;

final class SodiumTokenCipherTest extends TestCase
{
    public function testRoundTripWithRandomNonce(): void
    {
        $cipher = new SodiumTokenCipher(base64_encode(random_bytes(32)));

        $a = $cipher->encrypt('IGQVJ-secret-token');
        $b = $cipher->encrypt('IGQVJ-secret-token');

        self::assertStringStartsWith('v1:', $a);
        self::assertStringNotContainsString('secret', $a);
        self::assertNotSame($a, $b);
        self::assertSame('IGQVJ-secret-token', $cipher->decrypt($a));
    }

    public function testWrongKeyCannotDecrypt(): void
    {
        $encrypted = new SodiumTokenCipher(base64_encode(random_bytes(32)))->encrypt('token');

        $this->expectException(\RuntimeException::class);
        new SodiumTokenCipher(base64_encode(random_bytes(32)))->decrypt($encrypted);
    }

    public function testRejectsInvalidKey(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('token_key');

        new SodiumTokenCipher('')->encrypt('token');
    }
}
