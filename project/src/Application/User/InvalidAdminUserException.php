<?php

declare(strict_types=1);

namespace App\Application\User;

use Artman\TranslatableText\TranslatableExceptionTrait;
use Symfony\Contracts\Translation\TranslatableInterface;

/**
 * Invalid administrator data (email, password).
 */
final class InvalidAdminUserException extends \InvalidArgumentException implements TranslatableInterface
{
    use TranslatableExceptionTrait;
}
