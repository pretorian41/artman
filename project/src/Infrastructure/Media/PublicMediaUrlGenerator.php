<?php

declare(strict_types=1);

namespace App\Infrastructure\Media;

use App\Application\Media\MediaStorageInterface;
use App\Application\Media\MediaUrlGeneratorInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Files are served by Caddy at /media/{optimized|thumbnails}/… (see devops/docker/caddy/Caddyfile).
 */
final readonly class PublicMediaUrlGenerator implements MediaUrlGeneratorInterface
{
    public function __construct(
        #[Autowire('%env(DEFAULT_URI)%')]
        private string $baseUri,
    ) {
    }

    public function publicUrl(string $path): string
    {
        if (!str_starts_with($path, MediaStorageInterface::OPTIMIZED.'/') && !str_starts_with($path, MediaStorageInterface::THUMBNAILS.'/')) {
            throw new \InvalidArgumentException('Only derived images have public URLs.');
        }

        $segments = array_map(rawurlencode(...), explode('/', $path));

        return rtrim($this->baseUri, '/').'/media/'.implode('/', $segments);
    }
}
