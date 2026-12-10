<?php

declare(strict_types=1);

namespace Artman\ContentPages\View;

/**
 * A page as one locale shows it. Title, lead and body fall back to the fallback locale; SEO texts never do
 * (a title in another language is worse for search than the template's own default).
 */
final readonly class PageView
{
    public function __construct(
        public string $key,
        public string $locale,
        public ?string $title,
        public ?string $lead,
        /** Sanitized HTML, safe to print raw. */
        public ?string $bodyHtml,
        public ?string $bodyText,
        public ?string $seoTitle,
        public ?string $seoDescription,
        public \DateTimeImmutable $updatedAt,
    ) {
    }

    public function hasContent(): bool
    {
        return null !== $this->title || null !== $this->lead || null !== $this->bodyHtml;
    }
}
