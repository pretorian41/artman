<?php

declare(strict_types=1);

namespace Artman\BulkImport\Service;

/**
 * The import request is invalid; violations are already translated (field path => messages).
 */
final class InvalidImportRequestException extends \InvalidArgumentException
{
    /**
     * @param array<string, list<string>> $violations
     */
    public function __construct(
        public readonly array $violations,
    ) {
        parent::__construct('Invalid import request: '.implode(', ', array_keys($violations)));
    }
}
