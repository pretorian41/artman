<?php

declare(strict_types=1);

namespace Artman\ContentPages\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;

/**
 * A textarea upgraded to the TipTap editor by the "rich-text" Stimulus controller (assets/controllers/rich_text_controller.js;
 * see the README for registering it). Without JS it stays a textarea with the HTML. Sanitize the value before saving it.
 *
 * @extends AbstractType<string|null>
 */
final class RichTextType extends AbstractType
{
    public function getParent(): string
    {
        return TextareaType::class;
    }

    public function getBlockPrefix(): string
    {
        return 'content_pages_rich_text';
    }
}
