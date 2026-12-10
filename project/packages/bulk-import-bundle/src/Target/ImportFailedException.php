<?php

declare(strict_types=1);

namespace Artman\BulkImport\Target;

use Artman\TranslatableText\TranslatableExceptionTrait;
use Symfony\Contracts\Translation\TranslatableInterface;

/**
 * The import cannot be completed (missing file, unsupported or broken photo). The text is shown to the administrator
 * and returned by works.importStatus; resubmitting the request with the same externalId retries it.
 */
final class ImportFailedException extends \RuntimeException implements TranslatableInterface
{
    use TranslatableExceptionTrait;
}
