<?php

declare(strict_types=1);

namespace Artman\Instagram;

use Artman\SocialPublishing\Http\JsonApiErrorParser;

/**
 * Meta Graph API: {"error": {"message", "error_user_msg", "code", "is_transient"}}.
 */
final class MetaApiErrorParser extends JsonApiErrorParser
{
    /** 190 — invalid/expired token, 102 — session. */
    private const array AUTH_CODES = [190, 102];

    /** 1/2 — temporary, 4/17/32/613 — rate limit, 9007 — container not ready yet. */
    private const array TRANSIENT_CODES = [1, 2, 4, 17, 32, 613, 9007];

    public function message(int $status, mixed $data): ?string
    {
        $error = self::error($data);
        if (null === $error) {
            return parent::message($status, $data);
        }
        $text = \is_string($error['error_user_msg'] ?? null) ? $error['error_user_msg'] : ($error['message'] ?? null);

        return \is_string($text) ? $text.(isset($error['code']) && \is_scalar($error['code']) ? ' (code '.$error['code'].')' : '') : null;
    }

    public function isAuthError(int $status, mixed $data): bool
    {
        return parent::isAuthError($status, $data) || \in_array(self::error($data)['code'] ?? null, self::AUTH_CODES, true);
    }

    public function isTransient(int $status, mixed $data): bool
    {
        $error = self::error($data);

        return parent::isTransient($status, $data)
            || true === ($error['is_transient'] ?? false)
            || \in_array($error['code'] ?? null, self::TRANSIENT_CODES, true);
    }

    /**
     * @return ?array<mixed>
     */
    private static function error(mixed $data): ?array
    {
        return \is_array($data) && \is_array($data['error'] ?? null) ? $data['error'] : null;
    }
}
