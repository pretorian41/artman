<?php

declare(strict_types=1);

namespace App\Presentation\Admin;

use Symfony\Component\Translation\TranslatableMessage;
use Symfony\Contracts\Service\Attribute\Required;
use Symfony\Contracts\Translation\TranslatableInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Admin panel flash messages in the administrator's language.
 *
 * The EasyAdmin template renders flashes with |raw, while parameters (file names, API responses)
 * come from outside — so the text is translated and escaped here.
 *
 * @phpstan-require-extends \Symfony\Bundle\FrameworkBundle\Controller\AbstractController
 */
trait AdminFlashTrait
{
    private TranslatorInterface $translator;

    #[Required]
    public function setTranslator(TranslatorInterface $translator): void
    {
        $this->translator = $translator;
    }

    /**
     * @param 'success'|'warning'|'danger'|'info' $type
     * @param string|TranslatableInterface        $message    admin domain key or a ready TranslatableInterface
     * @param array<string, mixed>                $parameters
     */
    private function flash(string $type, string|TranslatableInterface $message, array $parameters = []): void
    {
        $this->addFlash($type, htmlspecialchars($this->trans($message, $parameters), \ENT_QUOTES | \ENT_SUBSTITUTE));
    }

    /**
     * @param array<string, mixed> $parameters
     */
    private function trans(string|TranslatableInterface $message, array $parameters = []): string
    {
        if (\is_string($message)) {
            $message = new TranslatableMessage($message, $parameters, 'admin');
        }

        return $message->trans($this->translator);
    }
}
