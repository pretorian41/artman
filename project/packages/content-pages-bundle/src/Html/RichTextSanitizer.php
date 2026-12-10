<?php

declare(strict_types=1);

namespace Artman\ContentPages\Html;

use Symfony\Component\HtmlSanitizer\HtmlSanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerInterface;

/**
 * The only HTML a page body may contain: what the editor toolbar produces (paragraphs, H2/H3, bold/italic/strike,
 * lists, quotes, links, line breaks, rules). Everything else — scripts, styles, classes, images, pasted Word
 * markup — is dropped, so a body is safe to print raw.
 */
final class RichTextSanitizer
{
    private const array ELEMENTS = ['p', 'h2', 'h3', 'strong', 'b', 'em', 'i', 's', 'ul', 'ol', 'li', 'blockquote', 'br', 'hr'];

    private readonly HtmlSanitizerInterface $sanitizer;

    public function __construct()
    {
        $config = new HtmlSanitizerConfig()
            ->allowLinkSchemes(['http', 'https', 'mailto', 'tel'])
            ->allowRelativeLinks()
            ->allowElement('a', ['href', 'title'])
            ->forceAttribute('a', 'rel', 'noopener')
            ->dropElement('script')
            ->dropElement('style')
            ->withMaxInputLength(200_000);
        foreach (self::ELEMENTS as $element) {
            $config = $config->allowElement($element);
        }

        $this->sanitizer = new HtmlSanitizer($config);
    }

    public function sanitize(?string $html): ?string
    {
        if (null === $html) {
            return null;
        }

        // Pasted documents often start at H1; the page already has its title as H1.
        $html = preg_replace(['#<(/?)h1\b#i', '#<(/?)h[4-6]\b#i'], ['<$1h2', '<$1h3'], $html) ?? $html;
        $clean = trim($this->sanitizer->sanitize($html));

        return '' === trim(strip_tags($clean)) ? null : $clean;
    }

    /**
     * Plain text for meta descriptions and text-only API fields: blocks separated by blank lines, line breaks kept.
     */
    public function toPlainText(?string $html): ?string
    {
        if (null === $html) {
            return null;
        }

        // Blocks are separated by a blank line, line breaks and list items by a newline: the inverse of fromPlainText().
        $text = preg_replace(['#</(p|h2|h3|ul|ol|blockquote)>|<hr\s*/?>#i', '#</li>|<br\s*/?>#i'], ["$0\n\n", "$0\n"], $html) ?? $html;
        $text = html_entity_decode(strip_tags($text), \ENT_QUOTES | \ENT_HTML5, 'UTF-8');
        $text = trim(preg_replace(["/[ \t]+\n/", "/\n{3,}/"], ["\n", "\n\n"], $text) ?? $text);

        return '' === $text ? null : $text;
    }

    /**
     * Plain text (blank line between paragraphs, single newline = line break) as HTML: migrating old text fields.
     */
    public static function fromPlainText(?string $text): ?string
    {
        $text = null === $text ? '' : trim(str_replace("\r\n", "\n", $text));
        if ('' === $text) {
            return null;
        }

        $paragraphs = preg_split("/\n\s*\n/", $text) ?: [];

        return implode('', array_map(
            static fn (string $p): string => '<p>'.str_replace("\n", '<br>', htmlspecialchars(trim($p), \ENT_QUOTES | \ENT_HTML5, 'UTF-8')).'</p>',
            $paragraphs,
        ));
    }
}
