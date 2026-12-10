<?php

declare(strict_types=1);

namespace Artman\ContentPages\Twig;

use Artman\ContentPages\Html\RichTextSanitizer;
use Artman\ContentPages\Service\PageService;
use Artman\ContentPages\View\PageView;
use Symfony\Component\HttpFoundation\RequestStack;
use Twig\Attribute\AsTwigFilter;
use Twig\Attribute\AsTwigFunction;

/**
 *     {% set about = page('about') %}               {# PageView|null in the request locale #}
 *     {{ about.bodyHtml|raw }}                      {# already sanitized #}
 *     {{ some_html|rich_text }}                     {# sanitize arbitrary HTML with the same allowlist #}.
 */
final readonly class ContentPagesExtension
{
    public function __construct(
        private PageService $pages,
        private RichTextSanitizer $sanitizer,
        private RequestStack $requests,
    ) {
    }

    #[AsTwigFunction('page')]
    public function page(string $key, ?string $locale = null): ?PageView
    {
        $locale ??= $this->requests->getCurrentRequest()?->getLocale() ?? $this->pages->locales()[0];

        return $this->pages->view($key, $locale);
    }

    #[AsTwigFilter('rich_text', isSafe: ['html'])]
    public function richText(?string $html): string
    {
        return $this->sanitizer->sanitize($html) ?? '';
    }
}
