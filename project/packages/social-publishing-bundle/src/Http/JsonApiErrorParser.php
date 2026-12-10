<?php

declare(strict_types=1);

namespace Artman\SocialPublishing\Http;

/**
 * Common JSON errors: {"message": …}, OAuth {"error": …, "error_description": …};
 * 401 — authorization, 429 — rate limit.
 */
class JsonApiErrorParser implements ApiErrorParserInterface
{
    public function message(int $status, mixed $data): ?string
    {
        if (!\is_array($data)) {
            return null;
        }
        foreach (['message', 'error_description', 'error'] as $key) {
            if (\is_string($data[$key] ?? null)) {
                return $data[$key];
            }
        }

        return null;
    }

    public function isAuthError(int $status, mixed $data): bool
    {
        return 401 === $status;
    }

    public function isTransient(int $status, mixed $data): bool
    {
        return 429 === $status;
    }
}
