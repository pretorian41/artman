<?php

declare(strict_types=1);

namespace Artman\SocialPublishing\Security;

/**
 * Encryption of OAuth tokens before storing them in the database.
 */
interface TokenCipherInterface
{
    public function encrypt(#[\SensitiveParameter] string $plaintext): string;

    /**
     * @throws \RuntimeException if the key has changed or the data is corrupted
     */
    public function decrypt(string $ciphertext): string;
}
