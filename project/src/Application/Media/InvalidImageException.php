<?php

declare(strict_types=1);

namespace App\Application\Media;

use Artman\TranslatableText\TranslatableExceptionTrait;
use Symfony\Contracts\Translation\TranslatableInterface;

/**
 * The file was rejected during upload. The message is safe to show to the user.
 */
final class InvalidImageException extends \RuntimeException implements TranslatableInterface
{
    use TranslatableExceptionTrait;
}
