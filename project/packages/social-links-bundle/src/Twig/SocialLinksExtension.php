<?php

declare(strict_types=1);

namespace Artman\SocialLinks\Twig;

use Artman\SocialLinks\Platform\SocialIcons;
use Artman\SocialLinks\Service\SocialLinkService;
use Artman\SocialLinks\View\SocialLinkView;
use Twig\Attribute\AsTwigFunction;

/**
 *     {% for link in social_links() %}
 *         <a href="{{ link.url }}" rel="me noopener">{{ social_icon(link) }} {{ link.label }}</a>
 *     {% endfor %}.
 */
final readonly class SocialLinksExtension
{
    public function __construct(
        private SocialLinkService $links,
    ) {
    }

    /**
     * @return list<SocialLinkView>
     */
    #[AsTwigFunction('social_links')]
    public function socialLinks(): array
    {
        return $this->links->visible();
    }

    /**
     * Inline SVG icon (currentColor, decorative) of a link or a platform value.
     */
    #[AsTwigFunction('social_icon', isSafe: ['html'])]
    public function icon(SocialLinkView|string $link, string $class = 'social-icon'): string
    {
        $path = $link instanceof SocialLinkView ? $link->iconPath : SocialIcons::path($link);

        return \sprintf(
            '<svg class="%s" viewBox="0 0 24 24" width="24" height="24" fill="currentColor" aria-hidden="true" focusable="false"><path d="%s"/></svg>',
            htmlspecialchars($class, \ENT_QUOTES),
            htmlspecialchars($path, \ENT_QUOTES),
        );
    }
}
