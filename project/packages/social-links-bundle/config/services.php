<?php

declare(strict_types=1);

namespace Symfony\Component\DependencyInjection\Loader\Configurator;

use Artman\SocialLinks\Doctrine\DoctrineSocialLinkRepository;
use Artman\SocialLinks\Repository\SocialLinkRepositoryInterface;
use Artman\SocialLinks\Service\SocialLinkService;

return static function (ContainerConfigurator $container): void {
    $services = $container->services()
        ->defaults()
            ->autowire()
            ->autoconfigure()
            ->private();

    $services->load('Artman\\SocialLinks\\', '../src/')
        ->exclude([
            '../src/SocialLinksBundle.php',
            '../src/Entity/',
            '../src/Platform/',
            '../src/View/',
        ]);

    $services->alias(SocialLinkRepositoryInterface::class, DoctrineSocialLinkRepository::class);
    $services->set(SocialLinkService::class)->public();
};
