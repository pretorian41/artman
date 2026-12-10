<?php

declare(strict_types=1);

namespace Artman\TranslatableText;

use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * An exception whose message is shown to a person (in the admin): the text is a TranslatableText,
 * getMessage() is the key and parameters for logs.
 *
 * @phpstan-require-implements \Symfony\Contracts\Translation\TranslatableInterface
 *
 * @phpstan-require-extends \Exception
 */
trait TranslatableExceptionTrait
{
    public readonly TranslatableText $text;

    public function __construct(TranslatableText $text, ?\Throwable $previous = null)
    {
        parent::__construct((string) $text, 0, $previous);
        $this->text = $text;
    }

    public function trans(TranslatorInterface $translator, ?string $locale = null): string
    {
        return $this->text->trans($translator, $locale);
    }
}
