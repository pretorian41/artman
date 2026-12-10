<?php

declare(strict_types=1);

namespace Artman\SocialPublishing\Security;

/**
 * XSalsa20-Poly1305 (libsodium secretbox). The key is social_publishing.token_key (base64, 32 bytes),
 * stored only in the server environment; without it a database dump does not reveal the tokens.
 *
 * Format: "v1:" . base64(nonce . ciphertext).
 */
final readonly class SodiumTokenCipher implements TokenCipherInterface
{
    private const string PREFIX = 'v1:';

    public function __construct(
        #[\SensitiveParameter]
        private string $key,
    ) {
    }

    public function encrypt(#[\SensitiveParameter] string $plaintext): string
    {
        $nonce = random_bytes(\SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);

        return self::PREFIX.base64_encode($nonce.sodium_crypto_secretbox($plaintext, $nonce, $this->binaryKey()));
    }

    public function decrypt(string $ciphertext): string
    {
        if (!str_starts_with($ciphertext, self::PREFIX)) {
            throw new \RuntimeException('Unsupported token format.');
        }

        $raw = base64_decode(substr($ciphertext, \strlen(self::PREFIX)), true);
        if (false === $raw || \strlen($raw) <= \SODIUM_CRYPTO_SECRETBOX_NONCEBYTES) {
            throw new \RuntimeException('Corrupted token.');
        }

        $plaintext = sodium_crypto_secretbox_open(
            substr($raw, \SODIUM_CRYPTO_SECRETBOX_NONCEBYTES),
            substr($raw, 0, \SODIUM_CRYPTO_SECRETBOX_NONCEBYTES),
            $this->binaryKey(),
        );
        if (false === $plaintext) {
            throw new \RuntimeException('Token cannot be decrypted (token key changed?).');
        }

        return $plaintext;
    }

    private function binaryKey(): string
    {
        $key = base64_decode($this->key, true);
        if (false === $key || \SODIUM_CRYPTO_SECRETBOX_KEYBYTES !== \strlen($key)) {
            throw new \RuntimeException('social_publishing.token_key must be 32 random bytes, base64-encoded (openssl rand -base64 32).');
        }

        return $key;
    }
}
