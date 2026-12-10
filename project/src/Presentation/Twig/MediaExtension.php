<?php

declare(strict_types=1);

namespace App\Presentation\Twig;

use App\Application\Media\MediaUrlGeneratorInterface;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

final class MediaExtension extends AbstractExtension
{
    public function __construct(
        private readonly MediaUrlGeneratorInterface $urlGenerator,
    ) {
    }

    public function getFunctions(): array
    {
        return [
            new TwigFunction('media_url', $this->mediaUrl(...)),
        ];
    }

    public function mediaUrl(?string $path): ?string
    {
        return null === $path ? null : $this->urlGenerator->publicUrl($path);
    }
}
