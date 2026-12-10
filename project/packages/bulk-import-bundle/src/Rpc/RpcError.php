<?php

declare(strict_types=1);

namespace Artman\BulkImport\Rpc;

/**
 * A JSON-RPC 2.0 error: standard codes (-32700…-32603) and application codes (-32000…-32099).
 */
final class RpcError extends \RuntimeException
{
    public const int PARSE_ERROR = -32700;
    public const int INVALID_REQUEST = -32600;
    public const int METHOD_NOT_FOUND = -32601;
    public const int INVALID_PARAMS = -32602;
    public const int INTERNAL_ERROR = -32603;
    public const int UNAUTHORIZED = -32001;
    public const int NOT_FOUND = -32004;

    /**
     * @param string               $messageKey translation key in the "bulk_import" domain
     * @param array<string, mixed> $parameters translation parameters
     * @param array<string, mixed> $data       machine-readable details (e.g. violations)
     */
    public function __construct(
        int $code,
        public readonly string $messageKey,
        public readonly array $parameters = [],
        public readonly ?array $data = null,
    ) {
        parent::__construct($messageKey, $code);
    }
}
