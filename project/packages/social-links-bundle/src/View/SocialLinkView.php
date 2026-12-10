<?php

declare(strict_types=1);

namespace Artman\SocialLinks\View;

use Artman\SocialLinks\Entity\SocialLink;

/**
 * A visible link as templates and APIs see it.
 */
final readonly class SocialLinkView
{
    public function __construct(
        public string $platform,
        public string $url,
        public string $label,
        public string $iconPath,
    ) {
    }

    public static function fromEntity(SocialLink $link): self
    {
        $platform = $link->getEffectivePlatform();

        return new self($platform->value, $link->getUrl(), $link->getDisplayLabel(), $platform->iconPath());
    }
}
