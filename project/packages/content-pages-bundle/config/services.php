<?php

declare(strict_types=1);

namespace Symfony\Component\DependencyInjection\Loader\Configurator;

use Artman\ContentPages\Doctrine\DoctrinePageRepository;
use Artman\ContentPages\Repository\PageRepositoryInterface;
use Artman\ContentPages\Service\PageService;

return static function (ContainerConfigurator $container): void {
    $services = $container->services()
        ->defaults()
            ->autowire()
            ->autoconfigure()
            ->private();

    $services->load('Artman\\ContentPages\\', '../src/')
        ->exclude([
            '../src/ContentPagesBundle.php',
            '../src/Entity/',
            '../src/View/',
        ]);

    $services->alias(PageRepositoryInterface::class, DoctrinePageRepository::class);

    $services->set(PageService::class)
        ->arg('$locales', param('content_pages.locales'))
        ->arg('$fallbackLocale', param('content_pages.fallback_locale'))
        ->public();
};
