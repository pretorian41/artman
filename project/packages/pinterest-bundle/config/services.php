<?php

declare(strict_types=1);

namespace Symfony\Component\DependencyInjection\Loader\Configurator;

use Artman\Pinterest\Form\PinterestOptionsType;
use Artman\Pinterest\PinterestApi;
use Artman\Pinterest\PinterestBoards;
use Artman\Pinterest\PinterestConfig;
use Artman\Pinterest\PinterestIntegration;
use Artman\Pinterest\PinterestOAuthProvider;
use Artman\SocialPublishing\Http\ApiClient;
use Artman\SocialPublishing\Integration\SocialIntegrationInterface;
use Artman\SocialPublishing\Service\SocialAccountService;

return static function (ContainerConfigurator $container): void {
    $services = $container->services()->defaults()->private();

    $services->set('pinterest.config', PinterestConfig::class)
        ->args([param('pinterest.app_id'), param('pinterest.app_secret'), param('pinterest.api_base')]);

    $services->set('pinterest.api_client', ApiClient::class)
        ->args([service('social_publishing.http_client'), 'Pinterest']);

    $services->set('pinterest.oauth', PinterestOAuthProvider::class)
        ->args([service('pinterest.config'), service('pinterest.api_client')]);

    $services->set('pinterest.api', PinterestApi::class)
        ->args([service('pinterest.config'), service('pinterest.api_client')]);

    $services->set('pinterest.boards', PinterestBoards::class)
        ->args([service('pinterest.api'), service(SocialAccountService::class), service('cache.app')->nullOnInvalid()]);

    $services->set(PinterestIntegration::class)
        ->args([service('pinterest.oauth'), service('pinterest.api')])
        ->tag(SocialIntegrationInterface::TAG);

    $services->set(PinterestOptionsType::class)
        ->args([service('pinterest.boards'), service('translator'), service('logger')->nullOnInvalid()])
        ->tag('form.type');
};
