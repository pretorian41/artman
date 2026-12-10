<?php

declare(strict_types=1);

namespace Artman\SocialPublishing\Http;

/**
 * How a platform describes errors in API responses. Implemented by each integration.
 */
interface ApiErrorParserInterface
{
    /** Error text from the response body (ApiClient strips secrets from it). */
    public function message(int $status, mixed $data): ?string;

    /** The token is invalid/revoked — the account must be reconnected. */
    public function isAuthError(int $status, mixed $data): bool;

    /** Temporary error (rate limit, "still processing") — worth retrying later. */
    public function isTransient(int $status, mixed $data): bool;
}
