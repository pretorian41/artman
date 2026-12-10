<?php

declare(strict_types=1);

namespace Symfony\Component\DependencyInjection\Loader\Configurator;

use Artman\SocialPublishing\Integration\SocialIntegrationInterface;
use Artman\SocialPublishing\Security\SodiumTokenCipher;
use Artman\SocialPublishing\Service\PublicationQueue;

return static function (ContainerConfigurator $container): void {
    $services = $container->services()
        ->defaults()
            ->autowire()
            ->autoconfigure()
            ->private();

    $services->instanceof(SocialIntegrationInterface::class)->tag(SocialIntegrationInterface::TAG);

    $services->load('Artman\\SocialPublishing\\', '../src/')
        ->exclude([
            '../src/SocialPublishingBundle.php',
            '../src/Text.php',
            '../src/Entity/',
            '../src/Enum/',
            '../src/Exception/',
            '../src/Event/PublishableSubjectSaved.php',
            '../src/Http/',
            '../src/Integration/{AccountCredentials,PublicationDraft,PublishContext,PublishImage,PublishRequest,PublishResult}.php',
            '../src/Message/{PublishPublication,DispatchDuePublications,RecoverStuckPublications,RefreshSocialTokens}.php',
            '../src/OAuth/',
            '../src/Service/{ChannelSelection,SyncReport}.php',
            '../src/Subject/',
            '../src/Test/',
        ]);

    $services->set(SodiumTokenCipher::class)
        ->arg('$key', param('social_publishing.token_key'));

    $services->set(PublicationQueue::class)
        ->arg('$transportPattern', param('social_publishing.transport_pattern'));
};
