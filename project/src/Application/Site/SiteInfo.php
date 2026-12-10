<?php

declare(strict_types=1);

namespace App\Application\Site;

use Artman\SocialLinks\View\SocialLinkView;

/**
 * Site settings for rendering (templates, SEO, API).
 */
final readonly class SiteInfo
{
    /**
     * @param list<SocialLinkView> $socialLinks visible profile links, in order
     */
    public function __construct(
        public string $artistName,
        public ?string $tagline,
        /** Plain text of the "home" page body (meta descriptions, text-only API fields). */
        public ?string $homeIntro,
        /** Plain text of the "about" page body. */
        public ?string $aboutText,
        public ?string $contactEmail,
        public ?string $contactPhone,
        public ?string $location,
        public array $socialLinks,
        public ?string $defaultSeoDescription,
        /** Sanitized HTML of the same page bodies (content pages bundle). */
        public ?string $homeIntroHtml,
        public ?string $aboutHtml,
    ) {
    }
}
