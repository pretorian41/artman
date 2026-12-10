<?php

declare(strict_types=1);

namespace App\Domain\Catalog\Exception;

use Artman\TranslatableText\TranslatableExceptionTrait;
use Artman\TranslatableText\TranslatableText;
use Symfony\Contracts\Translation\TranslatableInterface;

/**
 * Violation of a catalog business rule. The message is safe to show to the administrator.
 */
final class CatalogException extends \DomainException implements TranslatableInterface
{
    use TranslatableExceptionTrait;

    public static function projectWithoutImagesCannotBePublished(): self
    {
        return new self(new TranslatableText('catalog.publish_without_images'));
    }

    public static function invalidStatusTransition(string $from, string $to): self
    {
        return new self(new TranslatableText('catalog.invalid_status_transition', ['from' => $from, 'to' => $to]));
    }

    public static function imageOrderMismatch(): self
    {
        return new self(new TranslatableText('catalog.image_order_mismatch'));
    }
}
